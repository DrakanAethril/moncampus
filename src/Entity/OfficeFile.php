<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OfficeFileType;
use App\Repository\OfficeFileRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A file edited in OnlyOffice (design/validated/collaborative-office-documents.md §4, §5): the layer
 * the editor knows, common to a teacher's document and to the copies of its shares. It does not
 * know which of the two it is - App\Security\Voter\CollaborativeDocumentVoter does.
 *
 * **The editing key is the rule not to break** (§4.3). OnlyOffice joins in one session whoever opens
 * with the same key, and takes a key it has already saved and closed for a frozen state. So the key
 * is `{token}-{series}`, and the series moves on every *closing* save, a freeze, a reopening and a
 * restoration - always in the same transaction as the revision that closes it
 * (App\Service\OnlyOffice\OfficeFileSaver). A forced save keeps it: the session goes on.
 *
 * The token is random rather than the id: a database restored or recreated hands out the same ids
 * again, and a key OnlyOffice still caches would then reopen somebody else's file.
 *
 * The bytes of the current version sit under `$storageKey`, in the uploads bucket, **never at a CDN
 * address** (App\Service\OnlyOffice\OfficeFileStorage).
 */
#[ORM\Entity(repositoryClass: OfficeFileRepository::class)]
#[ORM\Table(name: 'office_file')]
#[ORM\UniqueConstraint(name: 'uniq_office_file_token', columns: ['token'])]
#[ORM\Index(name: 'idx_office_file_freeze', columns: ['freeze_requested_at'])]
class OfficeFile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32)]
    private string $token;

    #[ORM\Column(name: 'key_series')]
    private int $keySeries = 1;

    #[ORM\Column(name: 'storage_key', length: 255)]
    private string $storageKey;

    #[ORM\Column]
    private int $size = 0;

    /**
     * Who OnlyOffice says is in the file right now, as it said it last (status 1 of the callback).
     *
     * @var list<int>
     */
    #[ORM\Column(name: 'connected_user_ids', type: Types::JSON)]
    private array $connectedUserIds = [];

    // When the current session started: the first connection after nobody. Null while nobody is in.
    #[ORM\Column(name: 'session_started_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sessionStartedAt = null;

    #[ORM\Column(name: 'last_activity_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastActivityAt = null;

    // The last bytes received, closing or forced.
    #[ORM\Column(name: 'last_saved_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastSavedAt = null;

    // The last forced save asked of OnlyOffice by the scheduled pass (§4.5) - asked, not received.
    #[ORM\Column(name: 'checkpoint_requested_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $checkpointRequestedAt = null;

    // Set when the share stops being editable (§11.1); the freeze is done once $frozenAt is.
    #[ORM\Column(name: 'freeze_requested_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $freezeRequestedAt = null;

    // When the freeze asked OnlyOffice to save and let everybody go (§11.2): its closing save is
    // awaited five minutes from then, no longer (§11.4).
    #[ORM\Column(name: 'freeze_commands_sent_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $freezeCommandsSentAt = null;

    #[ORM\Column(name: 'frozen_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $frozenAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Column(length: 10, enumType: OfficeFileType::class)]
        private OfficeFileType $type,
        string $storageKey,
        int $size,
        ?string $token = null,
    ) {
        $this->token = $token ?? bin2hex(random_bytes(16));
        $this->storageKey = $storageKey;
        $this->size = $size;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getType(): OfficeFileType
    {
        return $this->type;
    }

    /** The key every editor opens this file with now (§4.3). */
    public function getEditingKey(): string
    {
        return self::editingKeyOf($this->token, $this->keySeries);
    }

    public static function editingKeyOf(string $token, int $series): string
    {
        return $token.'-'.$series;
    }

    public function getKeySeries(): int
    {
        return $this->keySeries;
    }

    /**
     * The next key. Called in the transaction of whatever closes the current one - a closing save, a
     * freeze, a reopening, a restoration - never on its own.
     */
    public function renewEditingKey(): void
    {
        ++$this->keySeries;
        $this->connectedUserIds = [];
        $this->sessionStartedAt = null;
        $this->checkpointRequestedAt = null;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function replaceContent(string $storageKey, int $size, \DateTimeImmutable $at): void
    {
        $this->storageKey = $storageKey;
        $this->size = $size;
        $this->lastSavedAt = $at;
    }

    /** @return list<int> */
    public function getConnectedUserIds(): array
    {
        return $this->connectedUserIds;
    }

    public function hasSession(): bool
    {
        return [] !== $this->connectedUserIds;
    }

    /** @param list<int> $userIds */
    public function setPresence(array $userIds, \DateTimeImmutable $at): void
    {
        $userIds = array_values(array_unique(array_filter($userIds, static fn (int $id): bool => $id > 0)));
        sort($userIds);

        if ([] === $userIds) {
            $this->sessionStartedAt = null;
            $this->checkpointRequestedAt = null;
        } elseif (null === $this->sessionStartedAt) {
            $this->sessionStartedAt = $at;
        }

        $this->connectedUserIds = $userIds;
        $this->lastActivityAt = $at;
    }

    public function getSessionStartedAt(): ?\DateTimeImmutable
    {
        return $this->sessionStartedAt;
    }

    public function getLastActivityAt(): ?\DateTimeImmutable
    {
        return $this->lastActivityAt;
    }

    public function touch(\DateTimeImmutable $at): void
    {
        $this->lastActivityAt = $at;
    }

    public function getLastSavedAt(): ?\DateTimeImmutable
    {
        return $this->lastSavedAt;
    }

    public function getCheckpointRequestedAt(): ?\DateTimeImmutable
    {
        return $this->checkpointRequestedAt;
    }

    public function markCheckpointRequested(\DateTimeImmutable $at): void
    {
        $this->checkpointRequestedAt = $at;
    }

    public function getFreezeRequestedAt(): ?\DateTimeImmutable
    {
        return $this->freezeRequestedAt;
    }

    public function getFrozenAt(): ?\DateTimeImmutable
    {
        return $this->frozenAt;
    }

    public function isFrozen(): bool
    {
        return null !== $this->frozenAt;
    }

    /** A freeze asked and not done yet: new openings are in reading already (§11.1). */
    public function isFreezing(): bool
    {
        return null !== $this->freezeRequestedAt && null === $this->frozenAt;
    }

    public function requestFreeze(\DateTimeImmutable $at): void
    {
        if (null === $this->freezeRequestedAt) {
            $this->freezeRequestedAt = $at;
        }
    }

    public function markFrozen(\DateTimeImmutable $at): void
    {
        $this->frozenAt = $at;
    }

    public function getFreezeCommandsSentAt(): ?\DateTimeImmutable
    {
        return $this->freezeCommandsSentAt;
    }

    public function markFreezeCommandsSent(\DateTimeImmutable $at): void
    {
        $this->freezeCommandsSentAt = $at;
    }

    /** « Rouvrir » (§11): editable again, under a new key. */
    public function unfreeze(): void
    {
        $this->freezeRequestedAt = null;
        $this->freezeCommandsSentAt = null;
        $this->frozenAt = null;
        $this->renewEditingKey();
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
