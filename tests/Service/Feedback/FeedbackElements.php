<?php

declare(strict_types=1);

namespace App\Tests\Service\Feedback;

use App\Entity\Feedback;
use App\Entity\FeedbackElement;
use App\Entity\User;
use App\Enum\FeedbackElementType;
use App\Service\Feedback\FeedbackElementSettings;

/** Builds elements as the database would hand them back, ids included. */
trait FeedbackElements
{
    /** @param array<string, mixed> $settings */
    private function element(int $id, FeedbackElementType $type, array $settings = [], bool $required = true): FeedbackElement
    {
        $element = (new FeedbackElement(new Feedback(new User('author'), 'ABC234'), $type))
            ->setQuestion('Question '.$id)
            ->setRequired($required)
            ->setSettings(FeedbackElementSettings::fromArray($settings));
        (new \ReflectionProperty($element, 'id'))->setValue($element, $id);

        return $element;
    }

    /** @return array{options: list<array{id: string, label: string}>} */
    private function options(string ...$ids): array
    {
        return ['options' => array_map(static fn (string $id): array => ['id' => $id, 'label' => strtoupper($id)], array_values($ids))];
    }
}
