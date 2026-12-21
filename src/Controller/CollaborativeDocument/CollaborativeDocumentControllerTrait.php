<?php

declare(strict_types=1);

namespace App\Controller\CollaborativeDocument;

use App\Entity\CollaborativeDocument;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\User;
use App\Service\PostValue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\HubInterface;

/**
 * What the screens of the collaborative documents share. Whatever one may not open answers 404,
 * never 403: for whoever it is not theirs to read, it does not exist
 * (App\Security\Voter\CollaborativeDocumentVoter).
 */
trait CollaborativeDocumentControllerTrait
{
    private const string CSRF_TOKEN_ID = 'collaborative-document';

    private function document(EntityManagerInterface $entityManager, int $id, string $attribute): CollaborativeDocument
    {
        $document = $entityManager->find(CollaborativeDocument::class, $id);
        if (null === $document || !$this->isGranted($attribute, $document)) {
            throw $this->createNotFoundException();
        }

        return $document;
    }

    private function share(EntityManagerInterface $entityManager, int $id, string $attribute): CollaborativeDocumentShare
    {
        $share = $entityManager->find(CollaborativeDocumentShare::class, $id);
        if (null === $share || !$this->isGranted($attribute, $share)) {
            throw $this->createNotFoundException();
        }

        return $share;
    }

    private function copy(EntityManagerInterface $entityManager, int $id, string $attribute): CollaborativeDocumentCopy
    {
        $copy = $entityManager->find(CollaborativeDocumentCopy::class, $id);
        if (null === $copy || !$this->isGranted($attribute, $copy)) {
            throw $this->createNotFoundException();
        }

        return $copy;
    }

    private function assertToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, PostValue::string($request, '_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * The hub's public address when the page may listen to these topics, else '' - the screen is then
     * whole and simply static (the hub on another domain).
     *
     * @param list<string> $topics
     */
    private function liveUrl(Request $request, Authorization $authorization, HubInterface $hub, array $topics): string
    {
        try {
            $authorization->setCookie($request, $topics, [], [], 'subscriber');

            return $hub->getPublicUrl();
        } catch (\Throwable) {
            return '';
        }
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }

    private static function moment(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);
        if ('' === $value) {
            return null;
        }

        $moment = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value, new \DateTimeZone('Europe/Paris'));

        return false === $moment ? null : $moment;
    }
}
