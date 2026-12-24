<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What the address of a teacher's public page, `/courses/{handle}`, answers with - chosen on « Ma
 * page ». The courses themselves keep their own addresses whatever the choice.
 */
enum OnlineCoursePageMode: string
{
    /** The teacher's own site, elsewhere: the address redirects to it. */
    case External = 'external';

    /** The page the platform draws, under the teacher's banner. */
    case Platform = 'platform';

    /**
     * One person's own design, described in config/online_course/sebastien.yaml and offered to them
     * alone (App\Service\OnlineCourse\SebastienCoursePage).
     */
    case Sebastien = 'sebastien';

    public function labelKey(): string
    {
        return match ($this) {
            self::External => 'onlineCoursePageModeExternalLabel',
            self::Platform => 'onlineCoursePageModePlatformLabel',
            self::Sebastien => 'onlineCoursePageModeSebastienLabel',
        };
    }

    public function descriptionKey(): string
    {
        return match ($this) {
            self::External => 'onlineCoursePageModeExternalDescription',
            self::Platform => 'onlineCoursePageModePlatformDescription',
            self::Sebastien => 'onlineCoursePageModeSebastienDescription',
        };
    }
}
