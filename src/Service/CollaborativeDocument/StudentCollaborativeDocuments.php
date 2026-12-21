<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\Assignment;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\User;
use App\Enum\Feature;
use App\Enum\OfficeEditorMode;
use App\Repository\AssignmentRepository;
use App\Repository\CollaborativeDocumentCopyRepository;
use App\Security\FeatureAccess;
use Symfony\Contracts\Service\ResetInterface;

/**
 * A student's copies they may open now (§9, « Ressources › Documents collaboratifs »): the list, and
 * whether the entry is drawn at all - the entry exists only once there is something behind it.
 * Memoised per request: the navigation asks on every page.
 *
 * @phpstan-type StudentCopyRow array{copy: CollaborativeDocumentCopy, mode: OfficeEditorMode, assignment: ?Assignment}
 */
final class StudentCollaborativeDocuments implements ResetInterface
{
    /** @var array<int, list<StudentCopyRow>> */
    private array $memo = [];

    public function __construct(
        private readonly CollaborativeDocumentCopyRepository $copies,
        private readonly AssignmentRepository $assignments,
        private readonly CollaborativeDocumentPermissions $permissions,
        private readonly FeatureAccess $featureAccess,
    ) {
    }

    /** @return list<StudentCopyRow> */
    public function of(User $student): array
    {
        $id = (int) $student->getId();
        if (isset($this->memo[$id])) {
            return $this->memo[$id];
        }

        if (!$this->featureAccess->isEnabled(Feature::CollaborativeDocuments, $student)) {
            return $this->memo[$id] = [];
        }

        $rows = [];
        foreach ($this->copies->findForStudent($student) as $copy) {
            $mode = $this->permissions->copyMode($copy, $student);
            if (null !== $mode) {
                $rows[] = ['copy' => $copy, 'mode' => $mode, 'assignment' => null];
            }
        }

        if ([] !== $rows) {
            $byShare = [];
            foreach ($this->assignments->findBy(['collaborativeDocumentShare' => array_map(static fn (array $row) => $row['copy']->getShare(), $rows), 'deletedAt' => null]) as $assignment) {
                $byShare[(int) $assignment->getCollaborativeDocumentShare()?->getId()] = $assignment;
            }
            foreach ($rows as $index => $row) {
                $rows[$index]['assignment'] = $byShare[(int) $row['copy']->getShare()->getId()] ?? null;
            }
        }

        return $this->memo[$id] = $rows;
    }

    public function reset(): void
    {
        $this->memo = [];
    }
}
