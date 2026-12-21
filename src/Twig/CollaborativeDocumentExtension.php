<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Service\CollaborativeDocument\StudentCollaborativeDocuments;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Powers Ressources › « Documents collaboratifs » (design/validated/collaborative-office-documents.md
 * §9): the entry is drawn only once the student has a copy they may open now. The answer is held for
 * the request by StudentCollaborativeDocuments, which the worker resets between requests.
 */
class CollaborativeDocumentExtension extends AbstractExtension
{
    public function __construct(private readonly StudentCollaborativeDocuments $documents)
    {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('has_collaborative_documents', $this->hasCollaborativeDocuments(...)),
        ];
    }

    public function hasCollaborativeDocuments(?User $user): bool
    {
        return null !== $user && [] !== $this->documents->of($user);
    }
}
