<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\OnlineCourse;
use App\Entity\OnlineCourseMaterial;
use App\Entity\OnlineCoursePage;
use App\Entity\User;
use App\Enum\OnlineCourseMaterialKind;
use App\Enum\OnlineCoursePageMode;
use App\Enum\OnlineCourseStatus;
use App\Service\OnlineCourse\OnlineCoursePageHandles;
use Doctrine\ORM\EntityManagerInterface;

/**
 * What a teacher's public address answers with, chosen on « Ma page »: their own site, the platform's
 * page, or for one account a design of its own (design/validated/cours-en-ligne.md, §23).
 */
class OnlineCoursePageModeTest extends FunctionalTestCase
{
    private const string SCREEN = '/tools/online-courses/page';

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testAnExternalPageSendsItsVisitorsAwayAndItsCoursesStay(): void
    {
        $teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'mode.teacher');
        $page = $this->page($teacher, 'dehors');
        $page->setMode(OnlineCoursePageMode::External)->setExternalUrl('https://cours.exemple.fr/sio');
        $this->em->flush();

        // Even with nothing published: the address is the teacher's, whatever they keep here.
        $this->assertAnonymous('/courses/dehors', 302);
        self::assertSame('https://cours.exemple.fr/sio', $this->client->getResponse()->headers->get('Location'));

        $this->course($teacher, 'Les jointures', 'les-jointures');
        $this->assertAnonymous('/courses/dehors/les-jointures', 200);
        self::assertSelectorExists('body[data-turbo="false"]');

        static::getContainer()->get(OnlineCoursePageHandles::class)->change($this->reload($page), 'ailleurs');
        $this->em->flush();
        $this->assertAnonymous('/courses/dehors', 301);
        $this->assertAnonymous('/courses/ailleurs', 302);
    }

    public function testATeacherChoosesBetweenTheirSiteAndThePlatform(): void
    {
        $teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'mode.teacher');
        $page = $this->page($teacher, 'dehors');
        $this->client->loginUser($teacher);

        $crawler = $this->client->request('GET', self::SCREEN);
        self::assertSame(['external', 'platform'], $crawler->filter('input[name="online_course_page[mode]"]')->extract(['value']));

        $this->save(['mode' => 'external', 'externalUrl' => 'javascript:alert(1)']);
        self::assertResponseStatusCodeSame(422);
        $this->save(['mode' => 'external', 'externalUrl' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(OnlineCoursePageMode::Platform, $this->reload($page)->getMode());

        // The banner is not this choice's: an impossible one is neither checked nor written.
        $this->save(['mode' => 'external', 'externalUrl' => 'cours.exemple.fr', 'title' => '']);
        self::assertResponseRedirects(self::SCREEN);
        $saved = $this->reload($page);
        self::assertSame('https://cours.exemple.fr', $saved->getRedirectUrl());
        self::assertSame('Cours de test', $saved->getTitle());

        $this->save(['mode' => 'platform', 'title' => '']);
        self::assertResponseStatusCodeSame(422);
        $this->save(['mode' => 'platform', 'title' => 'Mes cours']);
        self::assertResponseRedirects(self::SCREEN);
        $saved = $this->reload($page);
        self::assertNull($saved->getRedirectUrl());
        self::assertSame('https://cours.exemple.fr', $saved->getExternalUrl(), 'kept for the day they come back to it');
        self::assertSame('Mes cours', $saved->getTitle());
    }

    public function testTheThirdChoiceIsOneAccountsAlone(): void
    {
        $other = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'mode.teacher');
        $page = $this->page($other, 'autre');
        $this->client->loginUser($other);
        $token = $this->client->request('GET', self::SCREEN)->filter('input[name="online_course_page[_token]"]')->attr('value');
        $this->client->request('POST', self::SCREEN, ['online_course_page' => ['handle' => 'autre', 'mode' => 'sebastien', 'title' => 'Cours', '_token' => $token]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(OnlineCoursePageMode::Platform, $this->reload($page)->getMode());

        // Nor does a row that says so draw it: the platform's page, and no parcours.
        $this->reload($page)->setMode(OnlineCoursePageMode::Sebastien);
        $this->em->flush();
        $this->course($other, 'PHP - 01 - Bases', 'php-bases');
        $this->assertAnonymous('/courses/autre', 200);
        self::assertSelectorNotExists('body[data-theme]');
        $this->assertAnonymous('/courses/autre/parcours/php', 404);

        $owner = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'stharaud');
        $own = $this->page($owner, 'sebthar');
        $this->client->loginUser($owner);
        $crawler = $this->client->request('GET', self::SCREEN);
        self::assertSame(['external', 'platform', 'sebastien'], $crawler->filter('input[name="online_course_page[mode]"]')->extract(['value']));
        $this->save(['mode' => 'sebastien']);
        self::assertResponseRedirects(self::SCREEN);
        self::assertSame(OnlineCoursePageMode::Sebastien, $this->reload($own)->getMode());
    }

    public function testTheOwnDesignGathersThePublishedCoursesByParcours(): void
    {
        $owner = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'stharaud');
        $this->page($owner, 'sebthar')->setMode(OnlineCoursePageMode::Sebastien);
        $this->em->flush();
        $this->assertAnonymous('/courses/sebthar', 404);

        $this->course($owner, 'PHP - 02 - Les boucles', 'php-les-boucles');
        $this->course($owner, 'PHP - 01 - Les variables', 'php-les-variables');
        $this->course($owner, 'Git - 01 - Premiers pas', 'git-premiers-pas');
        $this->course($owner, 'CSS - 01 - Brouillon', 'css-brouillon', OnlineCourseStatus::Draft);

        $this->assertAnonymous('/courses/sebthar', 200);
        self::assertSelectorExists('body[data-theme="nocturne-grains"]');
        self::assertSelectorNotExists('footer');
        self::assertSame(['git', 'php'], $this->client->getCrawler()->filter('[data-testid="parcours-row"]')->extract(['data-parcours']));

        $this->assertAnonymous('/courses/sebthar/parcours/php', 200);
        $crawler = $this->client->getCrawler();
        self::assertSame(['php-les-variables', 'php-les-boucles'], $crawler->filter('[data-testid="course-row"]')->extract(['data-course']));
        self::assertSame('/courses/sebthar/php-les-variables', $crawler->filter('[data-testid="course-title"]')->first()->attr('href'));
        $this->assertAnonymous('/courses/sebthar/php-les-variables', 200);
        // Nothing published in it, so no page of it either.
        $this->assertAnonymous('/courses/sebthar/parcours/css', 404);
    }

    public function testACourseCalledParcoursKeepsItsAddressesOnThePlatformsPage(): void
    {
        $teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'mode.teacher');
        $this->page($teacher, 'dehors');
        $course = $this->course($teacher, 'Parcours', 'parcours');
        $course->addMaterial(new OnlineCourseMaterial($course, OnlineCourseMaterialKind::Pdf, 'pdf'));
        $this->em->flush();

        $this->assertAnonymous('/courses/dehors/parcours', 200);
        $this->assertAnonymous('/courses/dehors/parcours/pdf', 200);
        $this->assertAnonymous('/courses/dehors/parcours/summary', 404);
    }

    /** @param array<string, string> $values */
    private function save(array $values): void
    {
        $form = $this->client->request('GET', self::SCREEN)->filter('form:has(input[name="online_course_page[mode]"])')->form();
        foreach ($values as $field => $value) {
            $form['online_course_page['.$field.']'] = $value;
        }
        $this->client->submit($form);
    }

    private function assertAnonymous(string $path, int $expected): void
    {
        $this->client->getCookieJar()->clear();
        static::getContainer()->get('security.token_storage')->setToken(null);
        $this->client->request('GET', $path);

        self::assertSame($expected, $this->client->getResponse()->getStatusCode(), \sprintf('GET %s with no account', $path));
    }

    private function reload(OnlineCoursePage $page): OnlineCoursePage
    {
        $this->em->clear();
        $fresh = $this->em->find(OnlineCoursePage::class, $page->getId());
        self::assertNotNull($fresh);

        return $fresh;
    }

    private function page(User $owner, string $handle): OnlineCoursePage
    {
        $page = static::getContainer()->get(OnlineCoursePageHandles::class)->create($owner, $handle, 'Cours de test');
        $this->em->flush();

        return $page;
    }

    private function course(User $owner, string $title, string $slug, OnlineCourseStatus $status = OnlineCourseStatus::PublicCourse): OnlineCourse
    {
        $owner = $this->em->find(User::class, $owner->getId());
        self::assertNotNull($owner);
        $course = (new OnlineCourse($owner, $title, $slug))->setSummary('Un résumé.')->setStatus($status);
        $this->em->persist($course);
        $this->em->flush();

        return $course;
    }
}
