<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

/**
 * Formatool downloads from OnlyOffice **by its local address only**
 * (design/validated/collaborative-office-documents.md §4.4, §12.3): a callback hands an address on
 * OnlyOffice's web name, whose host is swapped for ONLYOFFICE_INTERNAL_URL's before anything is
 * fetched. Any other host is refused - the callback's `url` is never a way to make Formatool request
 * an arbitrary address.
 */
final class OnlyOfficeUrls
{
    public function __construct(
        private readonly OnlyOfficeSettings $settings,
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the address is not OnlyOffice's
     */
    public function internalize(string $url): string
    {
        $parts = parse_url($url);
        $public = parse_url($this->settings->publicUrl());
        $internal = parse_url($this->settings->internalUrl());

        if (!\is_array($parts) || !\is_array($public) || !\is_array($internal) || !isset($parts['host'], $internal['host'])) {
            throw new \InvalidArgumentException('Unreadable OnlyOffice address.');
        }

        $path = $parts['path'] ?? '/';
        $matched = null;
        foreach ([$public, $internal] as $base) {
            if (self::sameOrigin($parts, $base)) {
                $matched = $base;
                break;
            }
        }

        if (null === $matched) {
            throw new \InvalidArgumentException(\sprintf('Address host "%s" is not the OnlyOffice server.', $parts['host']));
        }

        // A base with a path (https://host/office) owns the paths under it: strip it, put the
        // internal base's in its place.
        $basePath = rtrim($matched['path'] ?? '', '/');
        if ('' !== $basePath) {
            if (!str_starts_with($path, $basePath.'/')) {
                throw new \InvalidArgumentException('Address outside the OnlyOffice server.');
            }
            $path = substr($path, \strlen($basePath));
        }

        return $this->settings->internalUrl().$path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * The host decides, not the scheme nor the port, which differ behind the reverse proxy (https
     * outside, http inside). Nothing of the address but its path is requested anyway: the origin is
     * always the internal one.
     *
     * @param array<string, int|string> $a
     * @param array<string, int|string> $b
     */
    private static function sameOrigin(array $a, array $b): bool
    {
        return isset($a['host'], $b['host']) && 0 === strcasecmp((string) $a['host'], (string) $b['host']);
    }
}
