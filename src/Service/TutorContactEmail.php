<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;

/**
 * Writes a tutor's contact address as the UFA corrected it. Staff typing it on the tutor's behalf
 * is trusted outright, as when they create the tutor (ContactEmailVerifier::markVerifiedByStaff()):
 * no confirmation mail, and whatever change the tutor had left pending is dropped - the address the
 * UFA just set is the one in force. Uniqueness is the form's to check (TutorContactEmailType).
 */
final readonly class TutorContactEmail
{
    public function __construct(private ContactEmailVerifier $verifier)
    {
    }

    /** @return bool whether the address changed */
    public function change(User $tutor, string $email): bool
    {
        $email = trim($email);
        if ($email === $tutor->getContactEmail()) {
            return false;
        }

        $tutor->setContactEmail($email);
        $tutor->setPendingContactEmail(null);
        $this->verifier->markVerifiedByStaff($tutor);

        return true;
    }
}
