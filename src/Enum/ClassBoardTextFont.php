<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The typefaces a « Texte » widget of the virtual board may be written in.
 *
 * A closed list because a board is projected from any classroom computer: every face but the
 * monospace one - the system's own - is a file of assets/fonts/, so the text looks the same
 * everywhere. The value is what the page writes into `data-font`, and app.css names the family
 * there. « Source Sans » is the default and the only one that keeps the platform's title face for
 * the headings.
 */
enum ClassBoardTextFont: string
{
    case SourceSans = 'source-sans';
    case Spectral = 'spectral';
    case Nunito = 'nunito';
    case Quicksand = 'quicksand';
    case Fredoka = 'fredoka';
    case ComicNeue = 'comic-neue';
    case Pacifico = 'pacifico';
    case Bangers = 'bangers';
    case Anton = 'anton';
    case Monospace = 'monospace';

    /**
     * The name of the typeface, which no language translates - the monospace one has none of its own.
     */
    public function label(): string
    {
        return match ($this) {
            self::SourceSans => 'Source Sans',
            self::Spectral => 'Spectral',
            self::Nunito => 'Nunito',
            self::Quicksand => 'Quicksand',
            self::Fredoka => 'Fredoka',
            self::ComicNeue => 'Comic Neue',
            self::Pacifico => 'Pacifico',
            self::Bangers => 'Bangers',
            self::Anton => 'Anton',
            self::Monospace => 'Monospace',
        };
    }
}
