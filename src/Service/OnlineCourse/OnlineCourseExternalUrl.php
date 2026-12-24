<?php

declare(strict_types=1);

namespace App\Service\OnlineCourse;

/**
 * The address of a teacher's own site, as they typed it on « Ma page ». A missing scheme is https,
 * and anything that is then not a plain web address - `javascript:`, a file path - is refused.
 */
final class OnlineCourseExternalUrl
{
    public const int MAX_LENGTH = 500;

    /**
     * The address to redirect to, or null when it is none.
     *
     * @param string $ownHost the platform's host: a public course page of its own is refused too,
     *                        since a page sent to itself would redirect for ever
     */
    public static function read(string $typed, string $ownHost): ?string
    {
        $typed = trim($typed);
        if ('' === $typed) {
            return null;
        }

        $url = 1 === preg_match('#\A[a-z][a-z0-9+.-]*:(?!\d)#i', $typed) ? $typed : 'https://'.$typed;
        $parts = parse_url($url);
        if (mb_strlen($url) > self::MAX_LENGTH || false === $parts || false === filter_var($url, \FILTER_VALIDATE_URL)) {
            return null;
        }

        $host = mb_strtolower($parts['host'] ?? '');
        // A dot, because « monsite » alone passes for a host name and leads nowhere.
        if (!\in_array(mb_strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || !str_contains($host, '.')) {
            return null;
        }

        return $host === mb_strtolower($ownHost) && str_starts_with(mb_strtolower($parts['path'] ?? ''), '/courses/') ? null : $url;
    }
}
