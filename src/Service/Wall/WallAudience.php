<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\GroupBatch;
use App\Entity\Option;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallGroup;
use App\Entity\WallOption;
use App\Enum\WallEventType;
use App\Repository\GroupBatchRepository;
use App\Repository\ProgramRepository;
use App\Repository\UserRepository;
use App\Service\ClassBoard\ClassBoardPrograms;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Whom a wall's owner may open it to (« Partager »), and the one place a sharing is written.
 *
 * | The owner is…     | …classes, Options, groups                              | …people                                                 |
 * |-------------------|--------------------------------------------------------|---------------------------------------------------------|
 * | teaching or staff | the classes they teach (the administration: all), their | colleagues - any active teaching or staff account - and |
 * |                   | Options, the groups of the lots they may read on them   | the students of those classes                           |
 * | a student         | none                                                   | classmates and the teachers of their own active classes |
 *
 * The classes are the virtual board's own list (App\Service\ClassBoard\ClassBoardPrograms): one
 * definition of « the classes this person addresses », test zone included. The lots are the ones a
 * teacher saved or was shared, the rule of every other tool that names a group.
 *
 * « Public » opens the wall to whoever has its link, without an account: the personnel's walls alone,
 * a student's never.
 *
 * The rule bounds what is *added*. Somebody already on a wall stays on it until the owner takes
 * them off - a student who changed class in January does not silently lose the wall they were
 * working on, and a class one no longer teaches is still listed so that it can be unticked.
 *
 * @phpstan-type SharingOption array{option: Option, ticked: bool}
 * @phpstan-type SharingGroup array{batch: GroupBatch, rank: int, ticked: bool}
 * @phpstan-type SharingClass array{program: Program, offered: bool, ticked: bool, options: list<SharingOption>, groups: list<SharingGroup>, open: bool}
 */
final class WallAudience
{
    public function __construct(
        private readonly ProgramRepository $programs,
        private readonly UserRepository $users,
        private readonly ClassBoardPrograms $classes,
        private readonly GroupBatchRepository $groupBatches,
        private readonly WallJournal $journal,
        private readonly WallPublicAddress $address,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return list<Program> */
    public function classesFor(User $owner): array
    {
        return WallAccess::isStaff($owner) ? $this->classes->linkable($owner) : [];
    }

    /**
     * The classes the sharing form lists, each with its Options and its groups: what this owner may
     * add, plus whatever is already on the wall - a class one no longer teaches, a lot no longer
     * shared, has to stay listed to be unticked.
     *
     * @return list<SharingClass>
     */
    public function sharingFor(User $owner, ?Wall $wall = null): array
    {
        $offered = $this->classesFor($owner);
        /** @var array<int, Program> $programs */
        $programs = [];
        foreach ([
            ...$offered,
            ...($wall?->getPrograms()->toArray() ?? []),
            ...array_map(static fn (WallOption $shared): Program => $shared->getProgram(), $wall?->getOptions()->toArray() ?? []),
            ...array_map(static fn (WallGroup $shared): Program => $shared->getGroupBatch()->getProgram(), $wall?->getGroups()->toArray() ?? []),
        ] as $program) {
            $programs[(int) $program->getId()] = $program;
        }

        $batches = [];
        foreach ([
            ...$this->groupBatches->findAllReadableForTeacherAndPrograms($owner, $offered),
            ...array_map(static fn (WallGroup $shared): GroupBatch => $shared->getGroupBatch(), $wall?->getGroups()->toArray() ?? []),
        ] as $batch) {
            $batches[(int) $batch->getProgram()->getId()][(int) $batch->getId()] = $batch;
        }

        $classes = [];
        foreach ($programs as $id => $program) {
            $isOffered = \in_array($program, $offered, true);
            $options = [];
            foreach ($program->getOptions() as $option) {
                $ticked = null !== $wall && $wall->getOptions()->exists(static fn (int $index, WallOption $each): bool => $each->isOf($program, $option));
                if ($isOffered || $ticked) {
                    $options[] = ['option' => $option, 'ticked' => $ticked];
                }
            }
            $groups = [];
            foreach ($batches[$id] ?? [] as $batch) {
                foreach (array_keys($batch->getGroups()) as $index) {
                    $ticked = null !== $wall && $wall->getGroups()->exists(static fn (int $key, WallGroup $each): bool => $each->isOf($batch, $index));
                    $groups[] = ['batch' => $batch, 'rank' => $index + 1, 'ticked' => $ticked];
                }
            }
            $classes[] = [
                'program' => $program,
                'offered' => $isOffered,
                'ticked' => null !== $wall && $wall->getPrograms()->contains($program),
                'options' => $options,
                'groups' => $groups,
                'open' => [] !== array_filter([...$options, ...$groups], static fn (array $each): bool => $each['ticked']),
            ];
        }

        return $classes;
    }

    /**
     * The people offered by the picker, narrowed by what was typed.
     *
     * @return list<User>
     */
    public function peopleFor(User $owner, string $search = '', int $limit = 20): array
    {
        if (WallAccess::isStaff($owner)) {
            $people = [
                ...\array_slice($this->users->findActiveMatchingAnyRole(WallAccess::STAFF_ROLES, [(int) $owner->getId()], $search), 0, $limit),
                ...$this->users->searchStudentsOfPrograms($this->classesFor($owner), $search, $limit),
            ];
            $people = array_values(array_filter($people, static fn (User $person, int $index): bool => array_search($person, $people, true) === $index, \ARRAY_FILTER_USE_BOTH));
            usort($people, self::byName(...));

            return \array_slice($people, 0, $limit);
        }

        $needle = mb_strtolower(trim($search));
        $people = array_filter(
            $this->classmatesAndTeachersOf($owner),
            static fn (User $person): bool => '' === $needle
                || str_contains(mb_strtolower(($person->getDisplayName() ?? '').' '.$person->getUsername()), $needle),
        );
        usort($people, self::byName(...));

        return \array_slice($people, 0, $limit);
    }

    public function mayInvite(User $owner, User $person): bool
    {
        if ($person === $owner || null !== $person->getInactiveDate()) {
            return false;
        }

        if (WallAccess::isStaff($owner)) {
            return WallAccess::isStaff($person)
                || (WallSupervisors::isStudent($person) && array_any($this->classesFor($owner), static fn (Program $program): bool => $program->getStudents()->contains($person)));
        }

        return \in_array($person, $this->classmatesAndTeachersOf($owner), true);
    }

    /**
     * Replaces the wall's audience by what the form names. An id that is neither already there nor
     * offered to this owner is dropped, never refused: the form only ever lists what is offered, so
     * such an id was typed by hand.
     *
     * Only the owner shares their wall, so the line of its history is theirs.
     */
    public function share(Wall $wall, WallSharing $sharing): void
    {
        $owner = $wall->getOwner();
        $before = $this->names($wall);

        foreach ($wall->getPrograms()->toArray() as $program) {
            if (!\in_array($program->getId(), $sharing->programIds, true)) {
                $wall->removeProgram($program);
            }
        }
        foreach ($wall->getOptions()->toArray() as $shared) {
            if (!$sharing->namesOption((int) $shared->getProgram()->getId(), (int) $shared->getOption()->getId())) {
                $wall->removeOption($shared);
            }
        }
        foreach ($wall->getGroups()->toArray() as $shared) {
            if (!$sharing->namesGroup((int) $shared->getGroupBatch()->getId(), $shared->getRank())) {
                $wall->removeGroup($shared);
            }
        }
        foreach ($wall->getMembers()->toArray() as $member) {
            if (!\in_array($member->getId(), $sharing->memberIds, true)) {
                $wall->removeMember($member);
            }
        }

        $classes = $this->classesFor($owner);
        foreach ($classes as $program) {
            if (\in_array($program->getId(), $sharing->programIds, true)) {
                $wall->addProgram($program);
            }
            foreach ($program->getOptions() as $option) {
                if ($sharing->namesOption((int) $program->getId(), (int) $option->getId())) {
                    $wall->addOption($program, $option);
                }
            }
        }
        if ([] !== $sharing->groupRanksByBatch) {
            foreach ($this->groupBatches->findAllReadableForTeacherAndPrograms($owner, $classes) as $batch) {
                foreach (array_keys($batch->getGroups()) as $index) {
                    if ($sharing->namesGroup((int) $batch->getId(), $index + 1)) {
                        $wall->addGroup($batch, $index);
                    }
                }
            }
        }
        foreach ($this->users->findByIds($sharing->memberIds) as $person) {
            if ($this->mayInvite($owner, $person)) {
                $wall->addMember($person);
            }
        }

        $after = $this->names($wall);
        $added = array_values(array_diff_key($after, $before));
        $removed = array_values(array_diff_key($before, $after));
        if ([] !== $added || [] !== $removed) {
            $this->journal->record($wall, WallActor::account($owner), WallEventType::SharingChanged, data: ['added' => $added, 'removed' => $removed]);
        }

        $this->setPublic($wall, $sharing->public && WallAccess::isStaff($owner));
    }

    private function setPublic(Wall $wall, bool $public): void
    {
        $before = $wall->isPublic();
        if ($public === $before) {
            return;
        }
        if ($public) {
            $wall->makePublic($wall->getPublicCode() ?? $this->address->newCode());
        } else {
            // What visitors could do goes with the link: opened again, the wall is read-only to them.
            $wall->makePrivate();
            $wall->setRights($wall->getRights()->withoutVisitors());
        }
        $this->journal->change($wall, WallActor::account($wall->getOwner()), WallEventType::PublicChanged, 'public', $before, $public);
    }

    /**
     * Everybody the wall is shared with, by the name the history will keep.
     *
     * @return array<string, string>
     */
    private function names(Wall $wall): array
    {
        $names = [];
        foreach ($wall->getPrograms() as $program) {
            $names['class'.$program->getId()] = $program->getDisplayShortName();
        }
        foreach ($wall->getOptions() as $shared) {
            $names['option'.$shared->getProgram()->getId().'-'.$shared->getOption()->getId()] = $shared->getProgram()->getDisplayShortName().' · '.$shared->getOption()->getShortName();
        }
        foreach ($wall->getGroups() as $shared) {
            $names['group'.$shared->getGroupBatch()->getId().'-'.$shared->getRank()] = $shared->getGroupBatch()->getName().' · '.$this->translator->trans('programToolsGroupTitleTemplateLabel', ['%n%' => $shared->getRank()]);
        }
        foreach ($wall->getMembers() as $member) {
            $names['person'.$member->getId()] = $member->getDisplayName() ?? $member->getUsername();
        }

        return $names;
    }

    private static function byName(User $a, User $b): int
    {
        return strcasecmp($a->getDisplayName() ?? $a->getUsername(), $b->getDisplayName() ?? $b->getUsername());
    }

    /** @return list<User> */
    private function classmatesAndTeachersOf(User $student): array
    {
        $people = [];
        foreach ($this->programs->findAllActiveForStudent($student) as $program) {
            foreach ([...$program->getStudents(), ...$program->getTeachers()] as $person) {
                if ($person !== $student && null === $person->getInactiveDate()) {
                    $people[(int) $person->getId()] = $person;
                }
            }
        }

        return array_values($people);
    }
}
