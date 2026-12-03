<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\InternshipEvaluationPeriod;
use App\Entity\InternshipTutorLink;
use App\Entity\Program;

/** A bilan whose only missing signature is the centre's (AlternanceReminderBoard::awaitingCentre()). */
final readonly class CentreSignatureWaiting
{
    public function __construct(
        public Program $program,
        public InternshipTutorLink $tutorLink,
        public InternshipEvaluationPeriod $period,
        public int $rank,
    ) {
    }
}
