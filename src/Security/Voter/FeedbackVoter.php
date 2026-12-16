<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Feedback;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * A feedback is its author's (design/validated/feedback.md §2). The colleagues they name read the
 * results - VIEW: the results page, the exports, a copy for themselves. Everything else - sharing,
 * content, dates, hidden messages, readers, deletion - is MANAGE, the author's alone. Administrators
 * are nobody here: the answers are often about whoever was teaching.
 *
 * Answering is no attribute of this Voter: a visitor has no account. FeedbackRecorder decides it.
 * The controllers turn a refusal into a 404.
 */
class FeedbackVoter extends Voter
{
    public const string VIEW = 'FEEDBACK_VIEW';
    public const string MANAGE = 'FEEDBACK_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::MANAGE], true) && $subject instanceof Feedback;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$subject instanceof Feedback) {
            return false;
        }

        return $subject->isOwnedBy($user) || (self::VIEW === $attribute && $subject->isReadBy($user));
    }
}
