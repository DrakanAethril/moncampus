<?php

declare(strict_types=1);

namespace App\Controller\Feedback;

use App\Entity\Feedback;
use App\Entity\User;
use App\Repository\FeedbackRepository;
use App\Service\Feedback\FeedbackLiveNotifier;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mercure\Authorization;

/**
 * What the screens of whoever works on a feedback share. A feedback one may not open answers 404, never 403: for whoever
 * it is not theirs to read, it does not exist (App\Security\Voter\FeedbackVoter).
 */
trait FeedbackControllerTrait
{
    private const string CSRF_TOKEN_ID = 'feedback';

    private function findFeedback(int $id, FeedbackRepository $feedbacks, string $attribute): Feedback
    {
        $feedback = $feedbacks->find($id);
        if (null === $feedback || !$this->isGranted($attribute, $feedback)) {
            throw $this->createNotFoundException();
        }

        return $feedback;
    }

    private function assertToken(?string $token): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * The cookie the live feed is read with, or false when it cannot be set (the hub on another
     * domain): the screen is then whole and simply static - App\Controller\WordCloud\
     * WordCloudControllerTrait::grantLiveSubscription() says more.
     */
    private function grantLiveSubscription(Request $request, Authorization $authorization, FeedbackLiveNotifier $notifier, Feedback $feedback): bool
    {
        try {
            $authorization->setCookie($request, [$notifier->topic($feedback)], [], [], 'subscriber');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
