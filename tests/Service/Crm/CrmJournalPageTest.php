<?php

declare(strict_types=1);

namespace App\Tests\Service\Crm;

use App\Entity\CrmCandidate;
use App\Entity\CrmDossier;
use App\Entity\CrmJournalEntry;
use App\Entity\Program;
use App\Enum\CrmJournalKind;
use App\Enum\CrmModality;
use App\Enum\CrmPath;
use App\Service\Crm\CrmJournalPage;
use PHPUnit\Framework\TestCase;

final class CrmJournalPageTest extends TestCase
{
    private CrmDossier $dossier;

    protected function setUp(): void
    {
        $this->dossier = new CrmDossier(new CrmCandidate('DUPONT', 'Léa'), $this->createStub(Program::class), CrmPath::Enrolment, CrmModality::Initial, new \DateTimeImmutable('2026-03-01'), null);
    }

    public function testTheFilterOffersTheTeamKindsThenDossierNotesFirst(): void
    {
        self::assertSame(
            [CrmJournalKind::Note, CrmJournalKind::Call, CrmJournalKind::Mail, CrmJournalKind::Meeting, CrmJournalKind::System],
            CrmJournalKind::filterKinds(),
        );
        self::assertNotContains(CrmJournalKind::System, CrmJournalKind::teamKinds());
    }

    public function testATeamKindShowsItsOwnLinesOnly(): void
    {
        $page = CrmJournalPage::of($this->lines(), CrmJournalKind::Call, '', 1);

        self::assertSame(['Appel 1'], $this->texts($page));
    }

    public function testDossierShowsEveryLineTheCrmWrote(): void
    {
        $page = CrmJournalPage::of($this->lines(), CrmJournalKind::System, '', 1);

        self::assertSame(['Pièce saisie', 'Dossier créé'], $this->texts($page));
    }

    public function testNewestFirst(): void
    {
        $page = CrmJournalPage::of($this->lines(), CrmJournalKind::Note, '', 1);

        self::assertSame(['Relance prévue', 'Première note'], $this->texts($page));
    }

    public function testTheSearchReadsTextAndAuthorWithoutCaseOrAccents(): void
    {
        self::assertSame(['Relance prévue'], $this->texts(CrmJournalPage::of($this->lines(), CrmJournalKind::Note, 'PREVUE', 1)));
        self::assertSame(['Première note'], $this->texts(CrmJournalPage::of($this->lines(), CrmJournalKind::Note, 'hélène', 1)));
        self::assertSame([], $this->texts(CrmJournalPage::of($this->lines(), CrmJournalKind::Note, 'appel', 1)));
    }

    public function testPagesOfTenAndAPageBeyondTheLastShowsTheLast(): void
    {
        $lines = [];
        for ($i = 1; $i <= 23; ++$i) {
            $lines[] = $this->line(CrmJournalKind::Note, 'Note '.$i, '2026-03-'.str_pad((string) $i, 2, '0', \STR_PAD_LEFT));
        }

        $first = CrmJournalPage::of($lines, CrmJournalKind::Note, '', 1);
        self::assertSame([23, 3, 1], [$first->total, $first->pages, $first->page]);
        self::assertSame('Note 23', $first->lines[0]->getText());
        self::assertCount(10, $first->lines);

        $last = CrmJournalPage::of($lines, CrmJournalKind::Note, '', 9);
        self::assertSame(3, $last->page);
        self::assertSame(['Note 3', 'Note 2', 'Note 1'], $this->texts($last));

        $empty = CrmJournalPage::of([], CrmJournalKind::Note, '', 0);
        self::assertSame([0, 1, 1], [$empty->total, $empty->pages, $empty->page]);
    }

    /** @return list<CrmJournalEntry> chronological, as the dossier holds them */
    private function lines(): array
    {
        return [
            $this->line(CrmJournalKind::System, 'Dossier créé', '2026-03-01'),
            $this->line(CrmJournalKind::Note, 'Première note', '2026-03-02', 'Hélène Roy'),
            $this->line(CrmJournalKind::Call, 'Appel 1', '2026-03-03'),
            $this->line(CrmJournalKind::Entry, 'Pièce saisie', '2026-03-04'),
            $this->line(CrmJournalKind::Note, 'Relance prévue', '2026-03-05'),
        ];
    }

    private function line(CrmJournalKind $kind, string $text, string $on, string $author = 'Claire Martin'): CrmJournalEntry
    {
        return new CrmJournalEntry($this->dossier, $kind, $text, new \DateTimeImmutable($on), null, $author);
    }

    /** @return list<string> */
    private function texts(CrmJournalPage $page): array
    {
        return array_map(static fn (CrmJournalEntry $line): string => $line->getText(), $page->lines);
    }
}
