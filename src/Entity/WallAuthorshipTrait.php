<?php

declare(strict_types=1);

namespace App\Entity;

use App\Service\Wall\WallActor;
use Doctrine\ORM\Mapping as ORM;

/**
 * Who wrote a list, a card or a comment of a collaborative wall: an account (the entity's own
 * `$author` relation) **or** a visitor without one - their pseudonym and the hash of their cookie
 * token, never both (design/validated/collaborative-walls-v2.md §5). The using entity declares
 * `$author` itself, because each names its own join column.
 */
trait WallAuthorshipTrait
{
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $guestName = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $guestTokenHash = null;

    public function getGuestName(): ?string
    {
        return $this->guestName;
    }

    public function getGuestTokenHash(): ?string
    {
        return $this->guestTokenHash;
    }

    public function isWrittenByGuest(): bool
    {
        return null !== $this->guestTokenHash;
    }

    /** Sets who wrote it from the person making the gesture: their account, or their visitor's token. */
    public function setWrittenBy(WallActor $actor): static
    {
        $this->author = $actor->user;
        $this->guestName = $actor->isGuest() ? $actor->guestName : null;
        $this->guestTokenHash = $actor->guestTokenHash;

        return $this;
    }

    /** A copy keeps who wrote the original - an account or a visitor alike. */
    public function copyWrittenByFrom(self $original): static
    {
        $this->author = $original->author;
        $this->guestName = $original->guestName;
        $this->guestTokenHash = $original->guestTokenHash;

        return $this;
    }

    public function isWrittenBy(WallActor|User $actor): bool
    {
        if ($actor instanceof User) {
            return null !== $this->author && $this->author === $actor;
        }
        if (null !== $actor->user) {
            return null !== $this->author && $this->author === $actor->user;
        }

        return null !== $this->guestTokenHash && null !== $actor->guestTokenHash && hash_equals($this->guestTokenHash, $actor->guestTokenHash);
    }

    /** The name drawn for the author: the account's, the visitor's pseudonym, or null for a removed account. */
    public function getAuthorName(): ?string
    {
        if (null !== $this->author) {
            return $this->author->getDisplayName() ?? $this->author->getUsername();
        }

        return $this->guestName;
    }
}
