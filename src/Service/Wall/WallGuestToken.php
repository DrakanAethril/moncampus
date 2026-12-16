<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\Wall;
use App\Service\QuizLive\LiveNickname;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * How a visitor without an account is recognised on a public wall: a random token and the pseudonym
 * they chose, in an httpOnly cookie scoped to the wall's address (/wall/{code}). Only the token's
 * SHA-256 is ever stored (WallAuthorshipTrait): it is what makes their cards theirs to change.
 * Losing the cookie is being somebody else from then on.
 *
 * The pseudonym travels with the token, so it is the visitor's to rewrite: it is read again through
 * the live contests' rule (LiveNickname) at every request, and one that fails it is no name at all.
 */
final class WallGuestToken
{
    /** A wall lives for a term; the token with it. */
    private const string LIFETIME = '+180 days';

    public static function mint(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function cookieName(Wall $wall): string
    {
        return 'wall_guest_'.$wall->getId();
    }

    public static function cookie(Wall $wall, string $token, string $name, bool $secure): Cookie
    {
        return Cookie::create(self::cookieName($wall))
            ->withValue($token.'.'.bin2hex(LiveNickname::clean($name)))
            ->withExpires(new \DateTimeImmutable(self::LIFETIME))
            ->withPath('/wall/'.$wall->getPublicCode())
            ->withSecure($secure)
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_LAX);
    }

    /** The token this request carries for the wall, if a well-formed one. */
    public static function fromRequest(Request $request, Wall $wall): ?string
    {
        return self::read($request, $wall)[0] ?? null;
    }

    /** The visitor this browser is on the wall: known by their cookie, or nobody yet - who may only read. */
    public static function actor(Request $request, Wall $wall): WallActor
    {
        $read = self::read($request, $wall);
        if (null === $read) {
            return WallActor::guest(self::hash(self::mint()));
        }

        $name = LiveNickname::clean((string) hex2bin($read[1]));

        return WallActor::guest(self::hash($read[0]), null === LiveNickname::refusal($name, []) ? $name : null);
    }

    /** @return array{string, string}|null the token, and the pseudonym in hexadecimal */
    private static function read(Request $request, Wall $wall): ?array
    {
        $value = $request->cookies->get(self::cookieName($wall));

        return \is_string($value) && 1 === preg_match('/\A([0-9a-f]{64})\.((?:[0-9a-f]{2}){1,64})\z/', $value, $match) ? [$match[1], $match[2]] : null;
    }
}
