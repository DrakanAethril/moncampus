<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\Feedback;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Where a feedback is answered (/feedback/{code}), written the ways the screens need it: the whole
 * address, the short one read aloud beside the code, and the QR code - inline on the screens,
 * a file for somebody's slides.
 */
final readonly class FeedbackPublicAddress
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function url(Feedback $feedback): string
    {
        return $this->urls->generate('app_feedback_public', ['code' => $feedback->getPublicCode()], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** « host/feedback », what is typed before the code when the QR code cannot be scanned. */
    public function joinLabel(): string
    {
        return $this->withoutScheme($this->urls->generate('app_feedback_public_join', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function label(Feedback $feedback): string
    {
        return $this->withoutScheme($this->url($feedback));
    }

    /** The QR code as inline SVG, without the XML prolog: it is not a document of its own. */
    public function qrSvg(Feedback $feedback, int $size = 320): string
    {
        return (string) preg_replace('/^<\?xml[^>]*>\s*/', '', $this->svg($feedback, $size, 0));
    }

    /** A file to put on a slide: with its quiet zone, which an inline one leaves to the page. */
    public function qrFile(Feedback $feedback, string $format): string
    {
        return 'svg' === $format
            ? $this->svg($feedback, 1000, 40)
            : QrCodePng::of((new Builder(writer: new SvgWriter(), data: $this->url($feedback)))->build()->getMatrix(), 1000);
    }

    private function svg(Feedback $feedback, int $size, int $margin): string
    {
        return (new Builder(writer: new SvgWriter(), data: $this->url($feedback), size: $size, margin: $margin))->build()->getString();
    }

    private function withoutScheme(string $url): string
    {
        return (string) preg_replace('#^https?://#', '', $url);
    }
}
