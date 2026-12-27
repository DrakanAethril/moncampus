<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Command\PurgePlatformActivityCommand;
use App\Entity\AnswerCardNumbers;
use App\Entity\AnswerCardQuestion;
use App\Entity\AnswerCardSession;
use App\Entity\Evaluation;
use App\Entity\Grade;
use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Entity\QuizAnswer;
use App\Entity\QuizQuestion;
use App\Entity\QuizTemplate;
use App\Entity\Topic;
use App\Entity\TopicGroup;
use App\Entity\User;
use App\Enum\AnswerCardPhase;
use App\Enum\GradeStatus;
use App\Enum\QuestionType;
use App\Enum\VisibilityLevel;
use App\Service\GotenbergClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Cartes réponses (design/validated/answer-cards.md), end to end on the server's side: the launch,
 * the gestures of the two screens and the cards the camera sends, the report, the CSV, the marks and
 * the deletion. What the camera sees is tests/js/answer-card-reader-bench.js.
 */
class AnswerCardTest extends FunctionalTestCase
{
    private User $teacher;
    /** @var list<User> Ana, Bob, Cléo: cards 1, 2, 3 */
    private array $students;
    private Program $program;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'cards.teacher');
        foreach (['Ana' => 'Arnal', 'Bob' => 'Brun', 'Cléo' => 'Caron'] as $first => $last) {
            $this->students[] = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'cards.'.strtolower($last))->setFirstname($first)->setLastname($last);
        }
        $this->program = $this->createProgram($this->students, [$this->teacher]);
        $this->program->setVisibility(VisibilityLevel::Everyone);
        $this->em()->flush();

        $this->client->loginUser($this->teacher);
        $this->client->request('GET', '/answer-cards');
        self::assertResponseIsSuccessful();
    }

    public function testAFlashQuestionFromTheLaunchToTheReport(): void
    {
        $id = $this->launch(['statement' => 'Une adresse IPv4 fait 32 bits.', 'options' => 'tf']);
        $this->assertScreens($this->teacher, ["/answer-cards/$id" => 200, "/answer-cards/$id/remote" => 200, "/answer-cards/$id/state" => 200, "/answer-cards/$id/export.csv" => 404, "/answer-cards/$id/grades" => 404]);

        // The page the class sees is never sent the controls, which say who answered what.
        self::assertNull($this->act($id, 'names', ['on' => true])['controls']);
        self::assertIsString($this->act($id, 'names', ['on' => true, 'controls' => true])['controls']);

        self::assertSame('ask', $this->act($id, 'read', ['reads' => [['card' => 1, 'option' => 0]]])['phase'], 'nothing is read before « Lire les cartes »');
        self::assertSame([], $this->session()->currentQuestion()->getFirstVotes());
        self::assertSame('scan', $this->act($id, 'scan')['phase']);

        // C and D are no answer to a vrai/faux, card 9 is nobody's here.
        $this->act($id, 'read', ['reads' => [['card' => 1, 'option' => 1], ['card' => 2, 'option' => 3], ['card' => 9, 'option' => 0]]]);
        self::assertSame([0 => 1], $this->session()->currentQuestion()->getFirstVotes());
        // Ana turns her card round while the reading is open.
        $this->act($id, 'read', ['reads' => [['card' => 1, 'option' => 0], ['card' => 2, 'option' => 1]]]);
        // Cléo is away: the last one expected was just read, the reading closes by itself.
        self::assertSame('done', $this->act($id, 'absent', ['unit' => 2, 'absent' => true])['phase']);
        self::assertSame([0 => 0, 1 => 1], $this->session()->currentQuestion()->getFirstVotes());

        // Without a right answer nobody « s'est trompé ».
        self::assertNull($this->called($id, 'wrong'));
        $this->act($id, 'known', ['option' => 0]);
        self::assertSame(1, $this->called($id, 'wrong'));
        self::assertSame(0, $this->called($id, 'any'), 'somebody else than the one just called');

        // The next flash question keeps the answers of this one.
        $state = $this->act($id, 'next');
        self::assertSame([1, 'ask', 2], [$state['position'], $state['phase'], $state['options']]);
        // A click made on the question before, or twice, changes nothing.
        self::assertSame(1, $this->act($id, 'next', ['position' => 0])['position']);

        self::assertSame("/answer-cards/$id/report", $this->act($id, 'end', ['position' => 1])['url']);
        self::assertCount(1, $this->session()->getQuestions(), 'the question nobody answered is not kept');
        $this->assertScreens($this->teacher, ["/answer-cards/$id/report" => 200, "/answer-cards/$id/report?tab=people" => 200, "/answer-cards/$id" => 302, "/answer-cards/$id/remote" => 302]);
        self::assertStringContainsString('Ana', $this->body("/answer-cards/$id/report?tab=people"));
        // Over is over, for the phone left open on the desk too.
        self::assertSame("/answer-cards/$id/report", $this->act($id, 'scan', ['position' => 1])['url']);
        self::assertFalse($this->session()->isRunning());
    }

    public function testASecondVoteIsReadBesideTheFirst(): void
    {
        $id = $this->launch(['options' => '4']);
        $this->read($id, [0, 1, 1]);
        $this->act($id, 'known', ['option' => 0]);
        self::assertSame(1, $this->act($id, 'revote')['round']);
        // A card read for the first vote arrives late: it is not a second vote.
        $this->act($id, 'scan', ['round' => 1]);
        $this->act($id, 'read', ['round' => 0, 'reads' => [['card' => 1, 'option' => 3]]]);
        self::assertSame([], $this->session()->currentQuestion()->getSecondVotes());
        $this->act($id, 'read', ['round' => 1, 'reads' => [['card' => 2, 'option' => 0]]]);
        self::assertSame('done', $this->act($id, 'stop', ['round' => 1])['phase']);

        $question = $this->session()->currentQuestion();
        self::assertSame([[0 => 0, 1 => 1, 2 => 1], [1 => 0]], [$question->getFirstVotes(), $question->getSecondVotes()]);
        self::assertSame(1, $this->act($id, 'revote', ['round' => 1])['round'], 'there is no third vote');
    }

    public function testNoSecondVoteOnceTheAnswerIsOnTheBoard(): void
    {
        $id = $this->launch(['options' => '2']);
        $this->read($id, [0, 1, 1]);
        $this->act($id, 'known', ['option' => 0]);
        $this->act($id, 'answer', ['on' => true]);

        self::assertSame(0, $this->act($id, 'revote')['round']);
    }

    public function testASessionNobodyAnsweredLeavesNoTrace(): void
    {
        $id = $this->launch([]);
        $this->act($id, 'scan');
        self::assertSame('ask', $this->act($id, 'stop')['phase']);

        self::assertSame('/answer-cards', $this->act($id, 'end')['url']);
        self::assertSame([], $this->em()->getRepository(AnswerCardSession::class)->findAll());
        self::assertSame([], $this->em()->getRepository(AnswerCardQuestion::class)->findAll());
    }

    public function testAQuizIsPlayedWithTheQuestionsACardCanAnswer(): void
    {
        $quiz = $this->quiz();
        $id = $this->launch(['mode' => 'quiz', 'template' => $quiz->getId(), 'graded' => '1', 'scale' => '10', 'missedCard' => 'ignored']);
        $session = $this->session();
        self::assertSame(['Quel port pour HTTPS ?', 'Le ping utilise TCP.'], array_map(static fn (AnswerCardQuestion $question): string => $question->getStatement(), $session->getQuestions()));
        self::assertSame([1, 1], array_map(static fn (AnswerCardQuestion $question): ?int => $question->getCorrectOption(), $session->getQuestions()));
        self::assertTrue($session->isGraded());
        self::assertSame([10.0, 'ignored'], [$session->getScale(), $session->getMissedCard()->value]);

        // The quiz's right answers and options are the quiz's to say.
        $this->act($id, 'known', ['option' => 0]);
        $this->act($id, 'options', ['options' => '2']);
        self::assertSame([1, 4], [$this->session()->currentQuestion()->getCorrectOption(), \count($this->session()->currentQuestion()->getOptions())]);

        $this->read($id, [1, 1, 0]);
        self::assertSame(1, $this->act($id, 'next')['position']);
        self::assertSame(1, $this->act($id, 'next', ['position' => 1])['position'], 'the quiz has no third question');

        // Launching another session ends the one left open.
        $this->launch([]);
        self::assertFalse($this->em()->getRepository(AnswerCardSession::class)->findOneBy(['title' => 'Réseaux'])?->isRunning());
    }

    public function testWhatCannotBeLaunched(): void
    {
        $foreign = $this->quiz($this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'cards.colleague'));
        foreach ([['mode' => 'quiz', 'template' => $foreign->getId()], ['mode' => 'quiz'], ['graded' => '1', 'scale' => '0']] as $fields) {
            $this->client->request('POST', '/answer-cards', $fields + ['_token' => $this->csrfToken('answer_card'), 'program' => $this->program->getId()]);
            self::assertResponseRedirects('/answer-cards?class='.$this->program->getId());
        }
        $this->client->request('POST', '/answer-cards', ['_token' => $this->csrfToken('answer_card'), 'program' => 0]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/answer-cards', ['_token' => $this->csrfToken('answer_card'), 'program' => $this->program->getId(), 'batch' => 999999]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/answer-cards', ['_token' => 'wrong', 'program' => $this->program->getId()]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->em()->getRepository(AnswerCardSession::class)->findAll());
    }

    public function testTheMarksAreWrittenOnceEverybodyHasAnAnswer(): void
    {
        $topic = $this->topic();
        $id = $this->launch(['options' => 'tf', 'graded' => '1', 'topic' => $topic->getId(), 'scale' => '20']);
        // Cléo's card is never read: nobody decides for the teacher what that is worth.
        $this->read($id, [0, 1]);
        $this->act($id, 'known', ['option' => 0]);
        $this->act($id, 'end');

        $form = $this->client->request('GET', "/answer-cards/$id/grades");
        self::assertResponseIsSuccessful();
        self::assertSame((string) $topic->getId(), $form->filter('select[name=topic] option[selected]')->attr('value'));
        self::assertCount(0, $form->filter('input[name^="missing"][checked]'));

        $fields = ['topic' => $topic->getId(), 'name' => 'Vrai ou faux', 'date' => '2026-12-27', 'scale' => '20', 'coefficient' => '2', 'countedVote' => 'first', 'missedCard' => 'wrong'];
        self::assertSame(422, $this->grades($id, $fields));
        self::assertSame(422, $this->grades($id, ['topic' => ''] + $fields + ['missing' => [$this->students[2]->getId() => 'zero']]));
        self::assertSame(422, $this->grades($id, ['date' => 'demain'] + $fields + ['missing' => [$this->students[2]->getId() => 'zero']]));
        self::assertSame(200, $this->grades($id, $fields + ['preview' => '1']));
        self::assertSame([], $this->em()->getRepository(Evaluation::class)->findAll());

        self::assertSame(201, $this->grades($id, $fields + ['missing' => [$this->students[2]->getId() => 'absent']]));
        self::assertSame("/answer-cards/$id/report", $this->client->getResponse()->headers->get('Location'));
        $evaluation = $this->em()->getRepository(Evaluation::class)->findOneBy([]);
        self::assertInstanceOf(Evaluation::class, $evaluation);
        self::assertSame(['Vrai ou faux', 2.0], [$evaluation->getName(), $evaluation->getCoefficient()]);
        self::assertGreaterThan(new \DateTimeImmutable('+23 hours'), $evaluation->getVisibleAt());
        self::assertSame(['Ana' => 20.0, 'Bob' => 0.0, 'Cléo' => GradeStatus::Absent], $this->marks());

        // Again, on ten: the same evaluation, rewritten.
        self::assertSame(201, $this->grades($id, ['scale' => '10'] + $fields + ['missing' => [$this->students[2]->getId() => 'zero']]));
        self::assertCount(1, $this->em()->getRepository(Evaluation::class)->findAll());
        self::assertSame(['Ana' => 10.0, 'Bob' => 0.0, 'Cléo' => 0.0], $this->marks());

        $csv = $this->body("/answer-cards/$id/export.csv");
        self::assertStringStartsWith("\u{FEFF}\"Nom\";\"Prénom\";\"Q1\";\"Bonnes réponses\";\"Questions comptées\";\"Note sur 10\"\r\n", $csv);
        self::assertStringContainsString('"Ana";"A";"1";"1";"10"', $csv);
        self::assertStringContainsString('"Cléo";"";"0";"1";"0"', $csv);

        // The marks are the gradebook's: deleting the session takes none away.
        $this->client->request('POST', "/answer-cards/$id/delete", ['_token' => $this->csrfToken('answer_card')]);
        self::assertResponseRedirects('/answer-cards');
        self::assertSame([], $this->em()->getRepository(AnswerCardSession::class)->findAll());
        self::assertCount(3, $this->em()->getRepository(Grade::class)->findAll());
    }

    public function testAGroupRaisesOneCardForAllItsMembers(): void
    {
        $topic = $this->topic();
        [$ana, $bob, $cleo] = array_map(static fn (User $student): int => (int) $student->getId(), $this->students);
        $batch = new GroupBatch($this->program, $this->teacher, 'Binômes', [[$ana, $bob], [$cleo]]);
        $this->em()->persist($batch);
        $this->em()->flush();

        $id = $this->launch(['batch' => $batch->getId(), 'options' => '3']);
        self::assertSame([[1, 1, [$ana, $bob]], [2, 2, [$cleo]]], array_map(static fn (array $unit): array => [$unit['card'], $unit['group'], $unit['students']], $this->session()->getUnits()));
        $this->read($id, [2, 0]);
        $this->act($id, 'end');

        // The right answer, given afterwards; an ungraded session is converted all the same.
        self::assertStringNotContainsString('Note sur', $this->body("/answer-cards/$id/export.csv"));
        $question = $this->session()->getQuestions()[0];
        $this->client->request('POST', "/answer-cards/$id/questions/".$question->getId().'/answer', ['_token' => $this->csrfToken('answer_card'), 'option' => 2]);
        self::assertResponseRedirects("/answer-cards/$id/report");
        self::assertSame(2, $this->session()->getQuestions()[0]->getCorrectOption());

        // Bob was away that day: the group's mark is not his.
        self::assertSame(201, $this->grades($id, ['topic' => $topic->getId(), 'name' => 'Binômes', 'date' => '2026-12-27', 'scale' => '20', 'coefficient' => '1', 'missing' => [$bob => 'absent']]));
        self::assertSame(['Ana' => 20.0, 'Bob' => GradeStatus::Absent, 'Cléo' => 0.0], $this->marks());
        self::assertStringContainsString('"Ana";"1";"C";"1";"1";"20"', $this->body("/answer-cards/$id/export.csv"));
    }

    public function testTheNumbersStayWithTheirPeople(): void
    {
        // Gotenberg is a second container this environment does not reach.
        static::getContainer()->set(GotenbergClient::class, new GotenbergClient(new MockHttpClient(static fn (): MockResponse => new MockResponse("%PDF-1.4\n", ['response_headers' => ['content-type' => 'application/pdf']])), 'http://gotenberg.test'));
        $programId = $this->program->getId();
        $this->assertScreens($this->teacher, ['/answer-cards/cards' => 200, "/answer-cards/cards?class=$programId" => 200, "/answer-cards/cards?class=$programId&batch=999999" => 404]);

        foreach ([['what' => 'class'], ['what' => 'deck', 'format' => 'a5'], ['what' => 'one', 'number' => 7]] as $fields) {
            $this->client->request('POST', '/answer-cards/cards/print', $fields + ['_token' => $this->csrfToken('answer_card'), 'program' => $programId]);
            self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        }
        $this->client->request('POST', '/answer-cards/cards/print', ['what' => 'one', 'number' => 41, '_token' => $this->csrfToken('answer_card'), 'program' => $programId]);
        self::assertResponseRedirects();

        // Printed: Aaron joins at the top of the alphabet and takes card 4, nobody else's moves.
        $aaron = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'cards.aaron')->setFirstname('Aaron')->setLastname('Abel');
        $this->em()->find(Program::class, $programId)?->addStudent($aaron);
        $this->em()->flush();
        $this->client->request('POST', '/answer-cards/cards/number', ['_token' => $this->csrfToken('answer_card'), 'program' => $programId, 'key' => $this->students[0]->getId(), 'card' => 3]);
        self::assertResponseRedirects("/answer-cards/cards?class=$programId#numbers");

        $numbers = $this->em()->getRepository(AnswerCardNumbers::class)->findOneBy([]);
        self::assertInstanceOf(AnswerCardNumbers::class, $numbers);
        $this->em()->refresh($numbers);
        self::assertEquals([$aaron->getId() => 4, $this->students[0]->getId() => 3, $this->students[1]->getId() => 2, $this->students[2]->getId() => 1], $numbers->getNumbers());
    }

    public function testNobodyElseFindsASession(): void
    {
        $id = $this->launch([]);
        $this->read($id, [0, 1, 2]);
        $colleague = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'cards.other');
        $this->em()->find(Program::class, $this->program->getId())?->addTeacher($colleague);
        $this->em()->flush();

        foreach ([$colleague, $this->createUser(['ROLE_USER', 'ROLE_ADMIN'], 'cards.admin')] as $user) {
            $this->assertScreens($user, ['/answer-cards' => 200, "/answer-cards/$id" => 404, "/answer-cards/$id/remote" => 404, "/answer-cards/$id/state" => 404, "/answer-cards/$id/report" => 404, "/answer-cards/$id/export.csv" => 404, "/answer-cards/$id/grades" => 404]);
            foreach (['act', 'grades', 'delete'] as $gesture) {
                $this->client->request('POST', "/answer-cards/$id/$gesture", ['_token' => $this->csrfToken('answer_card')]);
                self::assertResponseStatusCodeSame(404);
            }
        }
        $this->assertScreens($this->students[0], ["/answer-cards/$id" => 403, "/answer-cards/$id/state" => 403]);
    }

    public function testTheAnswersGoWithTheSchoolYear(): void
    {
        $this->launch([]);
        $purge = new CommandTester(static::getContainer()->get(PurgePlatformActivityCommand::class));
        $purge->execute([]);
        self::assertCount(1, $this->em()->getRepository(AnswerCardSession::class)->findAll());

        // The last day still belongs to the year.
        $year = $this->em()->find(Program::class, $this->program->getId())?->getSchoolYear();
        self::assertNotNull($year);
        $year->setEndDate(new \DateTimeImmutable('today'));
        $this->em()->flush();
        $purge->execute([]);
        self::assertCount(1, $this->em()->getRepository(AnswerCardSession::class)->findAll());

        $year->setEndDate(new \DateTimeImmutable('yesterday'));
        $this->em()->flush();
        $purge->execute(['--dry-run' => true]);
        self::assertStringContainsString("1 séance(s) de cartes réponses d'une année", (string) preg_replace('/\s+/', ' ', $purge->getDisplay()));
        $purge->execute([]);
        self::assertSame(0, (int) $this->em()->createQuery('SELECT COUNT(s.id) FROM '.AnswerCardSession::class.' s')->getSingleScalarResult());
        self::assertSame(0, (int) $this->em()->createQuery('SELECT COUNT(q.id) FROM '.AnswerCardQuestion::class.' q')->getSingleScalarResult());
    }

    /** @param array<string, mixed> $fields */
    private function launch(array $fields): int
    {
        $this->client->request('POST', '/answer-cards', $fields + ['_token' => $this->csrfToken('answer_card'), 'program' => $this->program->getId(), 'mode' => 'flash']);
        self::assertResponseRedirects();
        self::assertSame(1, preg_match('#^/answer-cards/(\d+)$#', (string) $this->client->getResponse()->headers->get('Location'), $found));

        return (int) $found[1];
    }

    /**
     * Opens the reading and shows the cards 1, 2, 3… with these answers; closed by hand when some are missing.
     *
     * @param list<int> $options
     */
    private function read(int $id, array $options): void
    {
        $this->act($id, 'scan');
        $state = $this->act($id, 'read', ['reads' => array_map(static fn (int $index, int $option): array => ['card' => $index + 1, 'option' => $option], array_keys($options), $options)]);
        if (AnswerCardPhase::Scan->value === $state['phase']) {
            $this->act($id, 'stop');
        }
    }

    /**
     * One gesture on the first vote of the first question, unless told otherwise.
     *
     * @param array<string, mixed> $body
     *
     * @return array<array-key, mixed>
     *
     * @phpstan-impure
     */
    private function act(int $id, string $action, array $body = []): array
    {
        $this->client->request('POST', "/answer-cards/$id/act", server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode($body + ['_token' => $this->csrfToken('answer_card'), 'action' => $action, 'position' => 0, 'round' => 0]));
        self::assertResponseIsSuccessful();
        $state = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($state) ? $state : [];
    }

    /** @phpstan-impure */
    private function called(int $id, string $who): ?int
    {
        $this->act($id, 'call', ['who' => $who]);

        return $this->session()->getCalledUnit();
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @phpstan-impure
     */
    private function grades(int $id, array $fields): int
    {
        $this->client->request('POST', "/answer-cards/$id/grades", $fields + ['_token' => $this->csrfToken('answer_card')]);

        return $this->client->getResponse()->getStatusCode();
    }

    /** @return array<string, float|GradeStatus|null> by first name: the mark, or why there is none */
    private function marks(): array
    {
        $this->em()->clear();
        $marks = [];
        foreach ($this->em()->getRepository(Grade::class)->findAll() as $grade) {
            $marks[(string) $grade->getStudent()?->getFirstname()] = GradeStatus::Normal === $grade->getStatus() ? $grade->getValue() : $grade->getStatus();
        }
        ksort($marks);

        return $marks;
    }

    /** The one still running, or else the last one, as the database has it. */
    private function session(): AnswerCardSession
    {
        $this->em()->clear();
        $session = $this->em()->getRepository(AnswerCardSession::class)->findOneBy([], ['id' => 'DESC']);
        self::assertInstanceOf(AnswerCardSession::class, $session);

        return $session;
    }

    private function topic(): Topic
    {
        $group = new TopicGroup('Groupe de test', $this->program);
        $group->setCreatedBy($this->teacher);
        $topic = new Topic('Matière de test', $this->program, $group);
        $topic->setCreatedBy($this->teacher);
        $topic->addTeacher($this->teacher);
        $this->em()->persist($group);
        $this->em()->persist($topic);
        $this->em()->flush();

        return $topic;
    }

    /** Two questions a card can answer, and one it cannot. */
    private function quiz(?User $teacher = null): QuizTemplate
    {
        $quiz = (new QuizTemplate($teacher ?? $this->teacher))->setName('Réseaux');
        $quiz->setCreatedBy($quiz->getTeacher());
        $rank = 0;
        foreach ([
            ['Quel port pour HTTPS ?', QuestionType::Qcm, ['80' => false, '443 ' => true, '22' => false, '25' => false]],
            ['Lesquels sont des protocoles ?', QuestionType::QcmMulti, ['TCP' => true, 'UDP' => true]],
            ['Le ping utilise TCP.', QuestionType::VraiFaux, ['Vrai' => false, 'Faux' => true]],
        ] as [$label, $type, $answers]) {
            $question = (new QuizQuestion($quiz))->setType($type)->setLabel($label)->setOrderIndex(++$rank);
            foreach ($answers as $text => $right) {
                $question->addAnswer((new QuizAnswer($question))->setLabel(trim((string) $text))->setIsCorrect($right)->setOrderIndex(++$rank));
            }
            $quiz->addQuestion($question);
        }
        $this->em()->persist($quiz);
        $this->em()->flush();

        return $quiz;
    }

    private function body(string $path): string
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
