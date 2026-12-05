<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\FileLibraryNode;
use App\Entity\LessonSession;
use App\Entity\Program;
use App\Entity\Progression;
use App\Entity\ProgressionSeancePlacement;
use App\Entity\ProgressionSequence;
use App\Entity\SeanceInstance;
use App\Entity\SequenceInstance;
use App\Entity\Topic;
use App\Entity\TopicGroup;
use App\Entity\User;
use App\Enum\VisibilityLevel;
use App\Service\GotenbergClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A séquence written through the connector, copied for one class of one year, then planned in that
 * class's progression - created, reordered, adjusted, placed by hand and validated - through the
 * progression screens' own doors, and nobody else's progression reached on the way.
 */
class ClaudeConnectorProgressionToolsTest extends FunctionalTestCase
{
    use ClaudeConnectorTestTrait;

    private EntityManagerInterface $entityManager;
    private User $teacher;
    private Program $program;
    private Topic $topic;
    /** @var list<LessonSession> */
    private array $slots = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $admin = $this->createUser(['ROLE_USER', 'ROLE_ADMIN'], 'claude.admin');
        $this->teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'prof.claude');
        $this->program = $this->createProgram([], [$this->teacher], $admin);
        $this->program->setVisibility(VisibilityLevel::Everyone);

        $group = new TopicGroup('Groupe', $this->program);
        $group->setCreatedBy($admin);
        $this->topic = new Topic('B3 Automatisation', $this->program, $group);
        $this->topic->setCreatedBy($admin);
        $this->topic->addTeacher($this->teacher);
        $this->entityManager->persist($group);
        $this->entityManager->persist($this->topic);

        // Six weekly four-hour créneaux from next week on.
        for ($week = 1; $week <= 6; ++$week) {
            $this->slots[] = $this->slot(new \DateTimeImmutable(\sprintf('monday +%d weeks', $week)));
        }
        $this->entityManager->flush();
    }

    public function testASequenceIsWrittenCopiedForTheClassAndPlannedInItsProgression(): void
    {
        $token = $this->accessTokenFor($this->teacher);

        $sequence = $this->callTool($token, 'sequence_create', [
            'document' => json_decode((string) file_get_contents(__DIR__.'/../Fixtures/sequence-ansible.json'), true),
        ]);
        self::assertFalse($sequence['isError'], $sequence['text']);

        $copied = $this->callTool($token, 'sequence_instantiate', ['sequenceId' => $sequence['data']['id'], 'programId' => $this->program->getId()]);
        self::assertFalse($copied['isError'], $copied['text']);
        self::assertTrue($copied['data']['created']);
        self::assertSame(4, $copied['data']['seances']);
        $instanceId = $copied['data']['sequenceInstanceId'];
        self::assertIsInt($instanceId);

        // A retried call answers the copy already there rather than a second one.
        $again = $this->callTool($token, 'sequence_instantiate', ['sequenceId' => $sequence['data']['id'], 'programId' => $this->program->getId()]);
        self::assertFalse($again['isError'], $again['text']);
        self::assertFalse($again['data']['created']);
        self::assertSame($instanceId, $again['data']['sequenceInstanceId']);
        self::assertCount(1, $this->entityManager->getRepository(SequenceInstance::class)->findBy(['program' => $this->program]));

        $detail = $this->callTool($token, 'progression_get', ['topicId' => $this->topic->getId()]);
        self::assertSame([$instanceId], array_column((array) $detail['data']['unplannedSequences'], 'sequenceInstanceId'));

        $created = $this->callTool($token, 'progression_create', ['topicId' => $this->topic->getId(), 'sequences' => [['sequenceInstanceId' => $instanceId]]]);
        self::assertFalse($created['isError'], $created['text']);
        $progression = $created['data']['progression'];
        self::assertIsArray($progression);
        $sequences = $progression['sequences'];
        self::assertIsArray($sequences);
        self::assertCount(1, $sequences);
        $planned = $sequences[0];
        self::assertIsArray($planned);
        self::assertSame($instanceId, $planned['sequenceInstanceId']);
        $seances = $planned['seances'];
        self::assertIsArray($seances);
        self::assertCount(4, $seances);
        // Laid one after the other on the matière's créneaux, nothing confirmed yet.
        foreach ($seances as $index => $seance) {
            self::assertIsArray($seance);
            self::assertSame([['sessionId' => $this->slots[$index]->getId(), 'confirmed' => false]], array_map(
                static fn (array $placement): array => array_intersect_key($placement, array_flip(['sessionId', 'confirmed'])),
                (array) $seance['placements'],
            ));
        }

        $stored = $this->entityManager->getRepository(Progression::class)->findOneBy(['topic' => $this->topic]);
        self::assertInstanceOf(Progression::class, $stored);
        self::assertSame($this->teacher->getId(), $stored->getTeacher()?->getId());

        $twice = $this->callTool($token, 'progression_create', ['topicId' => $this->topic->getId()]);
        self::assertTrue($twice['isError']);
        self::assertStringContainsString('déjà une progression', $twice['text']);

        // Taken out of the plan, a séance frees its créneau and the next ones move up; a séance of
        // this class only is added at the end.
        $firstSeance = $seances[0];
        self::assertIsArray($firstSeance);
        $updated = $this->callTool($token, 'progression_update', [
            'progressionId' => $progression['id'],
            'sequences' => [[
                'id' => $planned['id'],
                'removeSeances' => [$firstSeance['id']],
                'addSeances' => [['title' => 'Bilan de la séquence', 'minutes' => 240, 'evaluation' => 'summative']],
            ]],
        ]);
        self::assertFalse($updated['isError'], $updated['text']);
        $planned = ((array) ((array) $updated['data']['progression'])['sequences'])[0];
        self::assertIsArray($planned);
        self::assertSame([$firstSeance['id']], array_column((array) $planned['removedSeances'], 'id'));
        $seances = $planned['seances'];
        self::assertIsArray($seances);
        self::assertCount(4, $seances);
        $last = $seances[3];
        self::assertIsArray($last);
        self::assertSame(['Bilan de la séquence', 'summative'], [$last['title'], $last['evaluation']]);
        $second = $seances[0];
        self::assertIsArray($second);
        self::assertSame($this->slots[0]->getId(), ((array) ((array) $second['placements'])[0])['sessionId']);

        // A créneau the séquence may not use is refused, and the refusal lists the ones it may.
        $outside = $this->callTool($token, 'progression_place_seance', ['progressionId' => $progression['id'], 'seanceId' => $last['id'], 'sessionIds' => [999999]]);
        self::assertTrue($outside['isError']);
        self::assertStringContainsString((string) $this->slots[5]->getId(), $outside['text']);

        $placed = $this->callTool($token, 'progression_place_seance', ['progressionId' => $progression['id'], 'seanceId' => $last['id'], 'sessionIds' => [$this->slots[5]->getId()]]);
        self::assertFalse($placed['isError'], $placed['text']);
        self::assertSame($this->slots[5]->getId(), ((array) ((array) ((array) $placed['data']['seance'])['placements'])[0])['sessionId']);

        $validated = $this->callTool($token, 'progression_validate', ['progressionId' => $progression['id']]);
        self::assertFalse($validated['isError'], $validated['text']);
        $placements = $this->entityManager->getRepository(ProgressionSeancePlacement::class)->findAll();
        self::assertCount(4, $placements);
        foreach ($placements as $placement) {
            self::assertTrue($placement->isConfirmed());
        }
    }

    public function testTheSequencesOfAProgressionAreReorderedAndGivenAStartDate(): void
    {
        $token = $this->accessTokenFor($this->teacher);
        $first = $this->instance('Première séquence', 1);
        $second = $this->instance('Deuxième séquence', 1);

        $created = $this->callTool($token, 'progression_create', ['topicId' => $this->topic->getId(), 'sequences' => [
            ['sequenceInstanceId' => $first->getId()],
            ['sequenceInstanceId' => $second->getId()],
        ]]);
        self::assertFalse($created['isError'], $created['text']);
        $progression = (array) $created['data']['progression'];
        $ids = array_column((array) $progression['sequences'], 'id');
        self::assertCount(2, $ids);

        $updated = $this->callTool($token, 'progression_update', [
            'progressionId' => $progression['id'],
            'sequenceOrder' => [$ids[1], $ids[0]],
            'sequences' => [['id' => $ids[0], 'startDate' => $this->slots[3]->getDay()?->format('Y-m-d')]],
        ]);
        self::assertFalse($updated['isError'], $updated['text']);
        $sequences = (array) ((array) $updated['data']['progression'])['sequences'];
        self::assertSame(['Deuxième séquence', 'Première séquence'], array_column($sequences, 'title'));
        $moved = $sequences[1];
        self::assertIsArray($moved);
        self::assertSame($this->slots[3]->getDay()?->format('Y-m-d'), $moved['firstDay']);
    }

    public function testAWrongIdRefusesTheWholeUpdate(): void
    {
        $token = $this->accessTokenFor($this->teacher);
        $instance = $this->instance('Seule séquence', 2);
        $created = $this->callTool($token, 'progression_create', ['topicId' => $this->topic->getId(), 'sequences' => [['sequenceInstanceId' => $instance->getId()]]]);
        $progression = (array) $created['data']['progression'];
        $sequenceId = ((array) ((array) $progression['sequences'])[0])['id'];

        $refused = $this->callTool($token, 'progression_update', [
            'progressionId' => $progression['id'],
            'sequences' => [['id' => $sequenceId, 'placeInTimetable' => false, 'removeSeances' => [999999]]],
        ]);

        self::assertTrue($refused['isError']);
        self::assertStringContainsString('Rien n\'a été modifié', $refused['text']);
        $this->entityManager->clear();
        $stored = $this->entityManager->getRepository(Progression::class)->find($progression['id']);
        self::assertInstanceOf(Progression::class, $stored);
        $sequence = $stored->getSequences()->first();
        self::assertInstanceOf(ProgressionSequence::class, $sequence);
        self::assertTrue($sequence->isPlaceInTimetable());
    }

    public function testNobodyElsesProgressionOrClassIsReached(): void
    {
        $colleague = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'prof.colleague');
        $this->program->addTeacher($colleague);
        $this->entityManager->flush();
        $instance = $this->instance('Séquence du titulaire', 1);

        $created = $this->callTool($this->accessTokenFor($this->teacher), 'progression_create', ['topicId' => $this->topic->getId()]);
        self::assertFalse($created['isError'], $created['text']);
        $progressionId = ((array) $created['data']['progression'])['id'];

        $colleagueToken = $this->accessTokenFor($colleague);
        // Not a titulaire of the matière: no plan of their own for it.
        $notHeld = $this->callTool($colleagueToken, 'progression_create', ['topicId' => $this->topic->getId()]);
        self::assertTrue($notHeld['isError']);
        self::assertStringContainsString('introuvable', $notHeld['text']);

        // Not named on the plan: it does not exist for them.
        $notTheirs = $this->callTool($colleagueToken, 'progression_add_sequences', ['progressionId' => $progressionId, 'sequences' => [['sequenceInstanceId' => $instance->getId()]]]);
        self::assertTrue($notTheirs['isError']);
        self::assertStringContainsString('introuvable', $notTheirs['text']);

        // And a class they do not teach takes no copy of theirs.
        $other = $this->createProgram([], [], $this->createUser(['ROLE_USER', 'ROLE_ADMIN'], 'other.author'));
        $sequence = $this->callTool($colleagueToken, 'sequence_create', [
            'document' => json_decode((string) file_get_contents(__DIR__.'/../Fixtures/sequence-ansible.json'), true),
        ]);
        $foreign = $this->callTool($colleagueToken, 'sequence_instantiate', ['sequenceId' => $sequence['data']['id'], 'programId' => $other->getId()]);
        self::assertTrue($foreign['isError']);
        self::assertStringContainsString('introuvable', $foreign['text']);
    }

    public function testTheExportIsDepositedInTheLibraryUnderTheScreensName(): void
    {
        // Gotenberg is a second container this environment does not reach: what is pinned is the
        // way the document travels, not how it is drawn.
        static::getContainer()->set(GotenbergClient::class, new GotenbergClient(
            new MockHttpClient(new MockResponse("%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n", ['response_headers' => ['content-type' => 'application/pdf']])),
            'http://gotenberg.test',
        ));
        $token = $this->accessTokenFor($this->teacher);
        $created = $this->callTool($token, 'progression_create', ['topicId' => $this->topic->getId(), 'sequences' => [['sequenceInstanceId' => $this->instance('Séquence exportée', 1)->getId()]]]);
        $progressionId = ((array) $created['data']['progression'])['id'];

        $export = $this->callTool($token, 'progression_export', ['progressionId' => $progressionId, 'mode' => 'undated']);

        self::assertFalse($export['isError'], $export['text']);
        self::assertSame('progression-b3-automatisation-test-1-sans-dates.pdf', $export['data']['name']);
        $file = $this->entityManager->find(FileLibraryNode::class, $export['data']['fileId']);
        self::assertInstanceOf(FileLibraryNode::class, $file);
        self::assertSame($this->teacher->getId(), $file->getOwner()->getId());
        self::assertIsString($export['data']['downloadUrl']);
        self::assertStringContainsString('/tools/file-library/'.$file->getId().'/download', $export['data']['downloadUrl']);

        // Somebody else's progression is not exported for them.
        $colleague = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'prof.colleague');
        $refused = $this->callTool($this->accessTokenFor($colleague), 'progression_export', ['progressionId' => $progressionId]);
        self::assertTrue($refused['isError']);
        self::assertStringContainsString('introuvable', $refused['text']);
    }

    private function slot(\DateTimeImmutable $day): LessonSession
    {
        $session = new LessonSession($this->program);
        $session->setDay($day);
        $session->setStartHour(new \DateTimeImmutable('08:00'));
        $session->setEndHour(new \DateTimeImmutable('12:00'));
        $session->setLength('4');
        $session->setTopic($this->topic);
        $session->setTeacher($this->teacher);
        $this->entityManager->persist($session);

        return $session;
    }

    /**
     * A copy of the class with $seances four-hour séances, as the library screen leaves one.
     */
    private function instance(string $title, int $seances): SequenceInstance
    {
        $instance = new SequenceInstance($this->program, $this->teacher);
        $instance->setTitre($title);
        $this->entityManager->persist($instance);

        for ($order = 1; $order <= $seances; ++$order) {
            $seance = new SeanceInstance($this->program, $this->teacher);
            $seance->setOrdre($order);
            $seance->setTitre(\sprintf('%s, séance %d', $title, $order));
            $seance->setDuree('240');
            $seance->setSequenceInstance($instance);
            $this->entityManager->persist($seance);
        }
        $this->entityManager->flush();
        $this->entityManager->refresh($instance);

        return $instance;
    }
}
