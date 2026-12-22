<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CollaborativeDocument;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\OfficeFile;
use App\Entity\OfficeFileRevision;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\OfficeFileRevisionReason;
use App\Enum\OfficeFileType;
use App\Enum\VisibilityLevel;
use App\Repository\OfficeFileRevisionRepository;
use App\Service\CollaborativeDocument\CollaborativeDocumentModelReader;
use App\Service\FileLibraryWriter;
use App\Service\OnlyOffice\OfficeFileSaver;
use App\Service\OnlyOffice\OfficeFileStorage;
use App\Service\OnlyOffice\OnlyOfficeCommandClient;
use App\Service\OnlyOffice\OnlyOfficeConverter;
use App\Service\OnlyOffice\OnlyOfficeJwt;
use App\Service\OnlyOffice\OnlyOfficeSettings;
use App\Service\OnlyOffice\OnlyOfficeUrls;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Lock\LockFactory;

/**
 * The whole path of a collaborative document (design/validated/collaborative-office-documents.md):
 * a teacher creates one, shares it one copy per student, the student opens their copy, OnlyOffice
 * calls back with who is in it and then the file, the teacher freezes it, and the copy is read-only.
 *
 * OnlyOffice itself is two mock clients: the one the saver downloads a save with (only ever on the
 * internal address, the public one is swapped) and the command service the freeze speaks to.
 */
final class CollaborativeDocumentFlowTest extends FunctionalTestCase
{
    private const string SAVED_BYTES = "PK\x03\x04 the student's save";

    private User $teacher;
    private User $student;
    private User $otherTeacher;
    private Program $program;

    /** @var list<string> */
    private array $downloads = [];

    /** @var list<string> */
    private array $commands = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'collab.teacher');
        $this->otherTeacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'collab.other');
        $this->student = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'collab.student');
        $this->program = $this->createProgram([$this->student], [$this->teacher]);
        // A formation is hidden from its teachers until it is published; this one is.
        $this->program->setVisibility(VisibilityLevel::Everyone);
        $this->em()->flush();

        $container = static::getContainer();
        $container->set(OfficeFileSaver::class, new OfficeFileSaver(
            $container->get(EntityManagerInterface::class),
            $container->get(OfficeFileRevisionRepository::class),
            $container->get(OfficeFileStorage::class),
            $container->get(OnlyOfficeUrls::class),
            new MockHttpClient(function (string $method, string $url): MockResponse {
                $this->downloads[] = $url;

                return new MockResponse(self::SAVED_BYTES);
            }),
            $container->get(LockFactory::class),
            $container->get(ClockInterface::class),
            new NullLogger(),
        ));
        $container->set(OnlyOfficeCommandClient::class, new OnlyOfficeCommandClient(
            new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
                $body = json_decode((string) ($options['body'] ?? ''), true);
                $this->commands[] = \is_array($body) && \is_string($body['c'] ?? null) ? $body['c'] : '?';

                return new MockResponse('{"error":0}');
            }),
            $container->get(OnlyOfficeSettings::class),
            $container->get(OnlyOfficeJwt::class),
        ));
    }

    public function testADocumentIsSharedEditedSavedAndFrozen(): void
    {
        $this->assertScreens($this->teacher, ['/collaborative-documents' => 200, '/collaborative-documents/new' => 200]);

        $this->client->submitForm('Créer le document', ['collaborative_document[title]' => 'Compte rendu de TP']);
        self::assertResponseRedirects();
        $document = $this->documentTitled('Compte rendu de TP');
        $id = (int) $document->getId();
        $this->assertScreens($this->teacher, [
            "/collaborative-documents/$id" => 200,
            "/collaborative-documents/$id/edit" => 200,
            "/collaborative-documents/$id/share" => 200,
        ]);

        // The editor's configuration is signed, and names the file by the server's own addresses.
        $config = $this->editorConfig("/collaborative-documents/$id/editor-config");
        self::assertSame('edit', $config['mode']);
        self::assertSame($document->getOfficeFile()->getEditingKey(), $config['key']);
        self::assertStringStartsWith('http://formatool.internal/office/files/', $config['url']);

        // OnlyOffice fetches the file on the signed address; a forged one is refused.
        $this->client->request('GET', (string) preg_replace('#^http://formatool\.internal#', '', $config['url']));
        self::assertResponseIsSuccessful();
        $this->client->request('GET', (string) preg_replace(['#^http://formatool\.internal#', '#signature=[^&]+#'], ['', 'signature=forged'], $config['url']));
        self::assertResponseStatusCodeSame(404);

        // One copy per student.
        $this->client->request('GET', "/collaborative-documents/$id/share");
        $this->client->request('POST', "/collaborative-documents/$id/share", [
            '_token' => $this->csrfToken('collaborative-document'),
            'program' => $this->program->getId(),
            'distribution' => 'per_student',
        ]);
        self::assertResponseRedirects();
        $share = $this->shareOf($document);
        $copy = $share->getCopyOf($this->student);
        self::assertInstanceOf(CollaborativeDocumentCopy::class, $copy);
        $file = $copy->getOfficeFile();
        $copyId = (int) $copy->getId();
        $shareId = (int) $share->getId();
        $this->assertScreens($this->teacher, ["/collaborative-documents/shares/$shareId" => 200, "/collaborative-documents/shares/$shareId/cards" => 200]);

        // The student finds it and edits it.
        $this->assertScreens($this->student, [
            '/my-collaborative-documents' => 200,
            "/collaborative-documents/copies/$copyId" => 200,
            // The teachers' screens are refused by role before any document is read.
            "/collaborative-documents/$id" => 403,
            "/collaborative-documents/shares/$shareId" => 403,
        ]);
        $studentConfig = $this->editorConfig("/collaborative-documents/copies/$copyId/editor-config");
        self::assertSame('edit', $studentConfig['mode']);
        $key = $studentConfig['key'];
        self::assertSame($file->getEditingKey(), $key);
        $callbackPath = (string) preg_replace('#^http://formatool\.internal#', '', (string) $studentConfig['callbackUrl']);

        // A callback that is not signed with the shared secret changes nothing.
        $this->client->request('POST', $callbackPath, [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode([
            'token' => $this->forgedToken(['status' => 1, 'key' => $key, 'users' => [(string) $this->student->getId()]]),
        ]));
        self::assertResponseStatusCodeSame(403);

        // Status 1: the student is in the file.
        self::assertSame(['error' => 0], $this->sendCallback($callbackPath, ['status' => 1, 'key' => $key, 'users' => [(string) $this->student->getId()]]));
        $file = $this->reload($file);
        self::assertSame([(int) $this->student->getId()], $file->getConnectedUserIds());
        self::assertTrue($file->hasSession());

        // Two checkpoints (status 6). OnlyOffice's history is cumulative under one key: both repeat
        // the same two changes, which the close repeats again - still two changes, never six.
        $history = ['changes' => [['user' => ['id' => (string) $this->student->getId()]], ['user' => ['id' => (string) $this->student->getId()]]]];
        foreach ([1, 2] as $checkpoint) {
            self::assertSame(['error' => 0], $this->sendCallback($callbackPath, ['status' => 6, 'key' => $key, 'url' => 'https://office.test/cache/checkpoint'.$checkpoint.'.docx', 'users' => [(string) $this->student->getId()], 'history' => $history]));
        }
        $checkpoint = $this->latestRevision($this->reload($file));
        self::assertSame(OfficeFileRevisionReason::Checkpoint, $checkpoint->getReason());
        self::assertSame([(int) $this->student->getId() => 2], $checkpoint->getAuthors());
        $file = $this->reload($file);
        self::assertSame($key, $file->getEditingKey(), 'A checkpoint keeps the session\'s key.');

        // « Figer maintenant » while somebody is in it: OnlyOffice is asked to save and close.
        $this->client->loginUser($this->teacher);
        $this->client->request('GET', "/collaborative-documents/shares/$shareId");
        $this->client->request('POST', "/collaborative-documents/shares/$shareId/freeze-now", ['_token' => $this->csrfToken('collaborative-document')]);
        self::assertResponseRedirects();
        self::assertSame(['forcesave', 'drop'], $this->commands);
        $file = $this->reload($file);
        self::assertTrue($file->isFreezing());
        self::assertFalse($file->isFrozen());

        // Status 2: the closing save, downloaded on the internal address, becomes the freeze.
        self::assertSame(['error' => 0], $this->sendCallback($callbackPath, [
            'status' => 2,
            'key' => $key,
            'url' => 'https://office.test/cache/files/data/'.$key.'/output.docx?md5=x',
            'users' => [(string) $this->student->getId()],
            'history' => $history,
        ]));
        self::assertSame('http://onlyoffice.internal/cache/files/data/'.$key.'/output.docx?md5=x', end($this->downloads));
        $file = $this->reload($file);
        self::assertTrue($file->isFrozen());
        self::assertNotSame($key, $file->getEditingKey());
        self::assertSame(\strlen(self::SAVED_BYTES), $file->getSize());
        $freeze = $this->latestRevision($file);
        self::assertSame(OfficeFileRevisionReason::Freeze, $freeze->getReason());
        self::assertSame([(int) $this->student->getId() => 2], $freeze->getAuthors());

        // The same save sent twice (OnlyOffice retries) is a stale key now: kept, never current.
        self::assertSame(['error' => 0], $this->sendCallback($callbackPath, ['status' => 2, 'key' => $key, 'url' => 'https://office.test/cache/again.docx']));
        self::assertTrue($this->reload($file)->isFrozen());

        // The copy is read-only for the student, its revisions are the teacher's to read.
        $this->client->loginUser($this->student);
        self::assertSame('view', $this->editorConfig("/collaborative-documents/copies/$copyId/editor-config")['mode']);
        $this->assertScreens($this->teacher, ["/collaborative-documents/copies/$copyId/revisions" => 200]);
        $this->assertScreens($this->student, ["/collaborative-documents/copies/$copyId/revisions" => 404]);

        // A callback for an address the key does not name is refused.
        self::assertSame(404, $this->callbackStatus('/office/callback/'.((int) $document->getOfficeFile()->getId()), ['status' => 4, 'key' => $file->getEditingKey()]));

        // A colleague who is neither owner nor co-author sees none of it.
        $this->assertScreens($this->otherTeacher, [
            '/collaborative-documents' => 200,
            "/collaborative-documents/$id" => 404,
            "/collaborative-documents/$id/editor-config" => 404,
            "/collaborative-documents/shares/$shareId" => 404,
            "/collaborative-documents/copies/$copyId" => 404,
        ]);
    }

    /**
     * The share form posts its selects as they stand, and « Choisir… » is `value=""`: the preview
     * fired as soon as the page loaded with no class chosen yet, and answered a 400 in production
     * (`getInt()` on the empty string).
     */
    public function testTheShareFormLeftOnItsEmptyOptionsIsNoBadRequest(): void
    {
        $this->client->loginUser($this->teacher);
        $this->client->request('GET', '/collaborative-documents/new');
        $this->client->submitForm('Créer le document', ['collaborative_document[title]' => 'Brouillon']);
        $id = (int) $this->documentTitled('Brouillon')->getId();

        $this->client->request('GET', "/collaborative-documents/$id/share");
        $empty = ['program' => '', 'distribution' => '', 'groupBatch' => '', 'opensAt' => '', 'editableUntil' => '', 'closesAt' => '', 'instructions' => '', 'students' => ''];

        $this->client->request('POST', "/collaborative-documents/$id/share/preview", $empty);
        self::assertResponseIsSuccessful();

        $this->client->request('POST', "/collaborative-documents/$id/share", ['_token' => $this->csrfToken('collaborative-document')] + $empty);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * A LibreOffice model is converted by OnlyOffice, which reads it on a signed address of ours and
     * hands the result back on its own.
     */
    public function testADocumentStartsFromALibreOfficeModel(): void
    {
        $requests = [];
        $this->converterAnswers(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $body = json_decode(\is_string($options['body'] ?? null) ? $options['body'] : '', true);
            $requests[] = \is_array($body) ? $body : $url;

            return 'POST' === $method
                ? new MockResponse('{"endConvert":true,"fileUrl":"https://office.test/cache/converted.pptx"}')
                : new MockResponse("PK\x03\x04 converted");
        });

        $this->client->loginUser($this->teacher);
        $document = $this->createFromModel('Exposé.odp', $this->openDocument('presentation'));
        self::assertSame(OfficeFileType::Slide, $document->getOfficeFile()->getType());
        self::assertSame("PK\x03\x04 converted", static::getContainer()->get(OfficeFileStorage::class)->read($document->getOfficeFile()->getStorageKey()));

        self::assertCount(2, $requests);
        self::assertIsArray($requests[0]);
        self::assertSame(['odp', 'pptx'], [$requests[0]['filetype'], $requests[0]['outputtype']]);
        self::assertSame('http://onlyoffice.internal/cache/converted.pptx', $requests[1]);

        // The address the model was handed out on: that object, signed, and no other.
        $url = $requests[0]['url'];
        self::assertIsString($url);
        self::assertStringStartsWith('http://formatool.internal/office/files/model?', $url);
        $path = substr($url, \strlen('http://formatool.internal'));
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', (string) preg_replace('#key=[^&]+#', 'key=avatars%2F1.png', $path));
        self::assertResponseStatusCodeSame(404);
    }

    /** An Excel 97-2003 workbook, the real binary: the upload rule has to recognise it too. */
    public function testADocumentStartsFromAnOlderOfficeModel(): void
    {
        $asked = [];
        $this->converterAnswers(static function (string $method, string $url, array $options) use (&$asked): MockResponse {
            if ('POST' !== $method) {
                return new MockResponse("PK\x03\x04 converted");
            }
            $body = json_decode(\is_string($options['body'] ?? null) ? $options['body'] : '', true);
            $asked[] = \is_array($body) ? [$body['filetype'], $body['outputtype']] : null;

            return new MockResponse('{"endConvert":true,"fileUrl":"https://office.test/cache/converted.xlsx"}');
        });

        $this->client->loginUser($this->teacher);
        $document = $this->createFromModel('Budget 2003.xls', (string) file_get_contents(__DIR__.'/../Fixtures/legacy-workbook.xls'));
        self::assertSame(OfficeFileType::Cell, $document->getOfficeFile()->getType());
        self::assertSame("PK\x03\x04 converted", static::getContainer()->get(OfficeFileStorage::class)->read($document->getOfficeFile()->getStorageKey()));
        self::assertSame([['xls', 'xlsx']], $asked);
    }

    public function testACsvModelIsMadeAWorkbookWithoutAskingOnlyOffice(): void
    {
        $this->converterAnswers(static fn (): MockResponse => self::fail('A CSV asks OnlyOffice nothing.'));

        $this->client->loginUser($this->teacher);
        $workbook = $this->createFromModel('Effectifs.csv', "Ville;CP\nBourg;01000\n");
        self::assertSame(OfficeFileType::Cell, $workbook->getOfficeFile()->getType());
    }

    public function testALibraryFileRenamedWithoutItsExtensionIsStillAModel(): void
    {
        $container = static::getContainer();
        $node = $container->get(FileLibraryWriter::class)->write($this->teacher, null, 'effectifs.csv', "Ville;CP\nBourg;01000\n");
        $node->setName('Effectifs de la rentrée');
        $this->em()->flush();

        $model = $container->get(CollaborativeDocumentModelReader::class)->read($node);
        self::assertSame(OfficeFileType::Cell, $model['type']);
        self::assertStringStartsWith('PK', $model['bytes']);
    }

    public function testAModelOnlyOfficeCannotConvertIsSaidOnTheForm(): void
    {
        $this->converterAnswers(static fn (): MockResponse => new MockResponse('{"error":-3}'));

        $this->client->loginUser($this->teacher);
        $this->submitModel('Illisible.odt', $this->openDocument('text'));
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('pas pu être converti', (string) $this->client->getResponse()->getContent());
        self::assertNull($this->em()->getRepository(CollaborativeDocument::class)->findOneBy(['title' => 'Illisible']));
    }

    /** @param \Closure(string, string, array<string, mixed>): MockResponse $answer */
    private function converterAnswers(\Closure $answer): void
    {
        $container = static::getContainer();
        $container->set(OnlyOfficeConverter::class, new OnlyOfficeConverter(
            new MockHttpClient($answer),
            $container->get(OnlyOfficeSettings::class),
            $container->get(OnlyOfficeJwt::class),
            $container->get(OnlyOfficeUrls::class),
            $container->get(OfficeFileStorage::class),
        ));
    }

    private function createFromModel(string $name, string $bytes): CollaborativeDocument
    {
        $this->submitModel($name, $bytes);
        self::assertResponseRedirects();

        // Untitled, the document takes the model's name.
        return $this->documentTitled(pathinfo($name, \PATHINFO_FILENAME));
    }

    private function submitModel(string $name, string $bytes): void
    {
        // The staging and the submission are two requests: the replaced services must outlive the first.
        $this->client->disableReboot();
        $path = (string) tempnam(sys_get_temp_dir(), 'model-test-');
        file_put_contents($path, $bytes);
        $this->client->request('GET', '/collaborative-documents/new');
        $form = $this->client->getCrawler()->selectButton('Créer le document')->form()->getPhpValues();
        $this->client->request('POST', '/uploads/stage', files: ['file' => new UploadedFile($path, $name, null, null, true)], server: [
            'HTTP_X_CSRF_TOKEN' => $this->csrfToken('staged-upload'),
        ]);
        self::assertResponseIsSuccessful();
        $staged = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($staged);

        self::assertIsArray($form['collaborative_document']);
        $form['collaborative_document']['model'] = json_encode([$staged['token']]);
        $this->client->request('POST', '/collaborative-documents/new', $form);
    }

    /** The smallest package that sniffs as an OpenDocument: its type, first and stored uncompressed. */
    private function openDocument(string $kind): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'odf-');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('mimetype', 'application/vnd.oasis.opendocument.'.$kind);
        $zip->setCompressionName('mimetype', \ZipArchive::CM_STORE);
        $zip->addFromString('content.xml', '<office/>');
        $zip->close();

        return (string) file_get_contents($path);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function documentTitled(string $title): CollaborativeDocument
    {
        $document = $this->em()->getRepository(CollaborativeDocument::class)->findOneBy(['title' => $title]);
        self::assertInstanceOf(CollaborativeDocument::class, $document);

        return $document;
    }

    private function shareOf(CollaborativeDocument $document): CollaborativeDocumentShare
    {
        $share = $this->em()->getRepository(CollaborativeDocumentShare::class)->findOneBy(['document' => $document]);
        self::assertInstanceOf(CollaborativeDocumentShare::class, $share);

        return $share;
    }

    private function reload(OfficeFile $file): OfficeFile
    {
        $this->em()->clear();
        $reloaded = $this->em()->find(OfficeFile::class, $file->getId());
        self::assertInstanceOf(OfficeFile::class, $reloaded);

        return $reloaded;
    }

    private function latestRevision(OfficeFile $file): OfficeFileRevision
    {
        $revision = $this->em()->getRepository(OfficeFileRevision::class)->findOneBy(['officeFile' => $file], ['id' => 'DESC']);
        self::assertInstanceOf(OfficeFileRevision::class, $revision);

        return $revision;
    }

    /**
     * The editor's configuration, as the page's controller reads it: signed, and every address the
     * server's own.
     *
     * @return array{mode: mixed, key: string, url: string, callbackUrl: string|null}
     */
    private function editorConfig(string $path): array
    {
        $answer = $this->fetchJson($path);
        $config = $answer['config'] ?? null;
        self::assertIsArray($config);
        self::assertIsString($config['token'] ?? null);
        $document = $config['document'] ?? null;
        $editor = $config['editorConfig'] ?? null;
        self::assertIsArray($document);
        self::assertIsArray($editor);
        self::assertIsString($document['key'] ?? null);
        self::assertIsString($document['url'] ?? null);
        $callbackUrl = $editor['callbackUrl'] ?? null;
        // Only an editing session is called back.
        self::assertSame('edit' === ($answer['mode'] ?? null), \is_string($callbackUrl));

        return ['mode' => $answer['mode'] ?? null, 'key' => $document['key'], 'url' => $document['url'], 'callbackUrl' => \is_string($callbackUrl) ? $callbackUrl : null];
    }

    /** @return array<string, mixed> */
    private function fetchJson(string $path): array
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($answer);

        /* @var array<string, mixed> $answer */
        return $answer;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function sendCallback(string $path, array $body): array
    {
        self::assertSame(200, $this->callbackStatus($path, $body));
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($answer);

        /* @var array<string, mixed> $answer */
        return $answer;
    }

    /** @param array<string, mixed> $body */
    private function callbackStatus(string $path, array $body): int
    {
        $token = static::getContainer()->get(OnlyOfficeJwt::class)->sign($body);
        $this->client->request('POST', $path, [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode(['token' => $token]));

        return $this->client->getResponse()->getStatusCode();
    }

    /** @param array<string, mixed> $body */
    private function forgedToken(array $body): string
    {
        return (new OnlyOfficeJwt(new OnlyOfficeSettings('https://office.test', 'http://onlyoffice.internal', 'http://formatool.internal', 'another-secret')))->sign($body);
    }
}
