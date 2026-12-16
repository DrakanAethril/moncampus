<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\WallEventType;
use App\Repository\WallEventRepository;
use App\Service\Wall\WallActor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One line of a wall's history (design/validated/collaborative-walls-v2.md §7), written by
 * App\Service\Wall\WallJournal and by nothing else. It lives exactly as long as the wall: deleting
 * the wall takes its history with it, and no retention task reads this table.
 *
 * A line is never rewritten, with one exception: the same field changed again by the same person
 * within two minutes joins the line already there - a text saved as it is typed is one change.
 *
 * The list and the card are bare ids: they may be gone, which is the very moment their line is
 * read. $subject is what they were called then, $authorLabel who wrote it, both frozen. A card or a
 * list just created has no id yet when its line is written, so the line carries none.
 *
 * $fileKeys names every object of the bucket this line alone may still be holding - a picture
 * replaced, the file of a deleted card. They are kept while the wall is, so that a card comes back
 * with its picture, and purged with it (App\Service\Wall\WallFiles::forgetWall()).
 */
#[ORM\Entity(repositoryClass: WallEventRepository::class)]
#[ORM\Table(name: 'wall_event')]
#[ORM\Index(name: 'wall_event_wall_idx', columns: ['wall_id', 'created_at'])]
class WallEvent
{
    use WallAuthorshipTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Wall::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Wall $wall;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $author = null;

    #[ORM\Column(length: 255)]
    private string $authorLabel;

    #[ORM\Column(length: 30, enumType: WallEventType::class)]
    private WallEventType $type;

    #[ORM\Column(nullable: true)]
    private ?int $listId;

    #[ORM\Column(nullable: true)]
    private ?int $cardId;

    #[ORM\Column(length: 255)]
    private string $subject;

    // What a « …Changed » line wrote: `title`, `text`… - an entry of a checklist names the entry.
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $field;

    /** @var array<array-key, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $data;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $fileKeys;

    // The line this one undid: a card or a list is brought back once.
    #[ORM\OneToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'restores_id', nullable: true, onDelete: 'SET NULL')]
    private ?WallEvent $restores = null;

    /**
     * @param array<array-key, mixed> $data
     * @param list<string>            $fileKeys
     */
    public function __construct(Wall $wall, WallActor $actor, WallEventType $type, string $subject, ?int $listId = null, ?int $cardId = null, ?string $field = null, array $data = [], array $fileKeys = [])
    {
        $this->wall = $wall;
        $this->createdAt = new \DateTimeImmutable();
        $this->setWrittenBy($actor);
        $this->authorLabel = mb_substr($this->getAuthorName() ?? '', 0, 255);
        $this->type = $type;
        $this->subject = mb_substr($subject, 0, 255);
        $this->listId = $listId;
        $this->cardId = $cardId;
        $this->field = $field;
        $this->data = $data;
        $this->fileKeys = $fileKeys;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWall(): Wall
    {
        return $this->wall;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getAuthor(): ?User
    {
        return $this->author;
    }

    public function getAuthorLabel(): string
    {
        return $this->authorLabel;
    }

    public function getType(): WallEventType
    {
        return $this->type;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getListId(): ?int
    {
        return $this->listId;
    }

    public function getCardId(): ?int
    {
        return $this->cardId;
    }

    public function getField(): ?string
    {
        return $this->field;
    }

    /** @return array<array-key, mixed> */
    public function getData(): array
    {
        return $this->data;
    }

    /** @return list<string> */
    public function getFileKeys(): array
    {
        return $this->fileKeys;
    }

    public function getRestores(): ?self
    {
        return $this->restores;
    }

    public function restoring(self $event): static
    {
        $this->restores = $event;

        return $this;
    }

    /**
     * The same field changed again: the first « avant » stays, the « après » and the moment are the
     * last ones. The objects named in between are kept too - they are still in the bucket.
     *
     * @param list<string> $fileKeys
     */
    public function continueWith(mixed $after, string $subject, array $fileKeys): void
    {
        $this->data['after'] = $after;
        $this->subject = mb_substr($subject, 0, 255);
        $this->fileKeys = array_values(array_unique([...$this->fileKeys, ...$fileKeys]));
        $this->createdAt = new \DateTimeImmutable();
    }
}
