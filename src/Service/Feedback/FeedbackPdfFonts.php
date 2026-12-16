<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The platform's two faces for the poster and the synthesis, carried by the document itself. Gotenberg
 * gives the page it prints no origin, and Chromium refuses a font asked from another one: linked,
 * fonts.css loads and its files do not, and everything prints in Times. App\Service\WikiPdfStylesheet
 * does the same for the formulas.
 */
final readonly class FeedbackPdfFonts
{
    /** The Latin subsets say every accented letter French has; the others would only weigh. */
    private const array FACES = [
        ['Source Sans 3', '200 900', 'source-sans-3-latin.woff2'],
        ['Spectral', '600', 'spectral-600-latin.woff2'],
    ];

    public function __construct(#[Autowire('%kernel.project_dir%/assets/fonts')] private string $directory)
    {
    }

    /** The @font-face rules; a file that is missing costs its face, never the export. */
    public function css(): string
    {
        $css = '';
        foreach (self::FACES as [$family, $weight, $file]) {
            $bytes = @file_get_contents($this->directory.'/'.$file);
            if (false !== $bytes) {
                $css .= \sprintf("@font-face { font-family: '%s'; font-weight: %s; src: url(data:font/woff2;base64,%s) format('woff2'); }\n", $family, $weight, base64_encode($bytes));
            }
        }

        return $css;
    }
}
