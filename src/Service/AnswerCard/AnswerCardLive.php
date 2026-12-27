<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardSession;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Tells the projected page and the phone that the session moved: a revision and nothing else, each
 * then asks for its own reading. Never throws: what it reports is already recorded, and the screens
 * ask again by themselves when the hub is silent.
 */
class AnswerCardLive
{
    public function __construct(
        private readonly HubInterface $hub,
        private readonly Authorization $authorization,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function topic(int $sessionId): string
    {
        return \sprintf('/answer-cards/%d', $sessionId);
    }

    /** The hub's address with the cookie that opens this session's topic, or '' when it cannot be set. */
    public function subscribe(Request $request, AnswerCardSession $session): string
    {
        try {
            $this->authorization->setCookie($request, [$this->topic((int) $session->getId())], [], [], 'subscriber');

            return $this->hub->getPublicUrl();
        } catch (\Throwable) {
            return '';
        }
    }

    public function publish(int $sessionId, int $revision): void
    {
        try {
            $this->hub->publish(new Update($this->topic($sessionId), json_encode(['revision' => $revision], \JSON_THROW_ON_ERROR), true));
        } catch (\Throwable $exception) {
            $this->logger->warning('The answer-card screens could not be told of a change.', ['session' => $sessionId, 'exception' => $exception]);
        }
    }
}
