<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AnswerCardSession;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * An answer-card session is its teacher's alone, to run, to read and to delete: it names what each
 * student answered. Administrators are nobody here, and the controllers turn a refusal into a 404.
 */
class AnswerCardSessionVoter extends Voter
{
    public const string OWN = 'ANSWER_CARD_SESSION_OWN';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::OWN === $attribute && $subject instanceof AnswerCardSession;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $subject instanceof AnswerCardSession && $subject->isOwnedBy($user);
    }
}
