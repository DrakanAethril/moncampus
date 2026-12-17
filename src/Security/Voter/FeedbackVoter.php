<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Feedback;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * « Qui fait quoi » on a feedback (design/validated/feedback.md §2), the rule of the virtual boards:
 *
 * - **VIEW** - the results, the exports, a copy for oneself - and **EDIT** - the content, the dates,
 *   the link and its QR code, the hidden messages: its author and the colleagues it is shared with,
 *   alike;
 * - **MANAGE** - its name, its class, the sharing, the deletion: its author alone.
 *
 * Administrators are nobody here: the answers are often about whoever was teaching.
 *
 * Answering is no attribute of this Voter: a visitor has no account. FeedbackRecorder decides it.
 * The controllers turn a refusal into a 404.
 */
class FeedbackVoter extends Voter
{
    public const string VIEW = 'FEEDBACK_VIEW';
    public const string EDIT = 'FEEDBACK_EDIT';
    public const string MANAGE = 'FEEDBACK_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::EDIT, self::MANAGE], true) && $subject instanceof Feedback;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$subject instanceof Feedback) {
            return false;
        }

        return self::MANAGE === $attribute ? $subject->isOwnedBy($user) : $subject->isOpenTo($user);
    }
}
