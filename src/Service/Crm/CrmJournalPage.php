<?php

declare(strict_types=1);

namespace App\Service\Crm;

use App\Entity\CrmJournalEntry;
use App\Enum\CrmJournalKind;

/**
 * One page of a dossier's journal as the dossier screen lists it: the lines of one kind - « Dossier »
 * standing for every line the CRM wrote itself, pieces entered included -, narrowed by a search over
 * the text and the author, newest first, ten at a time. There is no « every kind »: the screen opens
 * on the notes.
 */
final readonly class CrmJournalPage
{
    public const int PER_PAGE = 10;

    /**
     * @param list<CrmJournalEntry> $lines
     */
    private function __construct(
        public array $lines,
        public int $total,
        public int $page,
        public int $pages,
    ) {
    }

    /**
     * @param iterable<CrmJournalEntry> $journal the dossier's journal, in the order it holds it (oldest first)
     */
    public static function of(iterable $journal, CrmJournalKind $kind, string $query, int $page): self
    {
        $words = CrmSearch::words($query);
        $kept = [];
        foreach ($journal as $line) {
            if ($line->getKind()->isShownUnder($kind) && self::matches($line, $words)) {
                $kept[] = $line;
            }
        }
        $kept = array_reverse($kept);

        $total = \count($kept);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);

        return new self(\array_slice($kept, ($page - 1) * self::PER_PAGE, self::PER_PAGE), $total, $page, $pages);
    }

    /** @param list<string> $words */
    private static function matches(CrmJournalEntry $line, array $words): bool
    {
        $haystack = CrmSearch::normalize($line->getText().' '.$line->getAuthorName());
        foreach ($words as $word) {
            if (!str_contains($haystack, $word)) {
                return false;
            }
        }

        return true;
    }
}
