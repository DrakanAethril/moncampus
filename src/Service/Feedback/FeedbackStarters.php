<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Enum\FeedbackElementType;
use App\Service\JsonRequestPayload;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * The questionnaires « Nouveau feedback » offers to start from (config/feedback/starters.yaml): what
 * one starts *from*, copied into the editor and never linked to. FeedbackStartersTest saves each one
 * through FeedbackWriter, so a broken file fails there rather than in front of a teacher.
 *
 * @phpstan-import-type EditorDocument from FeedbackDocument
 * @phpstan-import-type ElementRow from FeedbackDocument
 */
final class FeedbackStarters
{
    /** @var array<string, JsonRequestPayload>|null */
    private ?array $starters = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/config/feedback/starters.yaml')]
        private readonly string $path,
        private readonly FeedbackDocument $documents,
    ) {
    }

    /** @return array<string, array{label: string, count: int}> by slug, in the order offered */
    public function choices(): array
    {
        return array_map(static fn (JsonRequestPayload $starter): array => [
            'label' => $starter->string('label'),
            'count' => \count($starter->objects('elements')),
        ], $this->all());
    }

    /** @return EditorDocument|null a new feedback filled with this starter, or null when there is none of that name */
    public function document(string $slug, \DateTimeImmutable $now): ?array
    {
        $starter = $this->all()[$slug] ?? null;
        if (null === $starter) {
            return null;
        }

        return [
            'publicTitle' => $starter->string('publicTitle'),
            'welcomeText' => $starter->string('welcomeText'),
            'elements' => array_map($this->element(...), $starter->objects('elements')),
        ] + $this->documents->blank($now);
    }

    /** @return ElementRow */
    private function element(JsonRequestPayload $row): array
    {
        return [
            'id' => null,
            'type' => $row->string('type'),
            'question' => $row->string('question'),
            'required' => $row->bool('required', FeedbackElementType::Text->value !== $row->string('type')),
            'low' => $row->string('low'),
            'high' => $row->string('high'),
            'words' => $row->strings('words'),
            'options' => array_map(static fn (string $label): array => ['id' => '', 'label' => $label], $row->strings('options')),
            'max' => $row->int('max'),
            'top' => $row->int('top'),
        ];
    }

    /** @return array<string, JsonRequestPayload> */
    private function all(): array
    {
        if (null !== $this->starters) {
            return $this->starters;
        }

        $file = Yaml::parseFile($this->path);
        $this->starters = [];
        foreach (\is_array($file) && \is_array($file['starters'] ?? null) ? $file['starters'] : [] as $slug => $starter) {
            if (\is_array($starter)) {
                $this->starters[(string) $slug] = JsonRequestPayload::fromArray($starter);
            }
        }

        return $this->starters;
    }
}
