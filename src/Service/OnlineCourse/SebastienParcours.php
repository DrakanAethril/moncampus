<?php

declare(strict_types=1);

namespace App\Service\OnlineCourse;

use App\Entity\OnlineCourse;

/**
 * One parcours of App\Service\OnlineCourse\SebastienCoursePage: a run of courses whose titles start
 * the same. Nothing to do with App\Entity\LearningPath, which is followed with an account.
 *
 * @phpstan-type ParcoursCourse array{course: OnlineCourse, number: int, title: string}
 */
final readonly class SebastienParcours
{
    /**
     * @param list<string>         $formations
     * @param list<ParcoursCourse> $courses
     */
    public function __construct(
        public string $slug,
        public string $name,
        public string $description,
        public string $icon,
        public array $formations,
        public array $courses,
    ) {
    }

    /** What the search field looks into: everything the parcours and its courses say. */
    public function searchText(): string
    {
        $words = [$this->name, $this->description, ...$this->formations];
        foreach ($this->courses as ['course' => $course, 'title' => $title]) {
            array_push($words, $title, $course->getSummary());
            foreach ($course->getTags() as $tag) {
                $words[] = $tag->getLabel();
            }
        }

        return implode(' ', array_unique($words));
    }
}
