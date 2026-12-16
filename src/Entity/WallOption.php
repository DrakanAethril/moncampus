<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A wall shared with one Option of a class (SLAM, SISR…): the class's students enrolled in it, read
 * on the day by App\Service\Wall\WallReach.
 */
#[ORM\Entity]
#[ORM\Table(name: 'wall_option')]
#[ORM\UniqueConstraint(name: 'wall_option_unique', columns: ['wall_id', 'program_id', 'option_id'])]
class WallOption
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Wall::class, inversedBy: 'options')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Wall $wall;

    #[ORM\ManyToOne(targetEntity: Program::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Program $program;

    #[ORM\ManyToOne(targetEntity: Option::class)]
    #[ORM\JoinColumn(name: 'option_id', nullable: false, onDelete: 'CASCADE')]
    private Option $option;

    public function __construct(Wall $wall, Program $program, Option $option)
    {
        $this->wall = $wall;
        $this->program = $program;
        $this->option = $option;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWall(): Wall
    {
        return $this->wall;
    }

    public function getProgram(): Program
    {
        return $this->program;
    }

    public function getOption(): Option
    {
        return $this->option;
    }

    public function isOf(Program $program, Option $option): bool
    {
        return $this->program === $program && $this->option === $option;
    }
}
