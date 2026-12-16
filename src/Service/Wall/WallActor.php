<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\User;

/**
 * Whoever makes a gesture on a wall: an account, or a visitor without one who came by the public
 * link (design/validated/collaborative-walls-v2.md §5).
 *
 * A visitor is known by the SHA-256 of a random token kept in a cookie of the wall's public
 * address, and by the pseudonym they gave at their first writing gesture (null until then). The
 * token itself is never kept: only its hash is written on what they author, which is how « the
 * card is mine » is answered for somebody without an account - for as long as the cookie lives.
 */
final readonly class WallActor
{
    private function __construct(
        public ?User $user,
        public ?string $guestTokenHash,
        public ?string $guestName,
    ) {
    }

    public static function account(User $user): self
    {
        return new self($user, null, null);
    }

    public static function guest(string $tokenHash, ?string $name = null): self
    {
        return new self(null, $tokenHash, $name);
    }

    /** The author of something whose account is gone: what is restored keeps saying nobody. */
    public static function nobody(): self
    {
        return new self(null, null, null);
    }

    public function isGuest(): bool
    {
        return null === $this->user;
    }

    /** A guest who has not yet chosen a pseudonym may read, and must name themselves to write. */
    public function hasName(): bool
    {
        return !$this->isGuest() || null !== $this->guestName;
    }

    /** One string per person, for answers kept within a request. */
    public function key(): string
    {
        return null !== $this->user
            ? 'u'.($this->user->getId() ?? 'new'.spl_object_id($this->user))
            : 'g'.$this->guestTokenHash;
    }
}
