<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ClassBoard;
use App\Entity\FileLibraryNode;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\FileLibraryNodeType;
use App\Service\JsonRequestPayload;
use Doctrine\ORM\EntityManagerInterface;

/**
 * A virtual board shared with a colleague (design/validated/tableau-virtuel.md, §12): they show it
 * and change it, with a class or without; its name, its class, its sharing and its deletion stay its
 * owner's. And sharing a board hands over what is placed on it, never the library it came from.
 */
class ClassBoardSharingTest extends FunctionalTestCase
{
    private User $owner;
    private User $colleague;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->owner = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'board.owner');
        $this->colleague = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'board.colleague');
    }

    public function testTheOwnerSharesWithTeachersOnlyAndTakesItBack(): void
    {
        $student = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'board.student');
        $board = $this->board();

        $this->assertScreens($this->colleague, [$this->path($board) => 404]);

        $this->client->loginUser($this->owner);
        $this->client->request('GET', '/tools/boards/colleagues?q=board');
        $offered = JsonRequestPayload::fromJson((string) $this->client->getResponse()->getContent())->objects('results');
        self::assertSame([$this->colleague->getId()], array_map(static fn (JsonRequestPayload $row): ?int => $row->int('id'), $offered));

        $this->share($board, [$this->colleague, $student, $this->owner]);
        self::assertSame([$this->colleague->getId()], $this->sharedIds($board));

        $this->assertScreens($student, [$this->path($board) => 404]);
        $this->assertScreens($this->colleague, [$this->path($board) => 200]);
        self::assertSelectorNotExists('.cm-cb__name[contenteditable]');
        $this->client->request('GET', '/tools/boards');
        self::assertSelectorTextContains('.cm-cb-list', 'Partagés avec moi');
        self::assertSelectorTextContains('.cm-cb-list', 'Tableau à partager');

        $this->client->loginUser($this->owner);
        $this->client->request('GET', '/tools/boards');
        $this->share($board, []);
        self::assertSame([], $this->sharedIds($board));
        $this->assertScreens($this->colleague, [$this->path($board) => 404]);
    }

    public function testTheColleagueChangesTheBoardButDoesNotManageIt(): void
    {
        $board = $this->board([$this->colleague]);
        $this->assertScreens($this->colleague, [$this->path($board) => 200]);

        $this->save($board, 1, [$this->widget('clock')]);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->reload($board)->getWidgetCount());
        self::assertSame($this->colleague->getId(), $this->reload($board)->getUpdatedBy()->getId());

        $this->postJson($this->path($board).'/name', ['name' => 'À moi']);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/tools/boards');
        $token = $this->csrfToken('class_board_list');
        foreach (['rename', 'share', 'delete'] as $gesture) {
            $this->client->request('POST', $this->path($board).'/'.$gesture, ['_token' => $token, 'name' => 'À moi']);
            self::assertResponseStatusCodeSame(404, $gesture);
        }
        self::assertSame('Tableau à partager', $this->reload($board)->getName());

        // The owner still had the board open as it was: refused, and told who changed it.
        $this->assertScreens($this->owner, [$this->path($board) => 200]);
        $this->save($board, 1, []);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('Board.colleague', JsonRequestPayload::fromJson((string) $this->client->getResponse()->getContent())->string('message'));
        self::assertSame(1, $this->reload($board)->getWidgetCount());
    }

    public function testWhatIsPlacedIsShownAndTheRestOfTheLibraryIsNot(): void
    {
        $placed = $this->image($this->owner, 'placee.png');
        $private = $this->image($this->owner, 'privee.png');
        $board = $this->board([$this->colleague]);

        $this->assertScreens($this->owner, [$this->path($board) => 200]);
        $this->save($board, 1, [$this->widget('media', ['fileId' => $placed->getId()])]);
        self::assertResponseIsSuccessful();

        $this->assertScreens($this->colleague, [$this->path($board) => 200]);
        self::assertSelectorTextContains('.cm-cb-w--media', 'placee.png');
        self::assertStringNotContainsString('privee.png', (string) $this->client->getResponse()->getContent());

        // An id of the owner's library the colleague makes up: not drawn, and not kept.
        $this->postJson($this->path($board).'/widgets/render', ['widget' => $this->widget('media', ['fileId' => $private->getId()])]);
        self::assertStringNotContainsString('privee.png', (string) $this->client->getResponse()->getContent());
        $this->save($board, 2, [$this->widget('media', ['fileId' => $placed->getId()]), $this->widget('media', ['fileId' => $private->getId()], 'w2')]);
        self::assertResponseIsSuccessful();
        $layout = $this->reload($board)->getLayout();
        self::assertSame(['fileId' => $placed->getId()], $layout[0]['config']);
        self::assertSame(['fileId' => null], $layout[1]['config']);
    }

    public function testACopyOfAColleaguesBoardLeavesWhatIsOnlyTheirs(): void
    {
        $file = $this->image($this->owner, 'placee.png');
        $program = $this->createProgram([], [$this->owner]);
        $board = $this->board([$this->colleague], $program);
        $this->assertScreens($this->owner, [$this->path($board) => 200]);
        $this->save($board, 1, [$this->widget('media', ['fileId' => $file->getId()]), $this->widget('work', [], 'w2')]);

        // The colleague does not teach the class: the board opens, its class does not.
        $this->assertScreens($this->colleague, [$this->path($board) => 200]);
        self::assertSelectorTextContains('.cm-cb-w--work', 'Vous n’enseignez pas dans cette classe');

        $this->client->request('GET', '/tools/boards');
        $this->client->request('POST', $this->path($board).'/duplicate', ['_token' => $this->csrfToken('class_board_list')]);
        self::assertResponseRedirects('/tools/boards');

        $this->entityManager->clear();
        $copy = $this->entityManager->getRepository(ClassBoard::class)->findOneBy(['owner' => $this->colleague->getId()]);
        self::assertNotNull($copy);
        self::assertNull($copy->getProgram());
        self::assertCount(0, $copy->getSharedTeachers());
        self::assertSame(['fileId' => null], $copy->getLayout()[0]['config']);
        self::assertSame(2, $copy->getWidgetCount());
    }

    /** @param list<User> $sharedWith */
    private function board(array $sharedWith = [], ?Program $program = null): ClassBoard
    {
        $board = (new ClassBoard($this->owner, 'Tableau à partager', $program))->shareWith($sharedWith);
        $this->entityManager->persist($board);
        $this->entityManager->flush();

        return $board;
    }

    private function image(User $owner, string $name): FileLibraryNode
    {
        $node = new FileLibraryNode($owner, FileLibraryNodeType::File, $name);
        $node->setCreatedBy($owner)->setStorageKey('file-library/test/'.$name)->setOriginalName($name)->setMimeType('image/png')->setSizeBytes(10);
        $this->entityManager->persist($node);
        $this->entityManager->flush();

        return $node;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function widget(string $type, array $config = [], string $id = 'w1'): array
    {
        return ['id' => $id, 'type' => $type, 'x' => 10, 'y' => 10, 'w' => 30, 'h' => 30, 'z' => 1, 'config' => (object) $config];
    }

    /** @param list<array<string, mixed>> $widgets */
    private function save(ClassBoard $board, int $revision, array $widgets): void
    {
        $this->postJson($this->path($board).'/layout', ['revision' => $revision, 'background' => 'slate', 'widgets' => $widgets]);
    }

    /** @param array<string, mixed> $body */
    private function postJson(string $path, array $body): void
    {
        $this->client->request('POST', $path, [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $this->csrfToken('class_board'),
        ], (string) json_encode($body));
    }

    /** @param list<User> $teachers */
    private function share(ClassBoard $board, array $teachers): void
    {
        $this->client->request('POST', $this->path($board).'/share', [
            '_token' => $this->csrfToken('class_board_list'),
            'teachers' => array_map(static fn (User $teacher): string => (string) $teacher->getId(), $teachers),
        ]);
        self::assertResponseRedirects('/tools/boards');
    }

    private function path(ClassBoard $board): string
    {
        return '/tools/boards/'.$board->getId();
    }

    private function reload(ClassBoard $board): ClassBoard
    {
        $this->entityManager->clear();
        $fresh = $this->entityManager->find(ClassBoard::class, $board->getId());
        self::assertNotNull($fresh);

        return $fresh;
    }

    /** @return list<int|null> */
    private function sharedIds(ClassBoard $board): array
    {
        return array_values(array_map(static fn (User $teacher): ?int => $teacher->getId(), $this->reload($board)->getSharedTeachers()->toArray()));
    }
}
