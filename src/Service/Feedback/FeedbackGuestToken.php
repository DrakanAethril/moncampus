<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\Feedback;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * « This browser has answered »: a random token in an httpOnly cookie scoped to the feedback's
 * address, of which FeedbackGuestPass keeps the SHA-256. Minted with the answer, never before. A
 * private window gets round it, which the creation screen says; the rate limiter stops a script.
 */
final class FeedbackGuestToken
{
    public static function mint(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function cookieName(Feedback $feedback): string
    {
        return 'feedback_'.$feedback->getId();
    }

    public static function cookie(Feedback $feedback, string $token, bool $secure): Cookie
    {
        return Cookie::create(self::cookieName($feedback))
            ->withValue($token)
            // Past the closing time: an extended feedback must still know this browser.
            ->withExpires(max($feedback->getClosesAt(), new \DateTimeImmutable())->modify('+30 days'))
            ->withPath('/feedback/'.$feedback->getPublicCode())
            ->withSecure($secure)
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_LAX);
    }

    /** The token this request carries for the feedback, if a well-formed one. */
    public static function fromRequest(Request $request, Feedback $feedback): ?string
    {
        $token = $request->cookies->get(self::cookieName($feedback));

        return \is_string($token) && 1 === preg_match('/^[0-9a-f]{64}$/', $token) ? $token : null;
    }
}
