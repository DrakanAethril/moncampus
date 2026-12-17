<?php

declare(strict_types=1);

namespace App\Service\ClassBoard;

use App\Entity\ClassBoard;
use App\Entity\User;
use App\Security\StructureAccessChecker;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Dupliquer » (design/validated/tableau-virtuel.md, §4): the class, the background, the whole
 * layout and the drawings, under « … (copie) » - numbered if that is taken too. Persisted and
 * flushed here.
 *
 * A copy is the own board of whoever asked for it, shared with nobody. Copied from a colleague's, it
 * leaves behind what is only theirs: the class when the new owner does not teach there, and the
 * files, séances, lots… they could not read by themselves (ClassBoardSources::keepReadable()).
 */
final class ClassBoardDuplicator
{
    public function __construct(
        private readonly ClassBoardNaming $naming,
        private readonly ClassBoardDrawings $drawings,
        private readonly ClassBoardSources $sources,
        private readonly StructureAccessChecker $accessChecker,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function duplicate(ClassBoard $source, User $owner): ClassBoard
    {
        $program = $source->getProgram();
        if (null !== $program && !$source->isOwnedBy($owner) && !$this->accessChecker->isProgramTeacher($program)) {
            $program = null;
        }

        $copy = new ClassBoard($owner, $this->naming->copyOf($owner, $source->getName()), $program);
        $copy->setBackground($source->getBackground());
        $copy->setLayout($this->sources->keepReadable($copy, $source->getLayout(), $owner));

        $this->entityManager->persist($copy);
        $this->entityManager->flush();

        // The drawings are copied once the copy has its id, which their keys carry.
        if ([] !== ClassBoardDrawings::keys($copy->getLayout())) {
            $this->drawings->copyInto($copy);
            $this->entityManager->flush();
        }

        return $copy;
    }
}
