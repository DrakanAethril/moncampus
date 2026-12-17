<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\FeatureRoleSetting;
use App\Entity\Feedback;
use App\Entity\FeedbackAnswer;
use App\Entity\FeedbackElement;
use App\Entity\FeedbackGuestPass;
use App\Entity\FeedbackParticipation;
use App\Entity\FeedbackResponse;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\Feature;
use App\Enum\FeedbackAudience;
use App\Enum\FeedbackElementType;
use App\Enum\VisibilityLevel;
use App\Repository\FeedbackRepository;
use App\Service\Feedback\FeedbackElementSettings;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Feedbacks (design/validated/feedback.md), end to end: made in the editor, answered at /feedback/{code}
 * without an account or by the students of a class, frozen by the first answer, read from the third
 * on by its author and the colleagues it is shared with - and by nobody else.
 */
class FeedbackTest extends FunctionalTestCase
{
    private User $teacher;
    private User $colleague;
    private User $student;
    private Program $program;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'feedback.teacher');
        $this->colleague = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'feedback.colleague');
        $this->student = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'feedback.student');
        $this->program = $this->createProgram([$this->student], [$this->teacher]);
        // A formation is hidden from its teachers until it is published; this one is.
        $this->program->setVisibility(VisibilityLevel::Everyone);
        $this->entityManager()->flush();
    }

    public function testItIsMadeInTheEditorAndCopiedWithoutItsAnswers(): void
    {
        $this->assertScreens($this->teacher, ['/feedbacks' => 200, '/feedbacks/new' => 200, '/feedbacks/new?starter=formation' => 200, '/feedbacks?class=nonsense' => 200]);
        $document = [
            'name' => 'Formation Git, équipe pédagogique', 'publicTitle' => 'Votre avis', 'welcomeEnabled' => true, 'welcomeText' => "Merci.\nC’est utile.", 'thanks' => "À bientôt\nBonne route.",
            'theme' => 'prairie', 'program' => null, 'audience' => 'everyone', 'opensAt' => '2026-12-16T16:30', 'closesAt' => '2026-12-18T20:00',
            'elements' => [['id' => null, 'type' => 'choice', 'question' => 'Le rythme ?', 'required' => true, 'options' => [['id' => '', 'label' => 'Lent'], ['id' => '', 'label' => 'Adapté']]]],
        ];

        // The closing message is the author's alone: offered as « Merci ! », and never left empty.
        self::assertSame('Merci !', $this->client->request('GET', '/feedbacks/new')->filter('textarea[name="thanks"]')->text());
        self::assertSame([['field' => 'thanks', 'message' => 'Écrivez le message de fin.']], $this->sendJson('/feedbacks/new', ['thanks' => ''] + $document, $this->csrfToken('feedback'))[1]['problems']);

        self::assertSame(403, $this->sendJson('/feedbacks/new', $document, token: 'wrong')[0]);
        [$status, $answer] = $this->sendJson('/feedbacks/new', ['name' => ''] + $document, $this->csrfToken('feedback'));
        self::assertSame(422, $status);
        self::assertSame([['field' => 'name', 'message' => 'Donnez un nom à ce feedback.']], $answer['problems']);

        [$status, $answer] = $this->sendJson('/feedbacks/new', $document, $this->csrfToken('feedback'));
        self::assertSame(200, $status);
        $feedback = $this->feedbackNamed('Formation Git, équipe pédagogique');
        self::assertSame('/feedbacks/'.$feedback->getId().'/share', $answer['url']);
        self::assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $feedback->getPublicCode());

        $id = $feedback->getId();
        $this->assertScreens($this->teacher, [
            "/feedbacks/$id" => 200, "/feedbacks/$id/results" => 200, "/feedbacks/$id/content" => 200, "/feedbacks/$id/qr" => 200,
            "/feedbacks/$id/qr.svg" => 200, "/feedbacks/$id/qr.png" => 200,
            // Nothing to export yet.
            "/feedbacks/$id/export.csv" => 404, "/feedbacks/$id/export.pdf" => 404,
            "/feedbacks/$id/share" => 200,
        ]);
        self::assertStringContainsString($feedback->getPublicCode(), $this->body());

        // The projected screen says the author's title and text, and no sentence of its own.
        $words = $this->client->request('GET', "/feedbacks/$id/qr")->filter('.cm-fb-wall__words');
        self::assertSame(['Votre avis', "Merci.\nC’est utile."], [$words->filter('h1')->text(), $words->filter('.cm-fb-wall__text')->text(normalizeWhitespace: false)]);
        self::assertCount(3, $words->filter('p'));

        $crawler = $this->client->request('GET', '/feedbacks/new?from='.$id);
        /** @var array{name: string, theme: string, opensAt: string, elements: list<array{id: ?int, options: list<array{id: string}>}>}|null $copy */
        $copy = json_decode((string) $crawler->filter('.cm-fbk-editor')->attr('data-feedback-editor-document-value'), true);
        self::assertIsArray($copy);
        self::assertSame(['Formation Git, équipe pédagogique (copie)', 'prairie', ''], [$copy['name'], $copy['theme'], $copy['opensAt']]);
        self::assertNull($copy['elements'][0]['id']);
        self::assertSame('', $copy['elements'][0]['options'][0]['id']);
    }

    public function testAVisitorAnswersOnceAndLeavesNoTrace(): void
    {
        $feedback = $this->openFeedback();
        $path = '/feedback/'.$feedback->getPublicCode();
        [$rating, $text] = $feedback->getElements();

        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Nom interne', $this->body(), 'the name in Formatool is never the public’s');
        self::assertStringContainsString('Votre avis', $crawler->filter('title')->text());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $answers = [$rating->getId() => 8, $text->getId() => 'Plus d’exercices.'];
        self::assertSame(422, $this->answer($feedback, [$rating->getId() => 11])[0]);
        self::assertSame([200, ['recorded' => true]], $this->answer($feedback, $answers, str_repeat('a', 32)));
        // The answer to the first send was lost on the way: the same questionnaire again is one response.
        self::assertSame(200, $this->answer($feedback, $answers, str_repeat('a', 32))[0]);
        self::assertSame([409, ['refusal' => 'already_answered']], $this->answer($feedback, $answers));
        self::assertSame(1, $this->rowsOf(FeedbackResponse::class));

        $this->client->request('GET', $path);
        self::assertStringContainsString('already_answered', $this->body());

        $this->client->getCookieJar()->clear();
        self::assertSame(200, $this->answer($feedback, $answers)[0], 'another device is another person');
        self::assertSame(2, $this->rowsOf(FeedbackResponse::class));
        self::assertSame(2, $this->rowsOf(FeedbackGuestPass::class));

        // A form of another site cannot post it.
        $this->client->getCookieJar()->clear();
        $this->client->request('POST', $path.'/answers', ['key' => str_repeat('b', 32)]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testTheCodeIsAskedForAndTheFeatureClosesThePublicAddress(): void
    {
        $feedback = $this->openFeedback();

        $this->client->request('GET', '/feedback');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/feedback?code='.strtolower($feedback->getPublicCode()));
        self::assertResponseRedirects('/feedback/'.$feedback->getPublicCode());
        $this->client->request('GET', '/feedback?code=ZZZZZZ');
        self::assertResponseStatusCodeSame(404);

        $this->entityManager()->createQuery('UPDATE '.FeatureRoleSetting::class.' s SET s.enabled = false WHERE s.feature = :feature')
            ->setParameter('feature', Feature::Feedback)
            ->execute();
        $this->client->request('GET', '/feedback/'.$feedback->getPublicCode());
        self::assertResponseStatusCodeSame(404);
        $this->assertScreens($this->teacher, ['/feedbacks' => 404]);
    }

    public function testOutsideItsPeriodTheQuestionsAreNotHandedOut(): void
    {
        $feedback = $this->openFeedback();
        $rating = $feedback->getElements()[0];

        $feedback->setPeriod(new \DateTimeImmutable('+1 hour'), new \DateTimeImmutable('+2 hours'));
        $this->entityManager()->flush();
        $this->client->request('GET', '/feedback/'.$feedback->getPublicCode());
        self::assertStringContainsString('not_open', $this->body());
        self::assertStringNotContainsString('Utile ?', $this->body());
        self::assertSame([409, ['refusal' => 'not_open']], $this->answer($feedback, [$rating->getId() => 5]));

        // Five minutes after the closing time: the page says so, an answer already under way is taken.
        $feedback = $this->feedbackNamed('Nom interne');
        $feedback->setPeriod(new \DateTimeImmutable('-1 hour'), new \DateTimeImmutable('-5 minutes'));
        $this->entityManager()->flush();
        $this->client->request('GET', '/feedback/'.$feedback->getPublicCode());
        self::assertStringContainsString('&quot;closed&quot;', $this->body());
        self::assertSame(200, $this->answer($feedback, [$rating->getId() => 5])[0]);
    }

    public function testAFeedbackReservedToAClassAsksForAnAccountAndKeepsNoLink(): void
    {
        $feedback = $this->openFeedback();
        $feedback->setProgram($this->program)->setAudience(FeedbackAudience::Program);
        $this->entityManager()->flush();
        $answers = [$feedback->getElements()[0]->getId() => 6];

        self::assertSame([401, ['refusal' => 'sign_in_needed']], $this->answer($feedback, $answers));
        $this->client->request('GET', '/feedback/'.$feedback->getPublicCode().'/sign-in');
        self::assertResponseRedirects('/login');

        $this->client->loginUser($this->colleague);
        self::assertSame([403, ['refusal' => 'not_in_program']], $this->answer($feedback, $answers));

        $this->client->loginUser($this->student);
        self::assertSame(200, $this->answer($feedback, $answers)[0]);
        self::assertSame(409, $this->answer($feedback, $answers)[0]);
        self::assertSame(1, $this->rowsOf(FeedbackParticipation::class));
        self::assertSame(0, $this->rowsOf(FeedbackGuestPass::class));

        // Nothing in a response leads to somebody: no column but these.
        $columns = array_keys($this->entityManager()->getConnection()->fetchAssociative('SELECT * FROM feedback_response') ?: []);
        sort($columns);
        self::assertSame(['answered_on', 'display_key', 'feedback_id', 'id', 'submission_key'], $columns);
    }

    public function testResultsShowFromTheThirdAnswerAndAHiddenMessageLeavesThem(): void
    {
        $feedback = $this->openFeedback();
        [$rating, $text] = $feedback->getElements();
        $id = $feedback->getId();

        foreach ([[7, 'Trop long.'], [9, 'Monsieur X est nul.'], [10, null]] as $index => [$number, $message]) {
            if (2 === $index) {
                $this->assertScreens($this->teacher, ["/feedbacks/$id/export.csv" => 404, "/feedbacks/$id" => 200]);
                self::assertStringNotContainsString('Trop long.', $this->body(), 'two answers: only their number');
            }
            $this->client->getCookieJar()->clear();
            self::assertSame(200, $this->answer($feedback, array_filter([$rating->getId() => $number, $text->getId() => $message]))[0]);
        }

        $this->assertScreens($this->teacher, ["/feedbacks/$id" => 200]);
        self::assertStringContainsString('8,7', $this->body());
        self::assertStringContainsString('Monsieur X est nul.', $this->body());

        // The title and its text are still the author's to change once people have answered.
        $editor = $this->client->request('GET', "/feedbacks/$id/content");
        self::assertCount(1, $editor->filter('input[name="publicTitle"]'));
        self::assertCount(1, $editor->filter('textarea[name="welcomeText"]'));
        /** @var array<string, mixed> $document */
        $document = json_decode((string) $editor->filter('.cm-fbk-editor')->attr('data-feedback-editor-document-value'), true);
        self::assertSame(200, $this->sendJson("/feedbacks/$id/content", ['publicTitle' => 'Nouveau titre', 'welcomeText' => 'Nouveau texte.'] + $document, $this->csrfToken('feedback'))[0]);
        $words = $this->client->request('GET', "/feedbacks/$id/qr")->filter('.cm-fb-wall__words');
        self::assertSame(['Nouveau titre', 'Nouveau texte.'], [$words->filter('h1')->text(), $words->filter('.cm-fb-wall__text')->text()]);

        $message = $this->entityManager()->getRepository(FeedbackAnswer::class)->findOneBy(['text' => 'Monsieur X est nul.']);
        self::assertNotNull($message);
        $toggle = "/feedbacks/$id/messages/".$message->getId();
        $this->client->request('POST', $toggle, ['_token' => $this->csrfToken('feedback'), 'hidden' => '1']);
        self::assertResponseRedirects("/feedbacks/$id#element-".$text->getId());

        $this->assertScreens($this->teacher, ["/feedbacks/$id/export.csv" => 200]);
        self::assertStringContainsString('Trop long.', $this->body());
        self::assertStringNotContainsString('Monsieur X', $this->body());

        $this->assertScreens($this->colleague, ["/feedbacks/$id" => 404, "/feedbacks/$id/content" => 404]);
        $this->assertScreens($this->createUser(['ROLE_USER', 'ROLE_ADMIN'], 'feedback.admin'), ["/feedbacks/$id" => 404, "/feedbacks/$id/export.csv" => 404]);
    }

    /** The rule of the virtual boards: a colleague works on it, its name, class, sharing and deletion stay the author's. */
    public function testAColleagueWorksOnTheFeedbackSharedWithThem(): void
    {
        $feedback = $this->openFeedback()->setProgram($this->program);
        $this->entityManager()->flush();
        $id = $feedback->getId();

        $this->client->loginUser($this->teacher);
        $this->client->request('GET', "/feedbacks/$id/share");
        $this->client->request('POST', "/feedbacks/$id/colleagues", ['_token' => $this->csrfToken('feedback'), 'colleagues' => [(string) $this->colleague->getId(), (string) $this->student->getId()]]);
        self::assertResponseRedirects("/feedbacks/$id/share");
        self::assertCount(1, $this->feedbackNamed('Nom interne')->getSharedWith(), 'it is never shared with a student');
        $authorsDocument = $this->editorDocument((int) $id);

        $this->assertScreens($this->colleague, [
            '/feedbacks' => 200, "/feedbacks/new?from=$id" => 200, "/feedbacks/$id" => 200, "/feedbacks/$id/results" => 200, "/feedbacks/$id/qr" => 200, "/feedbacks/$id/qr.png" => 200,
        ]);
        $share = $this->client->request('GET', "/feedbacks/$id/share");
        self::assertResponseIsSuccessful();
        self::assertCount(0, $share->filter('#colleagues, .cm-fbk-delete'));

        // Their wording and dates are taken, the name and the class are not theirs.
        $document = ['name' => 'Renommé', 'program' => null, 'publicTitle' => 'Titre du collègue'] + $this->editorDocument((int) $id);
        self::assertSame(200, $this->sendJson("/feedbacks/$id/content", $document, $this->csrfToken('feedback'))[0]);
        $saved = $this->feedbackNamed('Nom interne');
        self::assertSame(['Titre du collègue', $this->program->getId()], [$saved->getPublicTitle(), $saved->getProgram()?->getId()]);

        foreach (['colleagues', 'delete'] as $gesture) {
            $this->client->request('POST', "/feedbacks/$id/$gesture", ['_token' => $this->csrfToken('feedback')]);
            self::assertResponseStatusCodeSame(404);
        }
        $this->client->request('POST', "/feedbacks/$id/period", ['_token' => $this->csrfToken('feedback'), 'gesture' => 'close']);
        self::assertResponseRedirects("/feedbacks/$id/share");

        // The author's page was opened before all that: it does not write over it.
        $this->client->loginUser($this->teacher);
        $this->client->request('GET', "/feedbacks/$id/share");
        [$status, $answer] = $this->sendJson("/feedbacks/$id/content", $authorsDocument, $this->csrfToken('feedback'));
        self::assertSame(409, $status);
        self::assertStringContainsString($this->colleague->getDisplayName() ?? $this->colleague->getUsername(), (string) json_encode($answer, \JSON_UNESCAPED_UNICODE));
        self::assertSame('Titre du collègue', $this->feedbackNamed('Nom interne')->getPublicTitle());

        $this->client->request('POST', "/feedbacks/$id/colleagues", ['_token' => $this->csrfToken('feedback')]);
        $this->assertScreens($this->colleague, ["/feedbacks/$id" => 404, "/feedbacks/$id/content" => 404]);
    }

    public function testTheAuthorMovesThePeriodAndDeletesEverything(): void
    {
        $feedback = $this->openFeedback();
        $id = $feedback->getId();
        self::assertSame(200, $this->answer($feedback, [$feedback->getElements()[0]->getId() => 6])[0]);

        $this->client->loginUser($this->teacher);
        $this->client->request('GET', "/feedbacks/$id/share");
        $this->client->request('POST', "/feedbacks/$id/period", ['_token' => $this->csrfToken('feedback'), 'gesture' => 'close']);
        self::assertResponseRedirects("/feedbacks/$id/share");
        self::assertSame('closed', $this->feedbackNamed('Nom interne')->statusAt(new \DateTimeImmutable('+1 second'))->value);
        $this->client->request('POST', "/feedbacks/$id/period", ['_token' => $this->csrfToken('feedback'), 'extend' => '24']);
        self::assertSame('open', $this->feedbackNamed('Nom interne')->statusAt(new \DateTimeImmutable('+23 hours'))->value);

        // Frozen: the order posted is ignored, the wording is taken.
        $this->client->request('GET', "/feedbacks/$id/content");
        self::assertStringContainsString('cm-fbk-notice', $this->body());

        $this->client->request('POST', "/feedbacks/$id/delete", ['_token' => $this->csrfToken('feedback')]);
        self::assertResponseRedirects('/feedbacks');
        foreach ([Feedback::class, FeedbackElement::class, FeedbackResponse::class, FeedbackAnswer::class, FeedbackGuestPass::class] as $entity) {
            self::assertSame(0, $this->rowsOf($entity), $entity);
        }
    }

    /** @return array<string, mixed> as the editor opens on it */
    private function editorDocument(int $id): array
    {
        /** @var array<string, mixed> $document */
        $document = json_decode((string) $this->client->request('GET', "/feedbacks/$id/content")->filter('.cm-fbk-editor')->attr('data-feedback-editor-document-value'), true);

        return $document;
    }

    private function openFeedback(): Feedback
    {
        $feedback = (new Feedback($this->teacher, 'ABC234'))->setName('Nom interne')->setPublicTitle('Votre avis')->setThanks('À la prochaine');
        $feedback->setPeriod(new \DateTimeImmutable('-1 hour'), new \DateTimeImmutable('+1 day'));
        $feedback->addElement((new FeedbackElement($feedback, FeedbackElementType::Rating))->setQuestion('Utile ?')->setSettings(FeedbackElementSettings::fromArray(['low' => 'Non', 'high' => 'Oui'])));
        $feedback->addElement((new FeedbackElement($feedback, FeedbackElementType::Text))->setQuestion('À changer ?')->setPosition(1)->setRequired(false));
        $this->entityManager()->persist($feedback);
        $this->entityManager()->flush();

        return $feedback;
    }

    /**
     * @param array<array-key, mixed> $answers
     *
     * @return array{int, array<array-key, mixed>}
     *
     * @phpstan-impure
     */
    private function answer(Feedback $feedback, array $answers, ?string $key = null): array
    {
        return $this->sendJson('/feedback/'.$feedback->getPublicCode().'/answers', ['key' => $key ?? bin2hex(random_bytes(16)), 'answers' => $answers]);
    }

    /**
     * @param array<string, mixed> $document
     *
     * @return array{int, array<array-key, mixed>}
     */
    private function sendJson(string $path, array $document, ?string $token = null): array
    {
        $this->client->request('POST', $path, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token ?? ''], content: (string) json_encode($document));
        $answer = json_decode($this->body(), true);

        return [$this->client->getResponse()->getStatusCode(), \is_array($answer) ? $answer : []];
    }

    private function body(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    /** As the database has it now: a request leaves the objects of the test behind it detached. */
    private function feedbackNamed(string $name): Feedback
    {
        $feedback = static::getContainer()->get(FeedbackRepository::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Feedback::class, $feedback);
        $this->entityManager()->refresh($feedback);

        return $feedback;
    }

    /** @param class-string $entity */
    private function rowsOf(string $entity): int
    {
        // By the table: two of these have no identifier but the pair they link.
        $table = $this->entityManager()->getClassMetadata($entity)->getTableName();

        return \count($this->entityManager()->getConnection()->fetchAllNumeric('SELECT 1 FROM '.$table));
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
