<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Repository\FeedbackRepository;

/**
 * The code of a feedback's address, /feedback/{code}: drawn when it is created and never changed -
 * a poster printed for it stays right, closing and extending included.
 */
class FeedbackPublicCodes
{
    // The public word cloud's alphabet: no I, L, O, 0 or 1, the code is also read aloud and typed.
    private const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly FeedbackRepository $feedbacks)
    {
    }

    public function draw(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; ++$i) {
                $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
            }
        } while (null !== $this->feedbacks->findOneByPublicCode($code));

        return $code;
    }

    /**
     * The code in what was typed: the code itself, whatever its case and its spaces, or the whole
     * address pasted from somewhere. Null when nothing in it can be one.
     */
    public static function codeOf(string $typed): ?string
    {
        if (1 === preg_match('#/feedback/([A-Za-z0-9]{4,8})(?:[/?\#]|$)#', $typed, $match)) {
            return strtoupper($match[1]);
        }
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $typed));

        return 1 === preg_match('/^[A-Z0-9]{4,8}$/', $code) ? $code : null;
    }
}
