<?php

declare(strict_types=1);

namespace App\Tests\Service\OnlineCourse;

use App\Entity\OnlineCourse;
use App\Entity\OnlineCoursePage;
use App\Entity\User;
use App\Enum\OnlineCoursePageMode;
use App\Service\HelpSlug;
use App\Service\JsonRequestPayload;
use App\Service\OnlineCourse\SebastienCoursePage;
use App\Service\OnlineCourse\SebastienParcours;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** Read against the file the application ships, which this also keeps consistent. */
class SebastienCoursePageTest extends TestCase
{
    private const string PATH = __DIR__.'/../../../config/online_course/sebastien.yaml';

    private SebastienCoursePage $sebastien;

    protected function setUp(): void
    {
        $this->sebastien = new SebastienCoursePage(self::PATH, new HelpSlug());
    }

    public function testATitleGivesItsParcoursItsNumberAndTheRest(): void
    {
        self::assertSame(['Symfony', 11, "L'authentification"], SebastienCoursePage::readTitle("Symfony - 11 - L'authentification"));
        self::assertSame(['Web', 0, 'Un appel d’URL - pas à pas'], SebastienCoursePage::readTitle('Web - Un appel d’URL - pas à pas'));
        self::assertSame(['Sous-réseaux', 0, 'Sous-réseaux'], SebastienCoursePage::readTitle('Sous-réseaux'));
    }

    public function testCoursesAreGatheredByTheirTitlesInTheFilesOrder(): void
    {
        $parcours = $this->sebastien->parcours($this->courses('Zabbix - 1 - Superviser', 'PHP - 10 - Dix', 'PHP - 02 - Deux', 'JS - 01 - Un', 'Test - 1 - Un', 'html - Sans numéro'));

        self::assertSame(['html', 'javascript', 'php', 'parcours-test', 'zabbix'], array_map(static fn (SebastienParcours $one): string => $one->slug, $parcours));
        self::assertSame(['HTML', 'JavaScript', 'PHP', 'Test', 'Zabbix'], array_map(static fn (SebastienParcours $one): string => $one->name, $parcours));
        self::assertSame([[2, 'Deux'], [10, 'Dix']], array_map(static fn (array $row): array => [$row['number'], $row['title']], $parcours[2]->courses));
        self::assertSame(1, $parcours[0]->courses[0]['number'], 'a course with no number takes the one of its place');
        self::assertSame([], $this->sebastien->parcours([]));
    }

    public function testACourseKnowsItsPlaceAndItsNeighbours(): void
    {
        $courses = $this->courses('PHP - 03 - Trois', 'Git - 01 - Un', 'PHP - 01 - Un', 'PHP - 02 - Deux');

        $middle = $this->sebastien->placeOf($courses[3], $courses);
        self::assertSame(['php', true, 2, 'Deux'], [$middle['parcours']->slug, $middle['parcoursHasPage'], $middle['number'], $middle['title']]);
        self::assertSame(['Un', 'Trois'], [$middle['previous']['title'] ?? null, $middle['next']['title'] ?? null]);

        $alone = $this->sebastien->placeOf($courses[1], $courses);
        self::assertSame(['git', null, null], [$alone['parcours']->slug, $alone['previous'], $alone['next']]);

        // A draft its author reads takes the place it would have; alone in its parcours, that one
        // has no page to link to.
        [$draft, $first] = $this->courses('PHP - 04 - Quatre', 'CSS - 01 - Un');
        $place = $this->sebastien->placeOf($draft, $courses);
        self::assertSame([true, 'Trois', null], [$place['parcoursHasPage'], $place['previous']['title'] ?? null, $place['next']]);
        self::assertFalse($this->sebastien->placeOf($first, $courses)['parcoursHasPage']);
    }

    public function testOnlyTheFormationsOfTheParcoursShownAreOffered(): void
    {
        self::assertSame(['SIO1', 'CDA'], $this->sebastien->formations($this->sebastien->parcours($this->courses('JS - 01 - Un'))));
        self::assertSame([], $this->sebastien->formations([]));
    }

    public function testTheDesignIsItsOwnersAloneWhateverThePageSays(): void
    {
        $owner = new User('stharaud');
        $other = new User('somebody');
        self::assertTrue($this->sebastien->isOfferedTo($owner));
        self::assertFalse($this->sebastien->isOfferedTo($other));

        $own = new OnlineCoursePage($owner, 'sebthar', 'Mes cours');
        self::assertFalse($this->sebastien->isShownFor($own), 'nothing changes until it is chosen');
        self::assertTrue($this->sebastien->isShownFor($own->setMode(OnlineCoursePageMode::Sebastien)));
        self::assertFalse($this->sebastien->isShownFor((new OnlineCoursePage($other, 'autre', 'Mes cours'))->setMode(OnlineCoursePageMode::Sebastien)));
    }

    public function testEveryParcoursOfTheFileNamesAnIconAndFormationsThatExist(): void
    {
        $file = Yaml::parseFile(self::PATH);
        self::assertIsArray($file);
        $config = JsonRequestPayload::fromArray($file);
        $parcours = $config->object('parcours');
        self::assertNotSame([], $parcours->toArray());
        foreach (array_keys($parcours->toArray()) as $slug) {
            $one = $parcours->object((string) $slug);
            self::assertMatchesRegularExpression('/^(?!test$)[a-z0-9]+(-[a-z0-9]+)*$/', (string) $slug);
            self::assertFileExists(__DIR__.'/../../../assets/icons/courses/'.$one->string('icon').'.svg');
            self::assertSame([], array_diff($one->strings('formations'), $config->strings('formations')), (string) $slug);
        }
    }

    /** @return list<OnlineCourse> */
    private function courses(string ...$titles): array
    {
        $owner = new User('stharaud');

        return array_map(static fn (string $title): OnlineCourse => new OnlineCourse($owner, $title, 'cours'), array_values($titles));
    }
}
