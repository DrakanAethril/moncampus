<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * How a share hands its document out (design/validated/collaborative-office-documents.md §5, §9):
 * one copy for the whole class, one per group of a saved lot, one per student, or one per student
 * of a chosen few.
 */
enum CollaborativeDocumentDistribution: string
{
    case WholeClass = 'whole_class';
    case PerGroup = 'per_group';
    case PerStudent = 'per_student';
    case SelectedStudents = 'selected_students';

    public function labelKey(): string
    {
        return match ($this) {
            self::WholeClass => 'collabDistributionWholeClassLabel',
            self::PerGroup => 'collabDistributionPerGroupLabel',
            self::PerStudent => 'collabDistributionPerStudentLabel',
            self::SelectedStudents => 'collabDistributionSelectedStudentsLabel',
        };
    }

    public function hintKey(): string
    {
        return match ($this) {
            self::WholeClass => 'collabDistributionWholeClassHint',
            self::PerGroup => 'collabDistributionPerGroupHint',
            self::PerStudent => 'collabDistributionPerStudentHint',
            self::SelectedStudents => 'collabDistributionSelectedStudentsHint',
        };
    }
}
