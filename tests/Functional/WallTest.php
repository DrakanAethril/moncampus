<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\GroupBatch;
use App\Entity\Option;
use App\Entity\Program;
use App\Entity\ProgramStudentOption;
use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallList;
use App\Enum\VisibilityLevel;
use App\Enum\WallCardStatus;
use App\Enum\WallFormat;
use App\Service\ObjectStore;
use App\Service\Wall\WallRights;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * « Murs collaboratifs » through real requests (design/design_handoff_murs_collaboratifs): what the
 * screens write, and above all what the server refuses whatever the screen hides - « Les
 * permissions doivent être vérifiées côté serveur ».
 *
 * The rule itself is App\Service\Wall\WallAccess and has its own table of tests; these pin that
 * every door asks it.
 *
 * @phpstan-type WallState array{revision: int, board: string, settings: array{backgroundColor: ?string}, card: ?string, toast: array{message: string, url: string}}
 */
class WallTest extends FunctionalTestCase
{
    private User $teacher;
    private User $colleague;
    private User $student;
    private User $classmate;
    private User $stranger;
    private Program $program;

    protected function setUp(): void
    {
        parent::setUp();

        // The test environment keeps uploads in a directory, but removing an object goes through
        // App\Service\ObjectStore, which talks to S3 itself - and claiming a staged upload removes
        // the staged copy. The double sends that removal to the same directory, as
        // App\Tests\Service\StagedUploadStoreTest does; without it the upload test would need a
        // bucket. Swapped before anything else is asked of the container: a service already built
        // cannot be replaced.
        $storage = static::getContainer()->get('uploads.storage');
        $objectStore = $this->createStub(ObjectStore::class);
        $objectStore->method('storageKeyFor')->willReturnArgument(0);
        $objectStore->method('remove')->willReturnCallback(static function (string $key) use ($storage): void {
            $storage->delete($key);
        });
        static::getContainer()->set(ObjectStore::class, $objectStore);

        $this->teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'wall.teacher');
        $this->colleague = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'wall.colleague');
        $this->student = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'wall.student');
        $this->classmate = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'wall.classmate');
        $this->stranger = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'wall.stranger');
        $this->program = $this->createProgram([$this->student, $this->classmate], [$this->teacher]);
        // A formation starts visible to the administration alone; a teacher is only offered the
        // classes they can see, which is the virtual board's rule and the wall's.
        $this->program->setVisibility(VisibilityLevel::Everyone);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    public function testANewWallOpensOnTheListsOfItsFormat(): void
    {
        $this->client->loginUser($this->teacher);
        $this->client->request('GET', '/walls');
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/walls', ['_token' => $this->csrfToken('wall'), 'title' => 'Projet AP', 'format' => 'columns']);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame(['À faire', 'En cours', 'Terminé'], $crawler->filter('.cm-wall-list__title')->each(static fn ($node): string => $node->text()));

        $this->client->request('POST', '/walls', ['_token' => $this->csrfToken('wall'), 'title' => 'Veille', 'format' => 'grid']);
        $wall = $this->em()->getRepository(Wall::class)->findOneBy(['title' => 'Veille']);
        self::assertInstanceOf(Wall::class, $wall);
        self::assertSame(['Cartes'], $wall->getLists()->map(static fn (WallList $list): string => $list->getTitle())->toArray());

        $crawler = $this->client->request('GET', '/walls');
        self::assertCount(2, $crawler->filter('.cm-wall-tile'));
    }

    /**
     * A page of its own: the class first, its Options only once it is chosen, and « public » off.
     */
    public function testTheCreationPageAsksForTheClassBeforeItsOptions(): void
    {
        $this->client->loginUser($this->teacher);
        $crawler = $this->client->request('GET', '/walls/new');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.cm-wall-subset'), 'Nothing to narrow this class by.');
        self::assertCount(1, $crawler->filter('.cm-wall-chip input[name="programs[]"]'));
        self::assertCount(1, $crawler->filter('input[name="public"]:not([checked])'));

        $option = (new Option('Solutions logicielles', 'SLAM', '#336699'))->setCreatedBy($this->em()->getReference(User::class, $this->teacher->getId()));
        $this->em()->persist($option);
        $this->em()->getReference(Program::class, $this->program->getId())->addOption($option);
        $this->em()->flush();

        $crawler = $this->client->request('GET', '/walls/new');
        $subset = $crawler->filter('.cm-wall-subset');
        self::assertCount(1, $subset);
        self::assertNotNull($subset->attr('hidden'));
        self::assertSame(['Toute la classe', 'SLAM'], $subset->filter('.cm-wall-chip')->each(static fn ($node): string => $node->text()));
        self::assertNull($crawler->filter('[data-wall-sharing-target="pick"]')->attr('name'), 'The class itself is « Toute la classe ».');

        $this->client->request('POST', '/walls', [
            '_token' => $this->csrfToken('wall'),
            'title' => 'Pour les SLAM',
            'format' => 'columns',
            'options' => [$this->program->getId() => [$option->getId()]],
        ]);
        $wall = $this->em()->getRepository(Wall::class)->findOneBy(['title' => 'Pour les SLAM']);
        self::assertInstanceOf(Wall::class, $wall);
        self::assertFalse($wall->isPublic());
        self::assertCount(0, $wall->getPrograms());
        self::assertCount(1, $wall->getOptions());

        // « Partager » opens on what was chosen.
        $crawler = $this->open($this->teacher, $wall);
        self::assertNull($crawler->filter('.cm-wall-subset')->attr('hidden'));
        self::assertCount(1, $crawler->filter('.cm-wall-subset input[checked]'));
    }

    public function testACardIsWrittenFilledMovedAndDeleted(): void
    {
        $wall = $this->wall($this->teacher);
        [$todo, $done] = $wall->getLists()->toArray();
        $this->open($this->teacher, $wall);

        $state = $this->post('/walls/lists/'.$todo->getId().'/cards', ['title' => '  Rédiger le   cahier des charges ']);
        self::assertStringContainsString('Rédiger le cahier des charges', $state['board']);
        $card = $this->em()->getRepository(WallCard::class)->findOneBy(['title' => 'Rédiger le cahier des charges']);
        self::assertInstanceOf(WallCard::class, $card);
        $url = '/walls/cards/'.$card->getId();

        // Only the fields named are written: the label leaves the text alone, and the reverse.
        $this->post($url, ['text' => 'Besoins et contraintes.']);
        $this->post($url, ['label' => 'Analyse', 'labelTone' => 'blue']);
        $this->post($url, ['linkUrl' => 'ovhcloud.com/fr/vps']);
        $card = $this->fresh($card);
        self::assertSame('Besoins et contraintes.', $card->getText());
        self::assertSame('Analyse', $card->getLabel());
        self::assertSame('https://ovhcloud.com/fr/vps', $card->getLinkUrl());
        self::assertSame('ovhcloud.com', $card->getLinkTitle());

        $this->post($url, ['linkUrl' => 'javascript:alert(1)'], 422);

        $this->post($url.'/checklist', ['text' => 'Contexte']);
        $card = $this->fresh($card);
        $item = $card->getChecklist()[0]['id'];
        $state = $this->post($url.'/checklist/'.$item.'/toggle?card='.$card->getId());
        self::assertStringContainsString('☑ 1/1', $state['board']);
        self::assertStringContainsString('Checklist · 1/1', $state['card']);

        // The requests above left the entity manager cleared: the list is fetched again.
        $second = new WallCard($this->fresh($done), 'Déjà fait', $this->em()->getReference(User::class, $this->teacher->getId()));
        $this->em()->persist($second);
        $this->em()->flush();
        $state = $this->post($url.'/move', ['list' => $done->getId(), 'before' => $second->getId()]);
        // Drawn in the order just written, in the very answer of the request that moved it.
        self::assertLessThan(strpos($state['board'], 'Déjà fait'), strpos($state['board'], 'Rédiger le cahier des charges'));
        $card = $this->fresh($card);
        $second = $this->fresh($second);
        self::assertSame($done->getId(), $card->getList()->getId());
        self::assertSame([0, 1], [$card->getPosition(), $second->getPosition()]);

        $state = $this->post($url.'/duplicate');
        self::assertSame('Carte dupliquée', $state['toast']['message']);
        self::assertStringContainsString('Rédiger le cahier des charges (copie)', $state['board']);

        $state = $this->post($url.'/delete?card='.$card->getId());
        self::assertNull($state['card']);
        self::assertNull($this->em()->getRepository(WallCard::class)->findOneBy(['title' => 'Rédiger le cahier des charges']));
    }

    public function testNobodyOutsideAWallReachesItNotEvenAnAdministrator(): void
    {
        $wall = $this->wall($this->teacher);
        $card = $this->card($wall, $this->teacher);
        $paths = ['/walls/'.$wall->getId(), '/walls/'.$wall->getId().'/state', '/walls/'.$wall->getId().'/projection', '/walls/'.$wall->getId().'/destinations'];

        $this->assertScreens($this->teacher, array_fill_keys($paths, 200));
        foreach ([$this->colleague, $this->student, $this->createUser(['ROLE_USER', 'ROLE_ADMIN'], 'wall.admin')] as $outsider) {
            $this->assertScreens($outsider, array_fill_keys($paths, 404));
            $this->post('/walls/cards/'.$card->getId(), ['title' => 'Piraté'], 404);
            $this->post('/walls/lists/'.$card->getList()->getId().'/cards', ['title' => 'Intrus'], 404);
            $this->post('/walls/'.$wall->getId().'/settings', ['moderated' => true], 404);
            $this->post('/walls/'.$wall->getId().'/rights', ['rights' => ['student' => ['card_create']]], 404);
            $this->post('/walls/lists/'.$card->getList()->getId().'/lock', ['locked' => true], 404);
        }

        // A tutor has no walls at all: the list itself does not exist for them.
        $this->assertScreens($this->createUser(['ROLE_USER', 'ROLE_TUTOR'], 'wall.tutor'), ['/walls' => 404]);
    }

    public function testAClassSharedWithReadsUntilTheCreatorGrantsMore(): void
    {
        $wall = $this->wall($this->teacher);
        $wall->addProgram($this->em()->getReference(Program::class, $this->program->getId()));
        $this->em()->flush();
        [$todo] = $wall->getLists()->toArray();
        $teachersCard = $this->card($wall, $this->teacher);

        // A wall is born read-only for everybody but its creator: nothing to write with on the page…
        $crawler = $this->open($this->student, $wall);
        self::assertCount(0, $crawler->filter('[data-action="wall#openShare"], [data-action="wall#openSettings"], .cm-wall-list__more, .cm-wall-newlist, .cm-wall-list__addbtn'));
        self::assertCount(1, $this->client->request('GET', '/walls?tab=shared')->filter('.cm-wall-tile'));

        // …and every request refused all the same.
        $this->post('/walls/'.$wall->getId().'/settings', ['moderated' => true], 403);
        $this->post('/walls/'.$wall->getId().'/rights', ['rights' => ['student' => ['card_create']]], 403);
        $this->post('/walls/'.$wall->getId().'/lists', ['title' => 'Liste pirate'], 403);
        $this->post('/walls/lists/'.$todo->getId().'/cards', ['title' => 'Trop tôt'], 403);
        $this->post('/walls/lists/'.$todo->getId().'/delete', [], 403);
        $this->post('/walls/lists/'.$todo->getId().'/lock', ['locked' => true], 403);
        $this->post('/walls/cards/'.$teachersCard->getId(), ['title' => 'Réécrite'], 403);
        $this->post('/walls/cards/'.$teachersCard->getId().'/delete', [], 403);
        $this->post('/walls/cards/'.$teachersCard->getId().'/duplicate', [], 403);
        $this->post('/walls/cards/'.$teachersCard->getId().'/transfer', ['mode' => 'copy', 'list' => $todo->getId()], 403);
        $this->client->request('POST', '/walls/'.$wall->getId().'/delete', ['_token' => $this->csrfToken('wall')]);
        self::assertResponseStatusCodeSame(403);

        // « Créer » the cards for the students: one's own card is then one's own to change.
        $this->open($this->teacher, $wall);
        $this->post('/walls/'.$wall->getId().'/rights', ['rights' => ['teacher' => [], 'student' => ['card_create']]]);
        $crawler = $this->open($this->student, $wall);
        self::assertGreaterThan(0, $crawler->filter('.cm-wall-list__addbtn')->count());
        $this->post('/walls/lists/'.$todo->getId().'/cards', ['title' => 'Idée de l’étudiant']);
        $own = $this->em()->getRepository(WallCard::class)->findOneBy(['title' => 'Idée de l’étudiant']);
        self::assertInstanceOf(WallCard::class, $own);
        $this->post('/walls/cards/'.$own->getId(), ['text' => 'Mon texte']);
        $this->post('/walls/cards/'.$teachersCard->getId(), ['title' => 'Réécrite'], 403);
        // An unknown gesture is refused whole, never half-written.
        $this->open($this->teacher, $wall);
        $this->post('/walls/'.$wall->getId().'/rights', ['rights' => ['student' => ['card_create', 'everything']]], 422);
        self::assertSame(['card_create'], $this->fresh($wall)->getRights()->toArray()['student']);

        // A locked list takes nothing, not even from someone who may write.
        $this->post('/walls/lists/'.$todo->getId().'/lock', ['locked' => true]);
        self::assertTrue($this->fresh($todo)->isLocked());
        $this->open($this->student, $wall);
        $this->post('/walls/lists/'.$todo->getId().'/cards', ['title' => 'Verrouillée'], 403);
        $this->post('/walls/cards/'.$own->getId(), ['text' => 'Encore'], 403);

        // Unlocked, and « Modifier » given on the cards: the teacher's card becomes theirs to change.
        $this->open($this->teacher, $wall);
        $this->post('/walls/lists/'.$todo->getId().'/lock', ['locked' => false]);
        $this->post('/walls/'.$wall->getId().'/rights', ['rights' => ['student' => ['card_create', 'card_edit']]]);
        $this->open($this->student, $wall);
        $this->post('/walls/cards/'.$teachersCard->getId(), ['title' => 'Réécrite à plusieurs']);
        $this->post('/walls/cards/'.$teachersCard->getId().'/delete', [], 403);
    }

    public function testACardAwaitingValidationIsShownToItsAuthorAndTheManagersOnly(): void
    {
        $wall = $this->wall($this->teacher);
        $wall->addProgram($this->em()->getReference(Program::class, $this->program->getId()))->setModerated(true)->setRights(WallRights::contribution());
        $this->em()->flush();
        [$todo] = $wall->getLists()->toArray();

        $this->open($this->student, $wall);
        $state = $this->post('/walls/lists/'.$todo->getId().'/cards', ['title' => 'Proposition à valider']);
        self::assertStringContainsString('Proposition à valider', $state['board']);
        self::assertStringContainsString('En attente', $state['board']);
        $card = $this->em()->getRepository(WallCard::class)->findOneBy(['title' => 'Proposition à valider']);
        self::assertInstanceOf(WallCard::class, $card);
        self::assertSame(WallCardStatus::Pending, $card->getStatus());
        // Its author may not validate their own card.
        $this->post('/walls/cards/'.$card->getId().'/approve', [], 403);

        $this->open($this->classmate, $wall);
        self::assertStringNotContainsString('Proposition à valider', $this->get('/walls/'.$wall->getId().'/state')['board']);
        self::assertNull($this->get('/walls/'.$wall->getId().'/state?card='.$card->getId())['card']);
        $this->post('/walls/cards/'.$card->getId(), ['title' => 'Vue quand même'], 404);
        self::assertStringNotContainsString('Proposition à valider', (string) $this->client->request('GET', '/walls/'.$wall->getId().'/projection')->html());

        $this->open($this->teacher, $wall);
        self::assertStringContainsString('Valider', $this->get('/walls/'.$wall->getId().'/state')['board']);
        // Never projected while it waits, even by whoever may read it.
        self::assertStringNotContainsString('Proposition à valider', (string) $this->client->request('GET', '/walls/'.$wall->getId().'/projection')->html());
        $this->post('/walls/cards/'.$card->getId().'/approve');

        $this->open($this->classmate, $wall);
        self::assertStringContainsString('Proposition à valider', $this->get('/walls/'.$wall->getId().'/state')['board']);
    }

    public function testCommentsAreRefusedUntilTheGridAllowsThem(): void
    {
        $wall = $this->wall($this->teacher);
        $wall->addProgram($this->em()->getReference(Program::class, $this->program->getId()));
        $this->em()->flush();
        $card = $this->card($wall, $this->teacher);
        $url = '/walls/cards/'.$card->getId().'/comments';

        $this->open($this->student, $wall);
        $this->post($url, ['text' => 'Trop tôt'], 403);

        $this->open($this->teacher, $wall);
        $this->post('/walls/'.$wall->getId().'/rights', ['rights' => ['student' => ['comment']]]);

        $this->open($this->student, $wall);
        $state = $this->post($url.'?card='.$card->getId(), ['text' => 'Pensez au RGPD.']);
        self::assertStringContainsString('Pensez au RGPD.', $state['card']);
        $card = $this->fresh($card);
        $comment = $card->getComments()->first();
        self::assertNotFalse($comment);

        // A comment is its author's to withdraw and the wall's runners' to remove - not a classmate's.
        $this->open($this->classmate, $wall);
        $this->post('/walls/comments/'.$comment->getId().'/delete', [], 403);
        $this->open($this->teacher, $wall);
        $this->post('/walls/comments/'.$comment->getId().'/delete');
    }

    public function testACardIsCopiedAndMovedToAnotherWall(): void
    {
        $source = $this->wall($this->teacher, 'Projet AP');
        $target = $this->wall($this->teacher, 'Veille');
        $foreign = $this->wall($this->colleague, 'Mur du collègue');
        $card = $this->card($source, $this->teacher, 'Comparatif VPS');
        $card->setChecklist([['id' => 'abcdef01', 'text' => 'OVH', 'done' => true]]);
        $this->em()->flush();
        [, $targetDone] = $target->getLists()->toArray();

        $this->open($this->teacher, $source);
        // The walls offered are one's own, the current one included - never a colleague's.
        $offered = $this->client->request('GET', '/walls/'.$source->getId().'/destinations?kind=card')
            ->filter('.cm-wall-dest__title')->each(static fn ($node): string => $node->text());
        sort($offered);
        self::assertSame(['Projet AP', 'Veille'], $offered);

        $state = $this->post('/walls/cards/'.$card->getId().'/transfer', ['mode' => 'copy', 'list' => $targetDone->getId()]);
        self::assertSame('Carte copiée dans « Veille › Terminé »', $state['toast']['message']);
        self::assertSame('/walls/'.$target->getId(), $state['toast']['url']);
        $copies = $this->em()->getRepository(WallCard::class)->findBy(['title' => 'Comparatif VPS']);
        self::assertCount(2, $copies);
        $copy = array_values(array_filter($copies, static fn (WallCard $each): bool => $each->getId() !== $card->getId()))[0];
        self::assertSame($targetDone->getId(), $copy->getList()->getId());
        self::assertSame('OVH', $copy->getChecklist()[0]['text']);

        // A wall one has no hand on is no destination, whatever the request names.
        [$foreignList] = $foreign->getLists()->toArray();
        $this->post('/walls/cards/'.$card->getId().'/transfer', ['mode' => 'move', 'list' => $foreignList->getId()], 404);

        $state = $this->post('/walls/cards/'.$card->getId().'/transfer?card='.$card->getId(), ['mode' => 'move', 'list' => $targetDone->getId()]);
        self::assertSame('Carte déplacée dans « Veille › Terminé »', $state['toast']['message']);
        self::assertNull($state['card']);
        self::assertStringNotContainsString('Comparatif VPS', $state['board']);

        [$sourceTodo] = $source->getLists()->toArray();
        $state = $this->post('/walls/lists/'.$sourceTodo->getId().'/transfer', ['mode' => 'copy', 'wall' => $target->getId()]);
        self::assertSame('Liste copiée dans « Veille »', $state['toast']['message']);
        $this->post('/walls/lists/'.$sourceTodo->getId().'/transfer', ['mode' => 'copy', 'wall' => $foreign->getId()], 404);
    }

    public function testATeacherSharesWithColleaguesAndTheirOwnClasses(): void
    {
        $wall = $this->wall($this->teacher);
        $this->open($this->teacher, $wall);

        self::assertSame(['Wall.colleague Test · personnel'], $this->people('colleague'));
        // The students of one's own classes are offered by name too, told apart from colleagues.
        self::assertSame(['Wall.student Test · étudiant'], $this->people('wall.student'));
        self::assertSame([], $this->people('stranger'));

        $this->client->request('POST', '/walls/'.$wall->getId().'/sharing', [
            '_token' => $this->csrfToken('wall'),
            'programs' => [$this->program->getId()],
            'members' => [$this->colleague->getId(), $this->stranger->getId()],
        ]);
        self::assertResponseRedirects('/walls/'.$wall->getId());
        $wall = $this->fresh($wall);
        self::assertSame([$this->colleague->getId()], $wall->getMembers()->map(static fn (User $user): ?int => $user->getId())->getValues());
        self::assertCount(1, $wall->getPrograms());

        // The colleague reads the wall, and runs it only once the grid says so.
        $crawler = $this->open($this->colleague, $wall);
        self::assertCount(0, $crawler->filter('[data-action="wall#openSettings"]'));
        $this->post('/walls/'.$wall->getId().'/settings', ['moderated' => true], 403);
        $this->open($this->teacher, $wall);
        $this->post('/walls/'.$wall->getId().'/rights', ['rights' => ['teacher' => ['wall_edit', 'list_create', 'card_create']]]);

        // Even then they neither share, nor set the rights, nor delete it.
        $crawler = $this->open($this->colleague, $wall);
        self::assertCount(1, $crawler->filter('[data-action="wall#openSettings"]'));
        self::assertCount(0, $crawler->filter('[data-action="wall#openShare"]'));
        $this->post('/walls/'.$wall->getId().'/settings', ['moderated' => true]);
        $this->post('/walls/'.$wall->getId().'/rights', ['rights' => ['student' => ['card_create']]], 403);
        $this->client->request('POST', '/walls/'.$wall->getId().'/sharing', ['_token' => $this->csrfToken('wall')]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/walls/'.$wall->getId().'/delete', ['_token' => $this->csrfToken('wall')]);
        self::assertResponseStatusCodeSame(403);

        // A class the owner does not teach is not theirs to add.
        $other = $this->wall($this->colleague);
        $this->open($this->colleague, $other);
        $this->client->request('POST', '/walls/'.$other->getId().'/sharing', ['_token' => $this->csrfToken('wall'), 'programs' => [$this->program->getId()]]);
        $other = $this->fresh($other);
        self::assertCount(0, $other->getPrograms());
    }

    public function testAWallIsSharedWithAnOptionAGroupAndNamedStudents(): void
    {
        $program = $this->em()->getReference(Program::class, $this->program->getId());
        $slam = (new Option('Solutions logicielles', 'SLAM', '#336699'))->setCreatedBy($this->em()->getReference(User::class, $this->teacher->getId()));
        $this->em()->persist($slam);
        $program->addOption($slam);
        $student = $this->em()->getReference(User::class, $this->student->getId());
        $this->em()->persist(new ProgramStudentOption($program, $student, $slam));
        $lot = new GroupBatch($program, $this->em()->getReference(User::class, $this->teacher->getId()), 'TP réseau', [[(int) $this->student->getId()], [(int) $this->classmate->getId()]]);
        $foreignLot = new GroupBatch($program, $this->em()->getReference(User::class, $this->colleague->getId()), 'Lot du collègue', [[(int) $this->classmate->getId()]]);
        $this->em()->persist($lot);
        $this->em()->persist($foreignLot);
        $this->em()->flush();
        $wall = $this->wall($this->teacher);
        $url = '/walls/'.$wall->getId();

        // The form lists the Options and the groups of the lots one may read, class by class.
        $crawler = $this->open($this->teacher, $wall);
        self::assertStringContainsString('SLAM', $crawler->filter('.cm-wall-subset')->text());
        self::assertStringContainsString('TP réseau · Groupe 2', $crawler->filter('.cm-wall-subset')->text());
        self::assertStringNotContainsString('Lot du collègue', $crawler->filter('.cm-wall-subset')->text());

        // An Option opens the wall to its students and to nobody else of the class.
        $this->share($wall, ['options' => [$program->getId() => [$slam->getId()]]]);
        $this->assertScreens($this->student, [$url => 200]);
        self::assertCount(1, $this->client->request('GET', '/walls?tab=shared')->filter('.cm-wall-tile'));
        $this->assertScreens($this->classmate, [$url => 404]);
        self::assertCount(0, $this->client->request('GET', '/walls?tab=shared')->filter('.cm-wall-tile'));

        // A group replaces it: the second one of the lot. A colleague's own lot is dropped.
        $this->share($wall, ['groups' => [$lot->getId() => [2], $foreignLot->getId() => [1]]]);
        self::assertCount(1, $this->fresh($wall)->getGroups());
        $this->assertScreens($this->student, [$url => 404]);
        $this->assertScreens($this->classmate, [$url => 200]);
        self::assertCount(1, $this->client->request('GET', '/walls?tab=shared')->filter('.cm-wall-tile'));
        // Posted again as the form would: nothing is doubled, the group stays.
        $this->share($wall, ['groups' => [$lot->getId() => [2]]]);
        self::assertCount(1, $this->fresh($wall)->getGroups());

        // The lot deleted, the wall is open to nobody through it.
        $this->em()->remove($this->em()->find(GroupBatch::class, $lot->getId()) ?? throw new \LogicException());
        $this->em()->flush();
        $this->assertScreens($this->classmate, [$url => 404]);

        // A student named by a teacher, among their classes' students alone.
        $this->share($wall, ['members' => [$this->classmate->getId(), $this->stranger->getId()]]);
        $this->assertScreens($this->classmate, [$url => 200]);
        $this->assertScreens($this->stranger, [$url => 404]);
        $this->assertScreens($this->student, [$url => 404]);
    }

    public function testAWallKeepsItsDates(): void
    {
        $wall = $this->wall($this->teacher);
        $wall->addProgram($this->em()->getReference(Program::class, $this->program->getId()))->setRights(WallRights::collaboration());
        $this->em()->flush();
        [$todo] = $wall->getLists()->toArray();
        $url = '/walls/'.$wall->getId();
        $at = static fn (string $when): string => new \DateTimeImmutable($when)->format('Y-m-d\TH:i');

        // The dates are the creator's, in order, and dates.
        $this->open($this->student, $wall);
        $this->post($url.'/dates', ['opensAt' => '', 'closesAt' => '', 'afterClose' => 'closed'], 403);
        $this->open($this->teacher, $wall);
        $this->post($url.'/dates', ['opensAt' => $at('+2 days'), 'closesAt' => $at('+1 day'), 'afterClose' => 'closed'], 422);
        $this->post($url.'/dates', ['opensAt' => 'demain', 'closesAt' => '', 'afterClose' => 'closed'], 422);
        $this->post($url.'/dates', ['opensAt' => '', 'closesAt' => '', 'afterClose' => 'jamais'], 422);

        // Not open yet: the student is told when, and shown nothing of it.
        $this->post($url.'/dates', ['opensAt' => $at('+1 day'), 'closesAt' => '', 'afterClose' => 'closed']);
        $crawler = $this->open($this->student, $wall);
        self::assertStringContainsString('Ce mur ouvre le '.new \DateTimeImmutable('+1 day')->format('d/m/Y'), $crawler->filter('.cm-wall-empty')->text());
        self::assertCount(0, $crawler->filter('.cm-wall-list__title'));
        $this->client->request('GET', $url.'/state');
        self::assertResponseStatusCodeSame(404);
        $this->post('/walls/lists/'.$todo->getId().'/cards', ['title' => 'En avance'], 404);
        self::assertStringContainsString('Ouvre le', $this->client->request('GET', '/walls?tab=shared')->filter('.cm-wall-tile')->text());
        self::assertCount(2, $this->open($this->teacher, $wall)->filter('.cm-wall-list__title'));

        // Closed « en lecture seule »: read, written by its creator alone.
        $this->post($url.'/dates', ['opensAt' => '', 'closesAt' => $at('-1 hour'), 'afterClose' => 'read_only']);
        $crawler = $this->open($this->student, $wall);
        self::assertCount(2, $crawler->filter('.cm-wall-list__title'));
        self::assertCount(0, $crawler->filter('.cm-wall-list__addbtn'));
        $this->post('/walls/lists/'.$todo->getId().'/cards', ['title' => 'En retard'], 403);
        $this->open($this->teacher, $wall);
        $this->post('/walls/lists/'.$todo->getId().'/cards', ['title' => 'Corrigé']);

        // Closed for good.
        $this->post($url.'/dates', ['opensAt' => '', 'closesAt' => $at('-1 hour'), 'afterClose' => 'closed']);
        $crawler = $this->open($this->student, $wall);
        self::assertStringContainsString('Ce mur est fermé depuis le', $crawler->filter('.cm-wall-empty')->text());
        // Somebody it was never shared with learns nothing, not even its dates.
        $this->assertScreens($this->stranger, [$url => 404]);
    }

    public function testAStudentInvitesClassmatesAndTheirTeachersAndNobodyElse(): void
    {
        $this->client->loginUser($this->student);
        $this->client->request('GET', '/walls');
        self::assertSame(['Wall.classmate Test · étudiant', 'Wall.teacher Test · personnel'], $this->people(''));

        $this->client->request('POST', '/walls', [
            '_token' => $this->csrfToken('wall'),
            'title' => 'Révisions',
            'format' => 'grid',
            'programs' => [$this->program->getId()],
            'members' => [$this->classmate->getId(), $this->teacher->getId(), $this->stranger->getId(), $this->colleague->getId()],
        ]);
        $wall = $this->em()->getRepository(Wall::class)->findOneBy(['title' => 'Révisions']);
        self::assertInstanceOf(Wall::class, $wall);
        self::assertCount(0, $wall->getPrograms());
        $members = $wall->getMembers()->map(static fn (User $user): ?int => $user->getId())->getValues();
        sort($members);
        $expected = [$this->classmate->getId(), $this->teacher->getId()];
        sort($expected);
        self::assertSame($expected, $members);

        // The teacher is invited on the student's wall, under the grid's teacher row: no settings for them.
        $crawler = $this->open($this->teacher, $wall);
        self::assertCount(0, $crawler->filter('[data-action="wall#openSettings"]'));
        $this->post('/walls/'.$wall->getId().'/settings', ['moderated' => true], 403);
    }

    public function testTheTeachersOfAClassReadItsStudentsWallsFromMursEtudiants(): void
    {
        $own = $this->wall($this->student, 'Révisions de l’étudiant');
        $group = $this->wall($this->classmate, 'Projet du groupe');
        $group->addMember($this->em()->getReference(User::class, $this->student->getId()));
        // A teacher's wall shared with the class is not a student's: it has no place in the list.
        $teachers = $this->wall($this->teacher, 'Mur de l’enseignant');
        $teachers->addProgram($this->em()->getReference(Program::class, $this->program->getId()));
        $strangers = $this->wall($this->stranger, 'Mur d’une autre classe');
        $this->em()->flush();
        $card = $this->card($own, $this->student);

        // One class taught: the menu's address goes straight to it.
        $this->client->loginUser($this->teacher);
        $this->client->request('GET', '/walls/students');
        self::assertResponseRedirects('/walls/students/'.$this->program->getId());
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $sections = $crawler->filter('.cm-wall-section');
        self::assertCount(2, $sections);
        self::assertSame(['Révisions de l’étudiant'], $sections->eq(0)->filter('.cm-wall-roster__title')->each(static fn ($node): string => $node->text()));
        self::assertSame(['Projet du groupe'], $sections->eq(1)->filter('.cm-wall-roster__title')->each(static fn ($node): string => $node->text()));
        self::assertStringContainsString('Wall.classmate Test', $sections->eq(1)->text());
        self::assertStringContainsString('Wall.student Test', $sections->eq(1)->text());

        // The wall opens, read-only: nothing to write with on the page, and nothing accepted.
        $crawler = $this->client->request('GET', '/walls/'.$own->getId().'?class='.$this->program->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.cm-wall-list__addbtn, .cm-wall-list__more, .cm-wall-newlist, [data-action="wall#openSettings"], [data-action="wall#openShare"]'));
        self::assertStringContainsString('Murs étudiants', $crawler->filter('.cm-breadcrumb')->text());
        [$list] = $this->fresh($own)->getLists()->toArray();
        $this->post('/walls/lists/'.$list->getId().'/cards', ['title' => 'Carte de l’enseignant'], 403);
        $this->post('/walls/cards/'.$card->getId(), ['title' => 'Corrigée'], 403);
        $this->post('/walls/'.$own->getId().'/settings', ['moderated' => true], 403);
        $this->assertScreens($this->teacher, ['/walls/'.$group->getId() => 200, '/walls/'.$strangers->getId() => 404]);

        // A colleague who does not teach the class has no class to pick, and no wall to read.
        $this->assertScreens($this->colleague, [
            '/walls/students' => 200,
            '/walls/students/'.$this->program->getId() => 404,
            '/walls/'.$own->getId() => 404,
        ]);
        // Neither does an administrator who is not a teacher: the screen does not exist for them.
        $admin = $this->createUser(['ROLE_USER', 'ROLE_ADMIN'], 'wall.admin');
        $this->assertScreens($admin, ['/walls/students' => 404, '/walls/'.$own->getId() => 404]);
        $this->assertScreens($this->student, ['/walls/students' => 404]);

        // The student is told, where they share, who else reads their walls.
        $this->client->loginUser($this->student);
        self::assertStringContainsString('Les enseignants de votre classe peuvent consulter vos murs.', $this->client->request('GET', '/walls/new')->html());
        $this->client->loginUser($this->teacher);
        self::assertStringNotContainsString('Les enseignants de votre classe', $this->client->request('GET', '/walls/new')->html());
    }

    public function testALabelTakesAnyColorAndItsInkFollows(): void
    {
        $wall = $this->wall($this->teacher);
        $card = $this->card($wall, $this->teacher);
        $this->open($this->teacher, $wall);
        $url = '/walls/cards/'.$card->getId();

        $state = $this->post($url, ['label' => 'Urgent', 'labelTone' => '#12344D']);
        self::assertStringContainsString('style="background: #12344d; color: #ffffff"', $state['board']);

        $state = $this->post($url, ['label' => 'Urgent', 'labelTone' => '#ffe600']);
        self::assertStringContainsString('style="background: #ffe600; color: #000000"', $state['board']);

        // The text alone keeps the colour; what is neither a tone nor a colour is refused.
        $this->post($url, ['label' => 'Très urgent']);
        $this->post($url, ['label' => 'Urgent', 'labelTone' => 'red;}'], 422);
        self::assertSame('#ffe600', $this->fresh($card)->getLabelColor());

        // A copy and the projection wear it too.
        $this->post($url.'/duplicate');
        $copy = $this->em()->getRepository(WallCard::class)->findOneBy(['title' => 'Carte (copie)']);
        self::assertSame('#ffe600', $copy?->getLabelColor());
        $this->client->request('GET', '/walls/'.$wall->getId().'/projection');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('background: #ffe600; color: #000000', (string) $this->client->getResponse()->getContent());

        // The history names the colour.
        $this->client->request('GET', '/walls/'.$wall->getId().'/history');
        self::assertStringContainsString('Très urgent · #ffe600', (string) $this->client->getResponse()->getContent());

        $state = $this->post($url, ['label' => 'Analyse', 'labelTone' => 'blue']);
        self::assertStringContainsString('cm-wall-tag--blue', $state['board']);
        self::assertNull($this->fresh($card)->getLabelColor());
    }

    public function testTheGroundIsHandedToTheCanvasAndToTheProjection(): void
    {
        $wall = $this->wall($this->teacher);
        $this->open($this->teacher, $wall);

        $state = $this->post('/walls/'.$wall->getId().'/settings', ['backgroundColor' => '#f1e6cc']);

        // The stylesheet draws it from this property: on the canvas, or on the whole screen.
        self::assertStringContainsString('--cm-wall-ground-color: #f1e6cc', $state['board']);
        self::assertStringContainsString('has-ground', $state['board']);
        // The projection is outside the canvas and reads the settings.
        self::assertSame('#f1e6cc', $state['settings']['backgroundColor']);

        $state = $this->post('/walls/'.$wall->getId().'/settings', ['backgroundColor' => '']);
        self::assertStringNotContainsString('has-ground', $state['board']);
    }

    public function testAPictureAndAFileReachACardThroughTheStagingEndpoint(): void
    {
        $wall = $this->wall($this->teacher);
        $card = $this->card($wall, $this->teacher);
        $this->open($this->teacher, $wall);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        $image = $this->stage('photo.png', (string) $png);
        $text = $this->stage('notes.txt', "Compte rendu\n");

        // A file that is not a picture is refused as one, and the card is left as it was.
        $this->post('/walls/cards/'.$card->getId(), ['image' => $text], 422);

        $this->post('/walls/cards/'.$card->getId(), ['image' => $image]);
        $this->post('/walls/cards/'.$card->getId(), ['file' => $this->stage('notes.txt', "Compte rendu\n")]);
        $card = $this->fresh($card);
        self::assertStringStartsWith('walls/', (string) $card->getImageKey());
        self::assertStringEndsWith('.png', (string) $card->getImageKey());
        self::assertSame('notes.txt', $card->getFileName());
        self::assertSame(13, $card->getFileSize());

        // A copy owns copies of the two objects, never the same keys.
        $this->post('/walls/cards/'.$card->getId().'/duplicate');
        $copy = $this->em()->getRepository(WallCard::class)->findOneBy(['title' => 'Carte (copie)']);
        self::assertInstanceOf(WallCard::class, $copy);
        self::assertNotNull($copy->getImageKey());
        self::assertNotSame($card->getImageKey(), $copy->getImageKey());
        self::assertNotSame($card->getFileKey(), $copy->getFileKey());

        $this->post('/walls/cards/'.$card->getId(), ['image' => '', 'file' => '']);
        $card = $this->fresh($card);
        self::assertNull($card->getImageKey());
        self::assertNull($card->getFileKey());
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * The row as the database now holds it. A request resets the kernel's services, the entity
     * manager among them, so what a test built before it is detached afterwards.
     *
     * @template T of Wall|WallList|WallCard
     *
     * @param T $entity
     *
     * @return T
     */
    private function fresh(object $entity): object
    {
        return $this->em()->find($entity::class, $entity->getId()) ?? throw new \LogicException('The row is gone.');
    }

    private function wall(User $owner, string $title = 'Mur de test'): Wall
    {
        $wall = new Wall($this->em()->getReference(User::class, $owner->getId()), $title, WallFormat::Columns);
        $this->em()->persist($wall);
        foreach (['À faire', 'Terminé'] as $position => $name) {
            $this->em()->persist(new WallList($wall, $name, $position));
        }
        $this->em()->flush();

        return $wall;
    }

    private function card(Wall $wall, User $author, string $title = 'Carte'): WallCard
    {
        $list = $wall->getLists()->first();
        \assert($list instanceof WallList);
        $card = new WallCard($list, $title, $this->em()->getReference(User::class, $author->getId()));
        $this->em()->persist($card);
        $this->em()->flush();

        return $card;
    }

    /** Signs somebody in and opens the wall - which is also what creates the session a token needs. */
    private function open(User $user, Wall $wall): \Symfony\Component\DomCrawler\Crawler
    {
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/walls/'.$wall->getId());
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * A request the way the page makes one, and its answer read as the page reads it. A refusal
     * answers another document (`error`, `message`); the callers that expect one do not read it.
     *
     * @param array<string, mixed> $body
     *
     * @return WallState
     */
    private function post(string $url, array $body = [], int $expected = 200): array
    {
        $this->client->request('POST', $url, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $this->csrfToken('wall'),
        ], content: (string) json_encode($body));
        self::assertResponseStatusCodeSame($expected, \sprintf('POST %s', $url));

        /** @var WallState $state */
        $state = (array) json_decode((string) $this->client->getResponse()->getContent(), true);

        return $state;
    }

    /** @return WallState */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        /** @var WallState $state */
        $state = (array) json_decode((string) $this->client->getResponse()->getContent(), true);

        return $state;
    }

    /** @param array<string, mixed> $audience the sharing form, as its owner posts it */
    private function share(Wall $wall, array $audience): void
    {
        $this->open($this->teacher, $wall);
        $this->client->request('POST', '/walls/'.$wall->getId().'/sharing', ['_token' => $this->csrfToken('wall'), ...$audience]);
        self::assertResponseRedirects('/walls/'.$wall->getId());
    }

    /** @return list<string> */
    private function people(string $search): array
    {
        $this->client->request('GET', '/walls/people?q='.urlencode($search));
        self::assertResponseIsSuccessful();
        /** @var array{results: list<array{id: int, text: string}>} $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);

        return array_column($answer['results'], 'text');
    }

    private function stage(string $name, string $bytes): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'wall-test-');
        file_put_contents($path, $bytes);
        $this->client->request('POST', '/uploads/stage', files: ['file' => new UploadedFile($path, $name, null, null, true)], server: [
            'HTTP_X_CSRF_TOKEN' => $this->csrfToken('staged-upload'),
        ]);
        self::assertResponseIsSuccessful();

        /** @var array{token: string} $staged */
        $staged = json_decode((string) $this->client->getResponse()->getContent(), true);

        return $staged['token'];
    }
}
