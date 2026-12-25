<?php

declare(strict_types=1);

namespace App\Service\OnlineCourse;

use App\Entity\OnlineCourse;
use App\Entity\OnlineCoursePage;
use App\Entity\OnlineCourseTag;
use App\Entity\User;
use App\Enum\OnlineCoursePageMode;
use App\Service\HelpSlug;
use App\Service\JsonRequestPayload;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * « Sébastien », the third choice of « Ma page »: one teacher's public page in a design of their own,
 * set up in config/online_course/sebastien.yaml rather than on the screen.
 *
 * It is offered to the one account the file names, and asked again when the page is read - so a page
 * that carries the choice without being theirs is drawn by the platform like any other.
 *
 * The parcours come from the titles of the published courses, « Symfony - 11 - L'authentification »:
 * a new course takes its place by its title, with nothing to declare.
 *
 * @phpstan-import-type ParcoursCourse from SebastienParcours
 */
class SebastienCoursePage
{
    private const string DEFAULT_ICON = 'informatique';

    private ?JsonRequestPayload $config = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/config/online_course/sebastien.yaml')]
        private readonly string $path,
        private readonly HelpSlug $slug,
    ) {
    }

    public function isOfferedTo(User $user): bool
    {
        return mb_strtolower($user->getUserIdentifier()) === mb_strtolower($this->config()->string('owner'));
    }

    public function isShownFor(OnlineCoursePage $page): bool
    {
        return OnlineCoursePageMode::Sebastien === $page->getMode() && $this->isOfferedTo($page->getOwner());
    }

    /** @return array{firstName: string, nickname: string, lastName: string} */
    public function author(): array
    {
        $author = $this->config()->object('author');

        return ['firstName' => $author->string('firstName'), 'nickname' => $author->string('nickname'), 'lastName' => $author->string('lastName')];
    }

    /**
     * The formations of these parcours, in the file's order.
     *
     * @param list<SebastienParcours> $parcours
     *
     * @return list<string>
     */
    public function formations(array $parcours): array
    {
        $used = array_merge(...array_map(static fn (SebastienParcours $one): array => $one->formations, $parcours));

        return array_values(array_intersect($this->config()->strings('formations'), $used));
    }

    /**
     * The parcours that hold a course: those of the file in its order, then the others by name.
     *
     * @param list<OnlineCourse> $courses
     *
     * @return list<SebastienParcours>
     */
    public function parcours(array $courses): array
    {
        $declared = $this->config()->object('parcours');
        $slugsByTitle = [];
        foreach (array_keys($declared->toArray()) as $slug) {
            $one = $declared->object((string) $slug);
            foreach ([$one->string('name'), ...$one->strings('titles')] as $title) {
                $slugsByTitle[OnlineCourseTag::normalize($title)] = (string) $slug;
            }
        }

        $names = [];
        $rows = [];
        foreach ($courses as $course) {
            [$name, $number, $title] = self::readTitle($course->getTitle());
            $slug = $slugsByTitle[OnlineCourseTag::normalize($name)] ?? $this->slugOf($name);
            $names[$slug] ??= $name;
            $rows[$slug][] = ['course' => $course, 'number' => $number, 'title' => $title];
        }

        $parcours = [];
        foreach (array_keys($declared->toArray()) as $slug) {
            if (isset($rows[$slug])) {
                $one = $declared->object((string) $slug);
                $parcours[] = new SebastienParcours((string) $slug, $one->string('name'), $one->string('description'), $one->string('icon', self::DEFAULT_ICON), $one->strings('formations'), self::inOrder($rows[$slug]));
                unset($rows[$slug]);
            }
        }

        uksort($rows, static fn (int|string $a, int|string $b): int => strcmp((string) $a, (string) $b));
        foreach ($rows as $slug => $own) {
            $parcours[] = new SebastienParcours((string) $slug, $names[$slug], '', self::DEFAULT_ICON, [], self::inOrder($own));
        }

        return $parcours;
    }

    /**
     * Where a course stands: its parcours, its number and title there, and the courses on either
     * side. One that is not published - its author reading a draft - takes the place it would have.
     *
     * @param list<OnlineCourse> $published
     *
     * @return array{parcours: SebastienParcours, parcoursHasPage: bool, number: int, title: string, previous: ?ParcoursCourse, next: ?ParcoursCourse}
     */
    public function placeOf(OnlineCourse $course, array $published): array
    {
        $isPublished = \in_array($course, $published, true);
        foreach ($this->parcours($isPublished ? $published : [...$published, $course]) as $parcours) {
            foreach ($parcours->courses as $index => $row) {
                if ($row['course'] === $course) {
                    return [
                        'parcours' => $parcours,
                        // A parcours holding nothing but this draft has no page of its own.
                        'parcoursHasPage' => $isPublished || \count($parcours->courses) > 1,
                        'number' => $row['number'],
                        'title' => $row['title'],
                        'previous' => $parcours->courses[$index - 1] ?? null,
                        'next' => $parcours->courses[$index + 1] ?? null,
                    ];
                }
            }
        }

        throw new \LogicException('A course always belongs to a parcours.');
    }

    /**
     * A course's title cut into its parcours, its number (0 when it has none) and its own title. A
     * title that names no parcours is one of its own.
     *
     * @return array{string, int, string}
     */
    public static function readTitle(string $title): array
    {
        if (1 !== preg_match('/^(.+?)\s+[-–]\s+(?:(\d{1,3})\s+[-–]\s+)?(.+)$/u', trim($title), $matches)) {
            return [trim($title), 0, trim($title)];
        }

        return [$matches[1], (int) $matches[2], $matches[3]];
    }

    /**
     * The address of a parcours the file does not name. Never empty, and never `test`, which is a
     * course's test under the same path (App\Controller\OnlineCourse\SebastienParcoursController).
     */
    private function slugOf(string $name): string
    {
        $slug = $this->slug->from($name);

        return \in_array($slug, ['', 'test'], true) ? trim('parcours-'.$slug, '-') : $slug;
    }

    /**
     * By number, then by title; a course with no number takes the one of its place.
     *
     * @param non-empty-list<ParcoursCourse> $rows
     *
     * @return list<ParcoursCourse>
     */
    private static function inOrder(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => [$a['number'] ?: \PHP_INT_MAX, OnlineCourseTag::normalize($a['title'])] <=> [$b['number'] ?: \PHP_INT_MAX, OnlineCourseTag::normalize($b['title'])]);

        $ordered = [];
        foreach ($rows as $index => $row) {
            $ordered[] = ['course' => $row['course'], 'number' => $row['number'] ?: $index + 1, 'title' => $row['title']];
        }

        return $ordered;
    }

    private function config(): JsonRequestPayload
    {
        if (null === $this->config) {
            $config = Yaml::parseFile($this->path);
            $this->config = JsonRequestPayload::fromArray(\is_array($config) ? $config : []);
        }

        return $this->config;
    }
}
