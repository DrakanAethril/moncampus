<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallComment;
use App\Entity\WallEvent;
use App\Entity\WallList;
use App\Enum\Feature;
use App\Enum\WallAfterClose;
use App\Enum\WallCardStatus;
use App\Enum\WallEventType;
use App\Enum\WallFormat;
use App\Service\Wall\WallRights;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A wall open to everybody (design/validated/collaborative-walls-v2.md §5), end to end: its creator
 * opens it from « Partager », a visitor without an account reads it at /wall/{code}, gives a
 * pseudonym to write what the Visitor row allows, and is known again by a cookie.
 */
class WallPublicTest extends FunctionalTestCase
{
    private const array VISITORS_WRITE = ['visitor' => ['card_create', 'comment']];

    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'publicwall.teacher');
        $this->student = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'publicwall.student');
        $this->createProgram([$this->student], [$this->teacher]);
    }

    public function testItsCreatorOpensItFromTheSharingAndClosesIt(): void
    {
        $wall = $this->wall($this->teacher);
        $this->share($this->teacher, $wall, ['public' => '1']);

        $opened = $this->fresh($wall);
        self::assertTrue($opened->isPublic());
        $code = (string) $opened->getPublicCode();
        self::assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{6}$/', $code);
        self::assertCount(1, $this->lines($wall, WallEventType::PublicChanged));

        $page = $this->client->request('GET', '/walls/'.$wall->getId());
        self::assertStringContainsString('/wall/'.$code, $page->filter('.cm-wall-link')->html());
        self::assertCount(8 + 8 + 7, $page->filter('[data-wall-target="right"]'), 'The Visitor row appears, without « Mur · modifier ».');
        $this->client->request('GET', '/walls/'.$wall->getId().'/qr');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<svg', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString($code, (string) $this->client->getResponse()->getContent());

        $this->post('/walls/'.$wall->getId().'/rights', ['rights' => self::VISITORS_WRITE]);
        $this->em()->getConnection()->executeStatement("UPDATE wall_event SET created_at = '2026-01-01 10:00:00'");
        $this->share($this->teacher, $wall, []);
        $closed = $this->fresh($wall);
        self::assertFalse($closed->isPublic());
        self::assertSame([], $closed->getRights()->toArray()['visitor'], 'Opened again, it is read-only to visitors.');
        self::assertCount(2, $this->lines($wall, WallEventType::PublicChanged));
        $this->client->request('GET', '/walls/'.$wall->getId().'/qr');
        self::assertResponseStatusCodeSame(404);
        $this->signOut();
        $this->client->request('GET', '/wall/'.$code);
        self::assertResponseStatusCodeSame(404);

        // The code is the wall's for good: a QR code printed for it is right again.
        $this->share($this->teacher, $wall, ['public' => '1']);
        self::assertSame($code, $this->fresh($wall)->getPublicCode());
    }

    public function testAStudentsWallIsNeverPublic(): void
    {
        $wall = $this->wall($this->student);
        $this->share($this->student, $wall, ['public' => '1']);
        self::assertFalse($this->fresh($wall)->isPublic());
        self::assertCount(0, $this->client->request('GET', '/walls/'.$wall->getId())->filter('[name="public"]'));
    }

    public function testAVisitorReadsWithoutBeingAskedAnything(): void
    {
        $wall = $this->publicWall();
        $this->card($wall, 'Carte du professeur');
        $pending = $this->card($wall, 'Carte en attente');
        $pending->setStatus(WallCardStatus::Pending);
        $this->em()->flush();

        $page = $this->visit();
        self::assertStringContainsString('Carte du professeur', $page->filter('.cm-wall-canvas')->text());
        self::assertStringNotContainsString('Carte en attente', $page->html());
        self::assertCount(0, $page->filter('.cm-wall-list__addbtn, .cm-wall-list__more, .cm-wall-newlist'), 'Read-only, as every new wall is.');
        self::assertCount(0, $page->filter('[data-action*="openSettings"], [data-action*="openShare"], [data-action*="enterProjection"]'));
        // Whoever passes by reads « Prénom N. », never the full name nor the login.
        self::assertStringContainsString('Publicwall.teacher T.', $page->html());
        self::assertStringNotContainsString('Publicwall.teacher Test', $page->html());
        self::assertSame('noindex', $page->filter('meta[name="robots"]')->attr('content'));

        $this->client->request('GET', '/wall/pub234/state?view=grid');
        self::assertResponseIsSuccessful();
        $state = $this->answer();
        self::assertNull($state['settings'] ?? null);

        // The wall's own screens stay what they were to a visitor: the sign-in page.
        $this->client->request('GET', '/walls/'.$wall->getId());
        self::assertResponseRedirects();
    }

    public function testAVisitorWritesUnderAPseudonymWhatTheGridAllows(): void
    {
        $wall = $this->publicWall(self::VISITORS_WRITE);
        $teachers = $this->card($wall, 'Carte du professeur');
        $list = $this->firstList($wall)->getId();
        $this->visit();

        $refused = $this->post('/wall/PUB234/lists/'.$list.'/cards', ['title' => 'Sans nom'], 422);
        self::assertSame('wallGuestNameRequiredMessage', $refused['error']);

        foreach (['x' => 'wallGuestNameTooShortMessage', 'Connard' => 'wallGuestNameRefusedMessage', 'publicwall.teacher test' => 'wallGuestNameTakenMessage'] as $name => $message) {
            self::assertSame($message, $this->post('/wall/PUB234/name', ['name' => $name], 422)['error']);
        }
        $this->post('/wall/PUB234/name', ['name' => ' Léa  <b>']);
        $state = $this->post('/wall/PUB234/lists/'.$list.'/cards', ['title' => 'Carte de Léa']);
        self::assertStringContainsString('Carte de Léa', $state['board']);

        $card = $this->one(WallCard::class, ['title' => 'Carte de Léa']);
        self::assertNull($card->getAuthor());
        self::assertSame('Léa', $card->getGuestName());
        self::assertSame(64, \strlen((string) $card->getGuestTokenHash()));

        // Her own card is hers to change, the teacher's is not; a list is not hers to add.
        $this->post('/wall/PUB234/cards/'.$card->getId(), ['text' => 'Bonjour']);
        $this->post('/wall/PUB234/cards/'.$card->getId().'/checklist', ['text' => 'Contexte']);
        $this->post('/wall/PUB234/cards/'.$teachers->getId(), ['text' => 'Pris'], 403);
        $this->post('/wall/PUB234/cards/'.$teachers->getId().'/delete', expected: 403);
        $this->post('/wall/PUB234/lists', ['title' => 'Une liste'], 403);
        $this->post('/wall/PUB234/lists/'.$list.'/delete', expected: 403);
        $this->post('/wall/PUB234/cards/'.$teachers->getId().'/comments', ['text' => 'Merci']);
        self::assertSame('Léa', $this->one(WallComment::class, ['text' => 'Merci'])->getAuthorName());

        // No file by this address, whatever is sent.
        foreach (['image', 'file'] as $field) {
            self::assertSame('wallGuestNoFileMessage', $this->post('/wall/PUB234/cards/'.$card->getId(), [$field => 'a-token'], 422)['error']);
        }

        // The open card offers her what she may do, and neither a file nor a copy elsewhere.
        $this->client->request('GET', '/wall/PUB234/state?card='.$card->getId());
        $open = new Crawler($this->answer()['card'] ?? '');
        self::assertGreaterThan(0, $open->filter('[data-wall-editor-param="text"]')->count());
        self::assertCount(0, $open->filter('[data-action="wall#pickFile"], [data-action="wall#openTransfer"]'));
        self::assertStringNotContainsString('/walls/', $open->html());

        // Another browser is another visitor: not her card, and not her name.
        $this->signOut();
        $this->visit();
        self::assertSame('wallGuestNameTakenMessage', $this->post('/wall/PUB234/name', ['name' => 'lea'], 422)['error']);
        $this->post('/wall/PUB234/name', ['name' => 'Tom']);
        $this->post('/wall/PUB234/cards/'.$card->getId(), ['text' => 'Pris'], 403);

        // Their creator reads the visitors' names in the history.
        $this->client->loginUser($this->teacher);
        self::assertStringContainsString('Léa', $this->client->request('GET', '/walls/'.$wall->getId().'/history')->text());
    }

    public function testAVisitorWithEveryRightOfTheRowUsesEveryGesture(): void
    {
        $wall = $this->publicWall(['visitor' => ['list_create', 'list_edit', 'list_delete', 'card_create', 'card_edit', 'card_delete', 'comment']]);
        $card = $this->card($wall, 'Carte du professeur');
        [$first, $second] = $this->fresh($wall)->getLists()->toArray();
        $page = $this->visit();
        self::assertCount(0, $page->filter('[data-action="wall#openTransfer"]'));
        self::assertStringNotContainsString('/walls/', $page->filter('.cm-wall-canvas')->html(), 'Every gesture goes to the public address.');
        $this->post('/wall/PUB234/name', ['name' => 'Léa']);

        $this->post('/wall/PUB234/lists', ['title' => 'Idées']);
        $this->post('/wall/PUB234/lists/'.$first->getId().'/rename', ['title' => 'À faire vite']);
        $this->post('/wall/PUB234/lists/'.$first->getId().'/color', ['color' => '#dfeee5']);
        $this->post('/wall/PUB234/lists/'.$first->getId().'/duplicate');
        $this->post('/wall/PUB234/cards/'.$card->getId().'/move', ['list' => $second->getId()]);
        self::assertSame($second->getId(), $this->fresh($card)->getList()->getId());
        $this->post('/wall/PUB234/cards/'.$card->getId().'/duplicate');
        $this->post('/wall/PUB234/cards/'.$card->getId().'/checklist', ['text' => 'Contexte']);
        $item = $this->fresh($card)->getChecklist()[0]['id'];
        $this->post('/wall/PUB234/cards/'.$card->getId().'/checklist/'.$item.'/toggle');
        $this->post('/wall/PUB234/cards/'.$card->getId().'/checklist/'.$item.'/delete');
        $this->post('/wall/PUB234/cards/'.$card->getId().'/comments', ['text' => 'Merci']);
        $this->post('/wall/PUB234/comments/'.$this->one(WallComment::class, ['text' => 'Merci'])->getId().'/delete');
        $this->post('/wall/PUB234/cards/'.$card->getId().'/delete');
        $this->post('/wall/PUB234/lists/'.$first->getId().'/delete');

        // A locked list takes nothing from anybody but the creator, and another wall's card is not there.
        $locked = $this->fresh($second);
        $locked->setLocked(true);
        $other = $this->card($this->wall($this->teacher, 'Un autre'), 'Ailleurs');
        $this->em()->flush();
        $this->post('/wall/PUB234/lists/'.$second->getId().'/cards', ['title' => 'Non'], 403);
        $this->post('/wall/PUB234/cards/'.$other->getId(), ['title' => 'Non'], 404);
        $this->post('/wall/PUB234/lists/'.$other->getList()->getId().'/rename', ['title' => 'Non'], 404);
    }

    public function testAModeratedWallKeepsAVisitorsCardForItsAuthorAndTheCreator(): void
    {
        $wall = $this->publicWall(self::VISITORS_WRITE);
        $this->fresh($wall)->setModerated(true);
        $this->em()->flush();
        $this->visit();
        $this->post('/wall/PUB234/name', ['name' => 'Léa']);
        $state = $this->post('/wall/PUB234/lists/'.$this->firstList($wall)->getId().'/cards', ['title' => 'À valider']);
        self::assertStringContainsString('À valider', $state['board']);
        self::assertStringNotContainsString('wall#post:stop', (new Crawler($state['board']))->filter('.cm-wall-card')->html(), 'She validates nothing.');

        $this->signOut();
        self::assertStringNotContainsString('À valider', $this->visit()->html());
    }

    public function testAnAccountIsSentToTheWallAndAnOutsideOneStaysUnderItsName(): void
    {
        $wall = $this->publicWall(['student' => ['card_create'], 'visitor' => ['comment']]);
        $card = $this->card($wall, 'Carte du professeur');

        $this->client->loginUser($this->student);
        $this->client->request('GET', '/wall/PUB234');
        self::assertResponseRedirects('/walls/'.$wall->getId());
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.cm-wall-list__addbtn');

        $this->client->loginUser($this->createUser(['ROLE_USER', 'ROLE_TUTOR'], 'publicwall.tutor'));
        $page = $this->visit();
        self::assertCount(0, $page->filter('[data-wall-target="nameDialog"], .cm-wall-list__addbtn'));
        self::assertSame('false', $page->filter('[data-controller="wall"]')->attr('data-wall-needs-name-value'));
        $this->post('/wall/PUB234/cards/'.$card->getId().'/comments', ['text' => 'Bonjour']);
        self::assertSame('publicwall.tutor', $this->one(WallComment::class, ['text' => 'Bonjour'])->getAuthor()?->getUsername());
        $this->post('/wall/PUB234/lists/'.$this->firstList($wall)->getId().'/cards', ['title' => 'Non'], 403);
    }

    public function testTheDatesHoldAtThePublicAddressToo(): void
    {
        $wall = $this->publicWall(self::VISITORS_WRITE);
        $this->card($wall, 'Carte du professeur');
        $this->visit();
        $this->post('/wall/PUB234/name', ['name' => 'Léa']);

        $this->fresh($wall)->setWindow(null, new \DateTimeImmutable('-1 hour'), WallAfterClose::ReadOnly);
        $this->em()->flush();
        self::assertStringContainsString('Carte du professeur', $this->visit()->html());
        $this->post('/wall/PUB234/lists/'.$this->firstList($wall)->getId().'/cards', ['title' => 'Trop tard'], 403);

        $this->fresh($wall)->setWindow(null, new \DateTimeImmutable('-1 hour'), WallAfterClose::Closed);
        $this->em()->flush();
        $page = $this->visit();
        self::assertStringContainsString('Mur public', $page->text());
        self::assertStringNotContainsString('Carte du professeur', $page->html());
        $this->client->request('GET', '/wall/PUB234/state');
        self::assertResponseStatusCodeSame(404);
        $this->post('/wall/PUB234/name', ['name' => 'Léa'], 404);
    }

    public function testTheCodeIsAskedForAndAnUnknownOneSaid(): void
    {
        $this->publicWall();
        $this->client->request('GET', '/wall');
        self::assertResponseIsSuccessful();
        foreach (['pub 234', 'https://example.org/wall/PUB234'] as $typed) {
            $this->client->request('GET', '/wall?code='.urlencode($typed));
            self::assertResponseRedirects('/wall/PUB234');
        }
        $this->client->request('GET', '/wall?code=ZZZZZZ');
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('[role="alert"]', 'Aucun mur');

        // The feature off for its creator, the address does not exist.
        $this->em()->createQuery('UPDATE App\Entity\FeatureRoleSetting s SET s.enabled = false WHERE s.feature = :feature')->setParameter('feature', Feature::Walls)->execute();
        $this->client->request('GET', '/wall/PUB234');
        self::assertResponseStatusCodeSame(404);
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

    private function wall(User $owner, string $title = 'Mur public'): Wall
    {
        $wall = new Wall($this->em()->getReference(User::class, $owner->getId()), $title, WallFormat::Columns);
        $this->em()->persist($wall);
        foreach (['À faire', 'Terminé'] as $position => $name) {
            $this->em()->persist(new WallList($wall, $name, $position));
        }
        $this->em()->flush();

        return $wall;
    }

    /** @param array<string, list<string>> $rights */
    private function publicWall(array $rights = []): Wall
    {
        $wall = $this->wall($this->teacher);
        $wall->makePublic('PUB234');
        $wall->setRights(WallRights::fromArray($rights));
        $this->em()->flush();

        return $wall;
    }

    private function firstList(Wall $wall): WallList
    {
        $list = $this->fresh($wall)->getLists()->first();
        \assert($list instanceof WallList);

        return $list;
    }

    private function card(Wall $wall, string $title): WallCard
    {
        $card = new WallCard($this->firstList($wall), $title, $this->em()->getReference(User::class, $this->teacher->getId()));
        $this->em()->persist($card);
        $this->em()->flush();

        return $card;
    }

    /** @return list<WallEvent> */
    private function lines(Wall $wall, WallEventType $type): array
    {
        return $this->em()->getRepository(WallEvent::class)->findBy(['wall' => $wall->getId(), 'type' => $type]);
    }

    /** @param array<string, mixed> $audience */
    private function share(User $owner, Wall $wall, array $audience): void
    {
        $this->client->loginUser($owner);
        $this->client->request('GET', '/walls/'.$wall->getId());
        $this->client->request('POST', '/walls/'.$wall->getId().'/sharing', ['_token' => $this->csrfToken('wall'), ...$audience]);
        self::assertResponseRedirects('/walls/'.$wall->getId());
    }

    /** A browser nobody signed in on, and that was never here. */
    private function signOut(): void
    {
        $this->client->getCookieJar()->clear();
    }

    private function visit(): Crawler
    {
        $page = $this->client->request('GET', '/wall/PUB234');
        self::assertResponseIsSuccessful();

        return $page;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{error: string, board: string, card?: ?string}
     */
    private function post(string $url, array $body = [], int $expected = 200): array
    {
        $this->client->request('POST', $url, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $this->csrfToken('wall'),
        ], content: (string) json_encode($body));
        self::assertResponseStatusCodeSame($expected, \sprintf('POST %s', $url));

        return $this->answer();
    }

    /** @return array{error: string, board: string, card?: ?string, settings?: mixed} */
    private function answer(): array
    {
        /** @var array{error: string, board: string, card?: ?string, settings?: mixed} $answer */
        $answer = (array) json_decode((string) $this->client->getResponse()->getContent(), true);

        return $answer;
    }
}
