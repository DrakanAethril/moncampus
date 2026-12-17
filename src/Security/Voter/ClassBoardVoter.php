<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\ClassBoard;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * « Qui fait quoi » on a virtual board (design/validated/tableau-virtuel.md, §2 and §12):
 *
 * - **VIEW** - show it, duplicate it - and **EDIT** - add, move, set and remove widgets, change the
 *   background: its owner and the colleagues it is shared with, alike;
 * - **MANAGE** - rename, link to a class, share, delete: its owner alone.
 *
 * Nobody else, administrators included: the same rule as « un travail n'est qu'à son auteur ».
 *
 * The controllers turn a refusal into a 404, not a 403: somebody else's board does not exist.
 */
class ClassBoardVoter extends Voter
{
    public const string VIEW = 'CLASS_BOARD_VIEW';
    public const string EDIT = 'CLASS_BOARD_EDIT';
    public const string MANAGE = 'CLASS_BOARD_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::EDIT, self::MANAGE], true) && $subject instanceof ClassBoard;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User || !$subject instanceof ClassBoard) {
            return false;
        }

        return self::MANAGE === $attribute ? $subject->isOwnedBy($user) : $subject->isOpenTo($user);
    }
}
