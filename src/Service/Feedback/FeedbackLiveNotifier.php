<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\Feedback;
use App\Repository\FeedbackRepository;
use App\Repository\FeedbackResponseRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Tells the results page and the projected screen that something moved: a revision and how many
 * have answered, never an answer - each browser then asks for its own reading.
 *
 * Moves the revision too, by its own atomic UPDATE and after the answer is committed: taking the
 * feedback's row inside that transaction would make a whole room answer one at a time, or deadlock
 * on the foreign keys. **Never throws**: what it reports is already recorded.
 */
class FeedbackLiveNotifier
{
    public function __construct(
        private readonly HubInterface $hub,
        private readonly FeedbackRepository $feedbacks,
        private readonly FeedbackResponseRepository $responses,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function topic(Feedback $feedback): string
    {
        return \sprintf('/feedbacks/%d', (int) $feedback->getId());
    }

    public function publish(Feedback $feedback): void
    {
        try {
            $revision = $this->feedbacks->moveRevision($feedback);
            $this->hub->publish(new Update(
                $this->topic($feedback),
                json_encode(['revision' => $revision, 'responses' => $this->responses->countFor($feedback)], \JSON_THROW_ON_ERROR),
                true,
            ));
        } catch (\Throwable $exception) {
            $this->logger->warning('The feedback screens could not be told of a change.', [
                'feedback' => $feedback->getId(),
                'exception' => $exception,
            ]);
        }
    }
}
