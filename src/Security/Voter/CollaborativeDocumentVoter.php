<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\CollaborativeDocument;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\User;
use App\Enum\OfficeEditorMode;
use App\Service\CollaborativeDocument\CollaborativeDocumentPermissions;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * « Qui fait quoi » on the collaborative documents (design/validated/collaborative-office-documents.md
 * §8), every rule of which is App\Service\CollaborativeDocument\CollaborativeDocumentAccess.
 *
 * - on a document: WRITE (open it in editing, share it to one's classes), MANAGE (rename, co-authors,
 *   delete);
 * - on a share: FOLLOW (its follow-up), MANAGE (its dates, its members, its travail, its deletion);
 * - on a copy: OPEN (in any mode), EDIT (in editing).
 *
 * Administrators are nobody here: these are pupils' writings. The controllers turn a refusal into a
 * 404.
 */
class CollaborativeDocumentVoter extends Voter
{
    public const string WRITE = 'COLLAB_DOCUMENT_WRITE';
    public const string MANAGE = 'COLLAB_DOCUMENT_MANAGE';
    public const string FOLLOW_SHARE = 'COLLAB_SHARE_FOLLOW';
    public const string MANAGE_SHARE = 'COLLAB_SHARE_MANAGE';
    public const string OPEN_COPY = 'COLLAB_COPY_OPEN';
    public const string EDIT_COPY = 'COLLAB_COPY_EDIT';

    public function __construct(
        private readonly CollaborativeDocumentPermissions $permissions,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::WRITE, self::MANAGE => $subject instanceof CollaborativeDocument,
            self::FOLLOW_SHARE, self::MANAGE_SHARE => $subject instanceof CollaborativeDocumentShare,
            self::OPEN_COPY, self::EDIT_COPY => $subject instanceof CollaborativeDocumentCopy,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        return match (true) {
            $subject instanceof CollaborativeDocument => self::WRITE === $attribute
                ? $this->permissions->mayWriteDocument($subject, $user)
                : $this->permissions->mayManageDocument($subject, $user),
            $subject instanceof CollaborativeDocumentShare => self::FOLLOW_SHARE === $attribute
                ? $this->permissions->mayFollowShare($subject, $user)
                : $this->permissions->mayManageShare($subject, $user),
            $subject instanceof CollaborativeDocumentCopy => match ($this->permissions->copyMode($subject, $user)) {
                OfficeEditorMode::Edit => true,
                OfficeEditorMode::View => self::OPEN_COPY === $attribute,
                null => false,
            },
            default => false,
        };
    }
}
