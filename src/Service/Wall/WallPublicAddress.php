<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\Wall;
use App\Repository\WallRepository;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Where a public wall is read without an account, /wall/{code} (design/validated/
 * collaborative-walls-v2.md §5): the code, given the first time the wall is opened to all and kept
 * for good - a QR code printed for it stays right -, the whole address, the short one read aloud
 * under the QR code, and the QR code itself.
 */
class WallPublicAddress
{
    // The live contest's alphabet: no I, L, O, 0 or 1, the code is also read aloud and typed.
    private const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly WallRepository $walls,
    ) {
    }

    /** A code no wall carries, nor ever carried. */
    public function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; ++$i) {
                $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
            }
        } while (null !== $this->walls->findOneByPublicCode($code));

        return $code;
    }

    /**
     * The code in what was typed: the code itself, whatever its case and its spaces, or the whole
     * address pasted from somewhere. Null when nothing in it can be one.
     */
    public static function codeOf(string $typed): ?string
    {
        if (1 === preg_match('#/wall/([A-Za-z0-9]{4,8})(?:[/?\#]|$)#', $typed, $match)) {
            return strtoupper($match[1]);
        }
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $typed));

        return 1 === preg_match('/^[A-Z0-9]{4,8}$/', $code) ? $code : null;
    }

    /** The absolute address, or null when the wall is not public. */
    public function url(Wall $wall): ?string
    {
        return $wall->isPublic() && null !== $wall->getPublicCode()
            ? $this->urls->generate('app_public_wall_show', ['code' => $wall->getPublicCode()], UrlGeneratorInterface::ABSOLUTE_URL)
            : null;
    }

    /** « host/wall », what is typed before the code when the QR code cannot be scanned. */
    public function joinLabel(): string
    {
        return (string) preg_replace('#^https?://#', '', $this->urls->generate('app_public_wall_join', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    /** The QR code as inline SVG, without the XML prolog: it is not a document of its own. */
    public function qrSvg(Wall $wall, int $size = 520): ?string
    {
        $url = $this->url($wall);
        if (null === $url) {
            return null;
        }

        $svg = (new Builder(writer: new SvgWriter(), data: $url, size: $size, margin: 0))->build()->getString();

        return (string) preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }
}
