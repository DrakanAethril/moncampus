<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A wall shared with one group of a saved lot (« Création de groupes »). The lot is the list: its
 * group read on the day by App\Service\Wall\WallReach. A lot deleted takes this row with it, and
 * the wall is then open to nobody through it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'wall_group')]
#[ORM\UniqueConstraint(name: 'wall_group_unique', columns: ['wall_id', 'group_batch_id', 'group_index'])]
class WallGroup
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Wall::class, inversedBy: 'groups')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Wall $wall;

    #[ORM\ManyToOne(targetEntity: GroupBatch::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private GroupBatch $groupBatch;

    // The group's index in GroupBatch::$groups, 0-based; « Groupe 1 » on screen.
    #[ORM\Column(type: Types::SMALLINT)]
    private int $groupIndex;

    public function __construct(Wall $wall, GroupBatch $groupBatch, int $groupIndex)
    {
        $this->wall = $wall;
        $this->groupBatch = $groupBatch;
        $this->groupIndex = $groupIndex;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWall(): Wall
    {
        return $this->wall;
    }

    public function getGroupBatch(): GroupBatch
    {
        return $this->groupBatch;
    }

    public function getGroupIndex(): int
    {
        return $this->groupIndex;
    }

    /** « Groupe 1 » - the number people read, and the one the sharing form posts. */
    public function getRank(): int
    {
        return $this->groupIndex + 1;
    }

    public function isOf(GroupBatch $batch, int $groupIndex): bool
    {
        return $this->groupBatch === $batch && $this->groupIndex === $groupIndex;
    }
}
