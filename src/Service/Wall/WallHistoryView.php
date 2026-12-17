<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\Wall;
use App\Entity\WallEvent;
use App\Enum\WallAfterClose;
use App\Enum\WallEventGroup;
use App\Enum\WallEventType;
use App\Enum\WallFormat;
use App\Enum\WallGesture;
use App\Enum\WallLabelTone;
use App\Enum\WallRole;
use App\Repository\WallEventRepository;
use App\Service\JsonRequestPayload;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A wall's history as its screen reads it: one page of lines, each a sentence, what it unfolds on -
 * the fields before and after, or what was taken away - and what it can give back.
 *
 * @phpstan-type HistoryValue array{kind: 'text'|'color'|'image'|'file'|'none', value: string, name: string}
 * @phpstan-type HistoryChange array{label: ?string, before: HistoryValue, after: HistoryValue}
 * @phpstan-type HistoryCard array{title: string, text: string, label: string, link: string, imageKey: string, fileKey: string, fileName: string, checklist: list<array{text: string, done: bool}>, comments: list<string>}
 * @phpstan-type HistoryLine array{event: WallEvent, sentence: string, changes: list<HistoryChange>, notes: list<array{label: ?string, text: string}>, cards: list<HistoryCard>, restore: 'card'|'list'|'field'|null, restored: bool, needsList: bool}
 * @phpstan-type HistoryPage array{days: array<string, list<HistoryLine>>, page: int, pages: int, total: int, first: ?WallEvent, people: array<string, string>}
 */
final class WallHistoryView
{
    public const int PER_PAGE = 50;

    public function __construct(
        private readonly WallEventRepository $events,
        private readonly WallRestorer $restorer,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return HistoryPage */
    public function page(Wall $wall, ?WallEventGroup $group, ?string $person, int $page): array
    {
        $total = $this->events->countMatching($wall, $group, $person);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $events = $this->events->findPage($wall, $group, $person, $page, self::PER_PAGE);
        $restored = $this->events->findRestoredIds($events);

        $days = [];
        foreach ($events as $event) {
            $days[$event->getCreatedAt()->format('Y-m-d')][] = $this->line($event, \in_array($event->getId(), $restored, true));
        }

        return ['days' => $days, 'page' => $page, 'pages' => $pages, 'total' => $total, 'first' => $this->events->findFirst($wall), 'people' => $this->events->findPeople($wall)];
    }

    /** @return HistoryLine */
    private function line(WallEvent $event, bool $restored): array
    {
        $type = $event->getType();
        $data = JsonRequestPayload::fromArray($event->getData());
        $restorable = !$restored && $this->restorer->mayRestore($event);

        return [
            'event' => $event,
            'sentence' => $this->sentence($event, $data),
            'changes' => $this->changes($event, $data),
            'notes' => $this->notes($type, $data),
            'cards' => match (true) {
                $type->takesACard() => [$this->card($data)],
                $type->takesAList() => array_map($this->card(...), $data->objects('cards')),
                default => [],
            },
            'restore' => match (true) {
                !$restorable => null,
                $type->takesACard() => 'card',
                $type->takesAList() => 'list',
                default => 'field',
            },
            'restored' => $restored,
            'needsList' => $restorable && $this->restorer->needsAList($event),
        ];
    }

    private function sentence(WallEvent $event, JsonRequestPayload $data): string
    {
        $type = $event->getType();
        $key = match ($type) {
            WallEventType::WallChanged, WallEventType::CardChanged => 'wallHistory'.$type->name.ucfirst((string) $event->getField()).'Text',
            WallEventType::ListChanged => 'wallHistoryListChanged'.('locked' === $event->getField() ? ($data->bool('after') ? 'Locked' : 'Unlocked') : ucfirst((string) $event->getField())).'Text',
            WallEventType::CardTicked => $data->object('after')->bool('done') ? 'wallHistoryCardTickedText' : 'wallHistoryCardUntickedText',
            WallEventType::CardMoved => 'position' === $event->getField() ? 'wallHistoryCardReorderedText' : 'wallHistoryCardMovedText',
            WallEventType::PublicChanged => $data->bool('after') ? 'wallHistoryMadePublicText' : 'wallHistoryMadePrivateText',
            default => $type->sentenceKey(),
        };

        return $this->translator->trans($key, [
            '%actor%' => $event->isWrittenByGuest() ? $this->translator->trans('wallHistoryGuestName', ['%name%' => $event->getAuthorLabel()]) : $event->getAuthorLabel(),
            '%subject%' => $event->getSubject(),
            '%list%' => $data->string('list'),
            '%item%' => '' !== $data->string('item') ? $data->string('item') : $data->object('after')->string('text'),
            '%from%' => $data->object('before')->string('title'),
            '%to%' => $data->object('after')->string('title'),
            '%author%' => $data->string('author'),
        ]);
    }

    /** @return list<HistoryChange> */
    private function changes(WallEvent $event, JsonRequestPayload $data): array
    {
        $before = $data->object('before');
        $after = $data->object('after');

        return match ($event->getType()) {
            WallEventType::WallChanged => match ($event->getField()) {
                'background' => [['label' => null, 'before' => self::background($before), 'after' => self::background($after)]],
                'format' => [$this->text($this->format($data->string('before')), $this->format($data->string('after')))],
                'title' => [$this->text($data->string('before'), $data->string('after'))],
                default => [$this->text($this->yesNo($data->bool('before')), $this->yesNo($data->bool('after')))],
            },
            WallEventType::RightsChanged => $this->rights($before->toArray(), $after->toArray()),
            WallEventType::DatesChanged => $this->dates($before, $after),
            WallEventType::ListChanged => match ($event->getField()) {
                'title' => [$this->text($data->string('before'), $data->string('after'))],
                'color' => [['label' => null, 'before' => self::color($data->string('before')), 'after' => self::color($data->string('after'))]],
                default => [],
            },
            WallEventType::CardChanged => [match ($event->getField()) {
                'image' => ['label' => null, 'before' => self::value('image', $data->string('before')), 'after' => self::value('image', $data->string('after'))],
                'file' => ['label' => null, 'before' => self::value('file', $before->string('key'), $before->string('name')), 'after' => self::value('file', $after->string('key'), $after->string('name'))],
                'link' => $this->text(self::link($before), self::link($after)),
                'label' => $this->text($this->tag($before), $this->tag($after)),
                default => $this->text($data->string('before'), $data->string('after')),
            }],
            default => [],
        };
    }

    /** @return list<array{label: ?string, text: string}> */
    private function notes(WallEventType $type, JsonRequestPayload $data): array
    {
        return match ($type) {
            WallEventType::SharingChanged => array_values(array_filter([
                ['label' => $this->translator->trans('wallHistorySharedWithLabel'), 'text' => implode(', ', $data->strings('added'))],
                ['label' => $this->translator->trans('wallHistoryNoLongerSharedLabel'), 'text' => implode(', ', $data->strings('removed'))],
            ], static fn (array $note): bool => '' !== $note['text'])),
            WallEventType::CommentAdded, WallEventType::CommentDeleted => [['label' => null, 'text' => $data->string('text')]],
            default => [],
        };
    }

    /**
     * The boxes that moved, one line each: « Étudiants · Cartes · créer : non → oui ».
     *
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $after
     *
     * @return list<HistoryChange>
     */
    private function rights(array $before, array $after): array
    {
        $was = JsonRequestPayload::fromArray($before);
        $is = JsonRequestPayload::fromArray($after);
        $changes = [];
        foreach (WallRole::gridRows() as $row) {
            foreach (WallGesture::cases() as $gesture) {
                $allowed = \in_array($gesture->value, $was->strings($row->value), true);
                if ($allowed === \in_array($gesture->value, $is->strings($row->value), true)) {
                    continue;
                }
                $changes[] = $this->text(
                    $this->yesNo($allowed),
                    $this->yesNo(!$allowed),
                    \sprintf('%s · %s · %s', $this->translator->trans($row->labelKey()), $this->translator->trans($gesture->groupKey()), $this->translator->trans($gesture->labelKey())),
                );
            }
        }

        return $changes;
    }

    /** @return list<HistoryChange> */
    private function dates(JsonRequestPayload $before, JsonRequestPayload $after): array
    {
        $changes = [];
        foreach (['opensAt' => 'wallOpensAtLabel', 'closesAt' => 'wallClosesAtLabel'] as $key => $label) {
            if ($before->string($key) !== $after->string($key)) {
                $changes[] = $this->text(self::moment($before->string($key)), self::moment($after->string($key)), $this->translator->trans($label));
            }
        }
        if ($before->string('afterClose') !== $after->string('afterClose')) {
            $changes[] = $this->text($this->afterClose($before->string('afterClose')), $this->afterClose($after->string('afterClose')), $this->translator->trans('wallAfterCloseLabel'));
        }

        return $changes;
    }

    /** @return HistoryCard */
    private function card(JsonRequestPayload $card): array
    {
        return [
            'title' => $card->string('title'),
            'text' => $card->string('text'),
            'label' => $card->string('label'),
            'link' => $card->string('linkUrl'),
            'imageKey' => $card->string('imageKey'),
            'fileKey' => $card->string('fileKey'),
            'fileName' => $card->string('fileName'),
            'checklist' => array_map(static fn (JsonRequestPayload $item): array => ['text' => $item->string('text'), 'done' => $item->bool('done')], $card->objects('checklist')),
            'comments' => array_map(static fn (JsonRequestPayload $comment): string => $comment->string('text'), $card->objects('comments')),
        ];
    }

    /** @return HistoryChange */
    private function text(string $before, string $after, ?string $label = null): array
    {
        return ['label' => $label, 'before' => self::value('text', $before), 'after' => self::value('text', $after)];
    }

    /**
     * @param 'text'|'color'|'image'|'file' $kind
     *
     * @return HistoryValue
     */
    private static function value(string $kind, string $value, string $name = ''): array
    {
        return ['kind' => '' === $value ? 'none' : $kind, 'value' => $value, 'name' => $name];
    }

    /** @return HistoryValue */
    private static function background(JsonRequestPayload $background): array
    {
        return '' !== $background->string('image') ? self::value('image', $background->string('image')) : self::color($background->string('color'));
    }

    /**
     * A colour the writer checked, or the default one. It goes into a style attribute, so anything
     * else is nothing.
     *
     * @return HistoryValue
     */
    private static function color(string $color): array
    {
        return self::value('color', 1 === preg_match('/\A#[0-9a-f]{6}\z/', $color) ? $color : '');
    }

    private static function link(JsonRequestPayload $link): string
    {
        $title = $link->string('title');

        return '' === $title || $title === $link->string('url') ? $link->string('url') : $title.' - '.$link->string('url');
    }

    private function tag(JsonRequestPayload $label): string
    {
        $text = $label->string('text');
        $shade = $label->string('tone');
        $tone = WallLabelTone::tryFrom($shade);

        return '' === $text || '' === $shade ? $text : $text.' · '.(null === $tone ? $shade : $this->translator->trans($tone->labelKey()));
    }

    private static function moment(string $value): string
    {
        return '' === $value ? '' : (new \DateTimeImmutable($value))->format('d/m/Y H:i');
    }

    private function format(string $value): string
    {
        $format = WallFormat::tryFrom($value);

        return null === $format ? '' : $this->translator->trans($format->labelKey());
    }

    private function afterClose(string $value): string
    {
        $afterClose = WallAfterClose::tryFrom($value);

        return null === $afterClose ? '' : $this->translator->trans($afterClose->labelKey());
    }

    private function yesNo(bool $value): string
    {
        return $this->translator->trans($value ? 'wallHistoryYesLabel' : 'wallHistoryNoLabel');
    }
}
