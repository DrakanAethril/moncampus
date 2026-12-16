<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallComment;
use App\Entity\WallEvent;
use App\Entity\WallList;
use App\Enum\WallEventType;
use App\Enum\WallFormat;
use App\Service\ObjectStore;
use App\Service\Wall\WallRights;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The history of a collaborative wall (design/validated/collaborative-walls-v2.md §7), through the
 * requests that write it: each gesture leaves its line, the same person at the same field leaves
 * one, and what was taken away comes back whole.
 */
class WallHistoryTest extends FunctionalTestCase
{
    private User $teacher;
    private User $colleague;
    private User $student;
    /** @var list<string> the objects handed to the deferred purge */
    private array $purged = [];

    protected function setUp(): void
    {
        parent::setUp();

        // See WallTest::setUp(): removing an object talks to S3 itself.
        $objectStore = $this->createStub(ObjectStore::class);
        $objectStore->method('storageKeyFor')->willReturnArgument(0);
        $objectStore->method('scheduleDeletion')->willReturnCallback(function (string $key): void {
            $this->purged[] = $key;
        });
        static::getContainer()->set(ObjectStore::class, $objectStore);

        $this->teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'history.teacher');
        $this->colleague = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'history.colleague');
        $this->student = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'history.student');
        $this->createProgram([$this->student], [$this->teacher]);
    }

    /**
     * Every gesture of the screens, one after the other, then the kinds of line found: a write
     * added without its line fails here, whatever the method it was added to.
     */
    public function testEveryGestureLeavesItsLine(): void
    {
        $this->client->loginUser($this->teacher);
        $this->client->request('GET', '/walls');
        $this->client->request('POST', '/walls', ['_token' => $this->csrfToken('wall'), 'title' => 'Mur', 'format' => 'columns', 'members' => [$this->colleague->getId()]]);
        $wall = $this->one(Wall::class, ['title' => 'Mur']);
        $other = $this->wall($this->teacher, 'Autre mur');
        [$todo, $doing] = $this->fresh($wall)->getLists()->toArray();
        $base = '/walls/'.$wall->getId();

        $this->post($base.'/settings', ['title' => 'Mur renommé']);
        $this->post($base.'/rights', ['rights' => WallRights::contribution()->toArray()]);
        $this->post($base.'/dates', ['opensAt' => '2026-01-05T08:00', 'closesAt' => '', 'afterClose' => 'closed']);
        $this->client->request('POST', $base.'/sharing', ['_token' => $this->csrfToken('wall'), 'members' => [$this->colleague->getId()], 'public' => '1']);
        $this->post($base.'/lists', ['title' => 'Idées']);
        $this->post('/walls/lists/'.$todo->getId().'/rename', ['title' => 'À faire vite']);
        $this->post('/walls/lists/'.$todo->getId().'/duplicate');
        $this->post('/walls/lists/'.$this->one(WallList::class, ['title' => 'Idées'])->getId().'/delete');
        $this->post($base.'/history/'.$this->event($wall, WallEventType::ListDeleted)->getId().'/restore', expected: 302);

        $card = $this->addCard($todo, 'Carte');
        $url = '/walls/cards/'.$card->getId();
        $this->post($url, ['text' => 'Bonjour']);
        $this->post($url.'/checklist', ['text' => 'Contexte']);
        $item = $this->fresh($card)->getChecklist()[0]['id'];
        $this->post($url.'/checklist/'.$item.'/toggle');
        $this->post($url.'/checklist/'.$item.'/delete');
        $this->post($url.'/comments', ['text' => 'Bien vu']);
        $this->post('/walls/comments/'.$this->one(WallComment::class, ['text' => 'Bien vu'])->getId().'/delete');
        $this->post($url.'/move', ['list' => $doing->getId()]);
        $this->post($url.'/duplicate');
        $this->post($url.'/delete');
        $this->post($base.'/history/'.$this->event($wall, WallEventType::CardDeleted)->getId().'/restore', expected: 302);

        foreach (['approve', 'reject'] as $gesture) {
            $pending = $this->addCard($todo, 'En attente '.$gesture);
            $this->em()->getConnection()->executeStatement("UPDATE wall_card SET status = 'pending' WHERE id = ?", [$pending->getId()]);
            $this->post('/walls/cards/'.$pending->getId().'/'.$gesture);
        }

        $leaving = $this->addCard($todo, 'Voyageuse');
        $target = $this->fresh($other)->getLists()->first();
        \assert($target instanceof WallList);
        $this->post('/walls/cards/'.$leaving->getId().'/transfer', ['mode' => 'move', 'list' => $target->getId()]);
        $this->post('/walls/lists/'.$todo->getId().'/transfer', ['mode' => 'move', 'wall' => $other->getId()]);

        $written = array_unique(array_map(
            static fn (WallEvent $event): string => $event->getType()->name,
            [...$this->events($wall), ...$this->events($other)],
        ));
        $expected = array_map(static fn (WallEventType $type): string => $type->name, WallEventType::cases());
        sort($written);
        sort($expected);
        self::assertSame($expected, $written);

        // Every one of them reads as a sentence: no key left untranslated on the screen.
        foreach ([$wall, $other] as $each) {
            $crawler = $this->history($each);
            self::assertStringNotContainsString('wallHistory', $crawler->filter('.cm-wall-history')->text());
            self::assertStringNotContainsString('%', $crawler->filter('.cm-wall-history')->text());
        }
    }

    public function testTheSamePersonAtTheSameFieldLeavesOneLine(): void
    {
        $wall = $this->wall($this->teacher, rights: WallRights::collaboration());
        $this->fresh($wall)->addMember($this->em()->getReference(User::class, $this->colleague->getId()));
        $this->em()->flush();
        $this->open($this->teacher, $wall);
        $card = $this->addCard($this->firstList($wall), 'Carte');
        $url = '/walls/cards/'.$card->getId();

        $this->post($url, ['text' => 'Bon']);
        $this->post($url, ['text' => 'Bonjour']);
        $this->post($url, ['text' => 'Bonjour à tous']);
        $changes = $this->events($wall, WallEventType::CardChanged);
        self::assertCount(1, $changes);
        self::assertSame([null, 'Bonjour à tous'], [$changes[0]->getData()['before'], $changes[0]->getData()['after']]);

        // Another field, then another person: a line each.
        $this->post($url, ['title' => 'Carte relue']);
        $this->open($this->colleague, $wall);
        $this->post($url, ['text' => 'Bonsoir']);
        self::assertCount(3, $this->events($wall, WallEventType::CardChanged));

        // Undone at once by whoever did it: nothing happened.
        $this->post($url, ['text' => 'Bonjour à tous']);
        self::assertCount(2, $this->events($wall, WallEventType::CardChanged));

        // Saved again as it was: nothing either. And past two minutes, a line of its own.
        $this->open($this->teacher, $wall);
        $this->post($url, ['text' => 'Bonjour à tous']);
        self::assertCount(2, $this->events($wall, WallEventType::CardChanged));
        $this->em()->getConnection()->executeStatement("UPDATE wall_event SET created_at = '2026-01-01 10:00:00'");
        $this->post($url, ['text' => 'Autre chose']);
        self::assertCount(3, $this->events($wall, WallEventType::CardChanged));
    }

    public function testADeletedCardComesBackWhole(): void
    {
        $wall = $this->wall($this->teacher);
        $card = new WallCard($this->firstList($wall), 'Exposé', $this->em()->getReference(User::class, $this->student->getId()));
        $card->setText("Deux\nlignes");
        $card->setChecklist([['id' => 'abcdef01', 'text' => 'Plan', 'done' => true]]);
        $card->setImageKey('walls/photo.png');
        $card->setFile('walls/notes.txt', 'notes.txt', 13);
        $card->writtenAt(new \DateTimeImmutable('2026-01-05 10:30:00'));
        $comment = new WallComment($card, $this->em()->getReference(User::class, $this->student->getId()), 'À relire');
        $comment->writtenAt(new \DateTimeImmutable('2026-01-06 11:00:00'));
        $this->em()->persist($card);
        $this->em()->persist($comment);
        $this->em()->persist(new WallCard($this->firstList($wall), 'Déjà là', null));
        $this->em()->flush();

        $this->open($this->teacher, $wall);
        $this->post('/walls/cards/'.$card->getId().'/delete');
        self::assertNull($this->em()->getRepository(WallCard::class)->findOneBy(['title' => 'Exposé']));
        $event = $this->event($wall, WallEventType::CardDeleted);
        self::assertEqualsCanonicalizing(['walls/photo.png', 'walls/notes.txt'], $event->getFileKeys());

        $crawler = $this->history($wall);
        $this->client->submit($crawler->filter('[data-event="'.$event->getId().'"] form')->form());
        self::assertResponseRedirects('/walls/'.$wall->getId().'/history');

        $back = $this->one(WallCard::class, ['title' => 'Exposé']);
        self::assertSame("Deux\nlignes", $back->getText());
        self::assertSame([['id' => 'abcdef01', 'text' => 'Plan', 'done' => true]], $back->getChecklist());
        self::assertSame(['walls/photo.png', 'walls/notes.txt', 'notes.txt', 13], [$back->getImageKey(), $back->getFileKey(), $back->getFileName(), $back->getFileSize()]);
        self::assertSame($this->student->getId(), $back->getAuthor()?->getId());
        self::assertSame('2026-01-05 10:30', $back->getCreatedAt()->format('Y-m-d H:i'));
        self::assertSame(0, $back->getPosition());
        $comments = $back->getComments()->toArray();
        self::assertCount(1, $comments);
        self::assertSame(['À relire', '2026-01-06'], [$comments[0]->getText(), $comments[0]->getCreatedAt()->format('Y-m-d')]);

        // Once: the line says so, and asking again brings nothing more.
        $crawler = $this->history($wall);
        self::assertCount(0, $crawler->filter('[data-event="'.$event->getId().'"] form'));
        $this->post('/walls/'.$wall->getId().'/history/'.$event->getId().'/restore', expected: 302);
        self::assertCount(1, $this->em()->getRepository(WallCard::class)->findBy(['title' => 'Exposé']));
    }

    public function testACardWhoseListIsGoneAsksWhereToGo(): void
    {
        $wall = $this->wall($this->teacher);
        $this->open($this->teacher, $wall);
        [$first, $second] = $this->fresh($wall)->getLists()->toArray();
        $card = $this->addCard($first, 'Orpheline');
        $this->addCard($first, 'Restée');
        $this->post('/walls/cards/'.$card->getId().'/delete');
        $this->post('/walls/lists/'.$first->getId().'/delete');
        $event = $this->event($wall, WallEventType::CardDeleted);
        $url = '/walls/'.$wall->getId().'/history/'.$event->getId().'/restore';

        $this->post($url, expected: 302);
        self::assertNull($this->em()->getRepository(WallCard::class)->findOneBy(['title' => 'Orpheline']));
        $crawler = $this->history($wall);
        $form = $crawler->filter('[data-event="'.$event->getId().'"] form')->form(['list' => (string) $second->getId()]);
        $this->client->submit($form);
        self::assertSame($second->getId(), $this->one(WallCard::class, ['title' => 'Orpheline'])->getList()->getId());

        // The list comes back last, with the card it held when it went.
        $this->post('/walls/'.$wall->getId().'/history/'.$this->event($wall, WallEventType::ListDeleted)->getId().'/restore', expected: 302);
        $lists = $this->fresh($wall)->getLists()->toArray();
        $list = end($lists);
        \assert($list instanceof WallList);
        self::assertSame('À faire', $list->getTitle());
        self::assertSame(['Restée'], array_values($list->getCards()->map(static fn (WallCard $each): string => $each->getTitle())->toArray()));
    }

    public function testATextGoesBackToWhatItSaid(): void
    {
        $wall = $this->wall($this->teacher);
        $card = new WallCard($this->firstList($wall), 'Carte', null);
        $card->setText('La bonne version');
        $card->setLink('https://example.org/a', 'Un lien');
        $this->em()->persist($card);
        $this->em()->flush();
        $this->open($this->teacher, $wall);

        $this->post('/walls/cards/'.$card->getId(), ['text' => 'Écrasé', 'linkUrl' => '']);
        $this->em()->getConnection()->executeStatement("UPDATE wall_event SET created_at = '2026-01-01 10:00:00'");
        foreach ($this->events($wall, WallEventType::CardChanged) as $event) {
            $this->post('/walls/'.$wall->getId().'/history/'.$event->getId().'/restore', expected: 302);
        }
        $card = $this->fresh($card);
        self::assertSame(['La bonne version', 'https://example.org/a', 'Un lien'], [$card->getText(), $card->getLinkUrl(), $card->getLinkTitle()]);
        self::assertCount(4, $this->events($wall, WallEventType::CardChanged));
    }

    public function testTheHistoryIsTheCreatorsAlone(): void
    {
        $wall = $this->wall($this->student, rights: WallRights::collaboration());
        $this->fresh($wall)->addMember($this->em()->getReference(User::class, $this->colleague->getId()));
        $this->em()->flush();
        $path = '/walls/'.$wall->getId().'/history';

        $this->assertScreens($this->student, [$path => 200, $path.'?about=&person=&page=' => 200, $path.'?about=cards&person=u1&page=9' => 200]);
        // A colleague named on it with every right, the student's own teacher who supervises it,
        // an administrator: for none of them does it exist.
        foreach ([$this->colleague, $this->teacher, $this->createUser(['ROLE_USER', 'ROLE_ADMIN'], 'history.admin')] as $other) {
            $this->assertScreens($other, [$path => 404]);
            $this->post($path.'/1/restore', expected: 404);
        }

        // A line of another wall is not restored through one's own.
        $own = $this->wall($this->student, 'Un autre');
        $this->open($this->student, $own);
        $card = $this->addCard($this->firstList($own), 'Perdue');
        $this->post('/walls/cards/'.$card->getId().'/delete');
        $this->post($path.'/'.$this->event($own, WallEventType::CardDeleted)->getId().'/restore', expected: 404);
    }

    /** @param list<string> $expected */
    #[DataProvider('filters')]
    public function testTheScreenNarrows(string $query, array $expected): void
    {
        $wall = $this->wall($this->teacher);
        $this->open($this->teacher, $wall);
        $this->addCard($this->firstList($wall), 'Une carte');
        $this->post('/walls/'.$wall->getId().'/lists', ['title' => 'Une liste']);

        $lines = $this->history($wall, str_replace('ME', 'u'.$this->teacher->getId(), $query))->filter('.cm-wall-history__what');
        self::assertCount(\count($expected), $lines);
        foreach ($expected as $index => $words) {
            self::assertStringContainsString($words, $lines->eq($index)->text());
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function filters(): iterable
    {
        yield 'everything, newest first' => ['', ['Une liste', 'Une carte']];
        yield 'the lists' => ['?about=lists', ['Une liste']];
        yield 'the cards, by me' => ['?about=cards&person=ME', ['Une carte']];
        yield 'by somebody else' => ['?person=u0', []];
    }

    public function testDeletingAWallTakesItsHistoryAndEveryFileItNames(): void
    {
        $wall = $this->wall($this->teacher);
        $card = new WallCard($this->firstList($wall), 'Carte', null);
        $card->setImageKey('walls/history-old.png');
        $this->em()->persist($card);
        $this->em()->flush();
        $this->open($this->teacher, $wall);

        $this->post('/walls/cards/'.$card->getId(), ['image' => '']);
        self::assertSame([], $this->purged, 'A picture replaced stays: the history shows it.');
        $this->client->request('POST', '/walls/'.$wall->getId().'/delete', ['_token' => $this->csrfToken('wall')]);
        self::assertResponseRedirects('/walls');
        self::assertSame(['walls/history-old.png'], $this->purged);
        self::assertSame(0, $this->em()->getRepository(WallEvent::class)->count());
    }

    public function testAMovedCardLeavesItsObjectsToTheWallItLeft(): void
    {
        static::getContainer()->get('uploads.storage')->write('walls/history-moved.png', 'x');
        $wall = $this->wall($this->teacher);
        $other = $this->wall($this->teacher, 'Autre mur');
        $card = new WallCard($this->firstList($wall), 'Carte', null);
        $card->setImageKey('walls/history-moved.png');
        $this->em()->persist($card);
        $this->em()->flush();
        $this->open($this->teacher, $wall);

        $this->post('/walls/cards/'.$card->getId().'/transfer', ['mode' => 'move', 'list' => $this->firstList($other)->getId()]);
        $moved = $this->fresh($card);
        self::assertSame($other->getId(), $moved->getWall()->getId());
        self::assertNotSame('walls/history-moved.png', $moved->getImageKey());
        self::assertSame(['walls/history-moved.png'], $this->event($wall, WallEventType::CardLeft)->getFileKeys());
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $criteria
     *
     * @return T
     */
    private function one(string $class, array $criteria): object
    {
        return $this->em()->getRepository($class)->findOneBy($criteria) ?? throw new \LogicException('No such row.');
    }

    /**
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

    private function wall(User $owner, string $title = 'Mur de test', ?WallRights $rights = null): Wall
    {
        $wall = new Wall($this->em()->getReference(User::class, $owner->getId()), $title, WallFormat::Columns);
        if (null !== $rights) {
            $wall->setRights($rights->withoutVisitors());
        }
        $this->em()->persist($wall);
        foreach (['À faire', 'Terminé'] as $position => $name) {
            $this->em()->persist(new WallList($wall, $name, $position));
        }
        $this->em()->flush();

        return $wall;
    }

    private function firstList(Wall $wall): WallList
    {
        $list = $this->fresh($wall)->getLists()->first();
        \assert($list instanceof WallList);

        return $list;
    }

    private function addCard(WallList $list, string $title): WallCard
    {
        $this->post('/walls/lists/'.$list->getId().'/cards', ['title' => $title]);

        return $this->one(WallCard::class, ['title' => $title]);
    }

    /** @return list<WallEvent> */
    private function events(Wall $wall, ?WallEventType $type = null): array
    {
        return $this->em()->getRepository(WallEvent::class)->findBy(array_filter(['wall' => $wall->getId(), 'type' => $type]), ['id' => 'ASC']);
    }

    private function event(Wall $wall, WallEventType $type): WallEvent
    {
        return $this->events($wall, $type)[0] ?? throw new \LogicException('No such line.');
    }

    private function open(User $user, Wall $wall): void
    {
        $this->client->loginUser($user);
        $this->client->request('GET', '/walls/'.$wall->getId());
        self::assertResponseIsSuccessful();
    }

    private function history(Wall $wall, string $query = ''): Crawler
    {
        $crawler = $this->client->request('GET', '/walls/'.$wall->getId().'/history'.$query);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /** @param array<string, mixed> $body */
    private function post(string $url, array $body = [], int $expected = 200): void
    {
        $this->client->request('POST', $url, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $this->csrfToken('wall'),
        ], content: (string) json_encode($body));
        self::assertResponseStatusCodeSame($expected, \sprintf('POST %s', $url));
    }
}
