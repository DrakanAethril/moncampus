<?php

declare(strict_types=1);

namespace App\Service\ClassBoard;

use App\Entity\ClassBoard;
use App\Entity\Feedback;
use App\Entity\User;
use App\Enum\FeedbackStatus;
use App\Repository\FeedbackRepository;
use App\Service\Feedback\FeedbackPublicAddress;
use Symfony\Component\Clock\ClockInterface;

/**
 * The two feedback widgets of a board, read for ClassBoardWidgetData: how a feedback is answered -
 * its title, its QR code, its address - and never anything of the answers.
 *
 * « Feedback » offers the ones open to whoever holds the link, on any board; « Feedback de la
 * classe » the ones reserved to the board's own class. Both offer the viewer's own feedbacks only:
 * sharing one is its author's (FeedbackVoter::MANAGE), a colleague who reads the results included.
 * On a shared board, the one a colleague placed shows like the rest of the board.
 */
final class ClassBoardFeedbacks
{
    public function __construct(
        private readonly FeedbackRepository $repository,
        private readonly FeedbackPublicAddress $address,
        private readonly ClockInterface $clock,
        private readonly ClassBoardSources $sources,
    ) {
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return array<string, mixed>
     */
    public function forBoard(ClassBoard $board, array $config, bool $ofTheClass, User $viewer): array
    {
        $now = $this->clock->now();
        $feedbackId = \is_int($config['feedbackId'] ?? null) ? $config['feedbackId'] : null;

        $chosen = null;
        $choices = [];
        foreach ($this->repository->findOwnedByReach($viewer, $ofTheClass ? $board->getProgram() : null) as $feedback) {
            $status = $feedback->statusAt($now);
            if ($feedback->getId() === $feedbackId) {
                $chosen = $feedback;
            } elseif (FeedbackStatus::Closed === $status) {
                // A closed feedback takes no answer any more; only one already placed stays listed.
                continue;
            }
            $choices[] = ['id' => (int) $feedback->getId(), 'label' => $feedback->getName(), 'status' => $status];
        }

        if (null !== $feedbackId && null === $chosen) {
            $placed = $this->sources->colleaguesFeedback($board, $feedbackId);
            if (null !== $placed && $placed->isReservedToProgram() === $ofTheClass && (!$ofTheClass || $placed->getProgram() === $board->getProgram())) {
                $chosen = $placed;
                $choices[] = ['id' => $feedbackId, 'label' => $placed->getName(), 'status' => $placed->statusAt($now)];
            }
        }

        if (null !== $feedbackId && null === $chosen) {
            return ['state' => ClassBoardWidgetData::SOURCE_MISSING, 'feedbacks' => $choices];
        }

        return [
            'state' => ClassBoardWidgetData::OK,
            'feedbacks' => $choices,
            'feedback' => null === $chosen ? null : $this->view($chosen, $chosen->statusAt($now)),
        ];
    }

    /** @return array{title: string, url: string, address: string, status: FeedbackStatus} */
    private function view(Feedback $feedback, FeedbackStatus $status): array
    {
        return [
            'title' => $feedback->displayTitle(),
            'url' => $this->address->url($feedback),
            'address' => $this->address->label($feedback),
            'status' => $status,
        ];
    }
}
