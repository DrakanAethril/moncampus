<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallComment;
use App\Entity\WallList;
use App\Enum\WallAfterClose;
use App\Enum\WallCardStatus;
use App\Enum\WallEventType;
use App\Enum\WallFormat;
use App\Enum\WallLabelTone;
use App\Service\JsonRequestPayload;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Every change to a collaborative wall, in one place: the screens and anything else that ever
 * writes a wall call these, so a title is trimmed, a colour checked and a file forgotten the same
 * way whoever asks.
 *
 * It decides nothing about *who*: the controllers ask App\Security\Voter\WallVoter (or, for a
 * visitor, App\Service\Wall\WallAccess) first. Every gesture names who makes it - an account or a
 * visitor, App\Service\Wall\WallActor - because what is written carries its author, and because
 * every one of them leaves a line in the wall's history (App\Service\Wall\WallJournal). And it
 * never flushes - the caller commits, which is also when the wall's revision moves and the
 * browsers watching it are told (App\Controller\Wall\WallControllerTrait::commit()).
 *
 * @phpstan-import-type ChecklistItem from WallCard
 */
final class WallWriter
{
    public const int TITLE_MAX = 255;
    public const int LIST_TITLE_MAX = 120;
    public const int LABEL_MAX = 40;
    public const int TEXT_MAX = 5000;
    public const int LINK_MAX = 2000;
    public const int CHECKLIST_ITEM_MAX = 200;
    public const int CHECKLIST_MAX_ITEMS = 50;
    public const int COMMENT_MAX = 2000;

    /** The list colour that means « none »: stored as null so the default follows the theme. */
    public const string DEFAULT_LIST_COLOR = '#e7edf2';

    /** Where a label's colour picker opens when none was picked yet. */
    public const string DEFAULT_LABEL_COLOR = '#1b6ba8';

    /**
     * The swatches of a list's « Couleur » menu, in the order they are drawn. A free colour from
     * the picker is accepted too - these are only the ones offered by name.
     *
     * @var array<string, string> translation key => hex
     */
    public const array LIST_COLORS = [
        'wallColorGreyLabel' => self::DEFAULT_LIST_COLOR,
        'wallColorBlueLabel' => '#d6e4f1',
        'wallColorSandLabel' => '#f1e6cc',
        'wallColorGreenLabel' => '#d9ebe0',
        'wallColorMauveLabel' => '#e6ddef',
        'wallColorCoralLabel' => '#f5dcd3',
        'wallColorWhiteLabel' => '#ffffff',
    ];

    /** The six colours of « Fond ». Closed, unlike a list's: a wall's ground is one of these or a picture. */
    public const array BACKGROUND_COLORS = ['#dbe7f2', '#f1e6cc', '#d9ebe0', '#e6ddef', '#12344d', '#3d4a55'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WallAccess $access,
        private readonly WallFiles $files,
        private readonly WallJournal $journal,
        private readonly WallSnapshots $snapshots,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * A wall is born with the lists its format calls for - « À faire / En cours / Terminé » for
     * the columns, one « Cartes » for the grid - so that it never opens on nothing.
     */
    public function create(User $owner, string $title, WallFormat $format): Wall
    {
        $title = $this->clean($title, self::TITLE_MAX);
        $wall = new Wall($owner, '' === $title ? $this->translator->trans('wallUntitledName') : $title, $format);
        $this->entityManager->persist($wall);

        foreach ($format->initialListKeys() as $position => $key) {
            $list = new WallList($wall, $this->translator->trans($key), $position);
            $list->setWrittenBy(WallActor::account($owner));
            $this->entityManager->persist($list);
        }
        $this->journal->record($wall, WallActor::account($owner), WallEventType::WallCreated);

        return $wall;
    }

    public function rename(Wall $wall, string $title, WallActor $actor): void
    {
        $before = $wall->getTitle();
        $wall->setTitle($this->required($title, self::TITLE_MAX, 'wallEmptyTitleMessage'));
        $this->journal->change($wall, $actor, WallEventType::WallChanged, 'title', $before, $wall->getTitle());
    }

    /**
     * « Paramètres du mur »: only the settings the call names are written, so that one switch
     * flipped in one browser never rewrites the six others with what that browser last saw.
     */
    public function applySettings(Wall $wall, JsonRequestPayload $settings, WallActor $actor): void
    {
        if ($settings->has('title')) {
            $this->rename($wall, $settings->string('title'), $actor);
        }

        if ($settings->has('format')) {
            $before = $wall->getFormat()->value;
            $wall->setFormat(WallFormat::tryFrom($settings->string('format')) ?? throw new WallRefusal('wallInvalidRequestMessage'));
            $this->journal->change($wall, $actor, WallEventType::WallChanged, 'format', $before, $wall->getFormat()->value);
        }

        if ($settings->has('backgroundImage')) {
            $key = $this->files->claimImage($settings->string('backgroundImage'), $this->uploader($actor));
            $this->changeBackground($wall, $actor, static fn () => $wall->setBackgroundImageKey($key));
        } elseif ($settings->has('backgroundColor')) {
            $color = '' === $settings->string('backgroundColor') ? null : self::color($settings->string('backgroundColor'));
            if (null !== $color && !\in_array($color, self::BACKGROUND_COLORS, true)) {
                throw new WallRefusal('wallInvalidColorMessage');
            }
            $this->changeBackground($wall, $actor, static fn () => $wall->setBackgroundColor($color));
        }

        foreach ([
            'authorsShown' => [$wall->areAuthorsShown(), $wall->setAuthorsShown(...)],
            'labelsShown' => [$wall->areLabelsShown(), $wall->setLabelsShown(...)],
            'countsShown' => [$wall->areCountsShown(), $wall->setCountsShown(...)],
            'moderated' => [$wall->isModerated(), $wall->setModerated(...)],
        ] as $key => [$before, $setter]) {
            if ($settings->has($key)) {
                $setter($settings->bool($key));
                $this->journal->change($wall, $actor, WallEventType::WallChanged, $key, $before, $settings->bool($key));
            }
        }
    }

    /** « Droits »: the whole grid, replaced. A wall that is not public keeps no visitor ticks. */
    public function setRights(Wall $wall, WallRights $rights, WallActor $actor): void
    {
        $before = $wall->getRights()->toArray();
        $wall->setRights($wall->isPublic() ? $rights : $rights->withoutVisitors());
        $this->journal->change($wall, $actor, WallEventType::RightsChanged, 'rights', $before, $wall->getRights()->toArray());
    }

    /**
     * « Dates »: the opening and the closing, each given as a `datetime-local` field writes it or
     * empty, and what becomes of the wall after the closing.
     */
    public function setWindow(Wall $wall, string $opensAt, string $closesAt, string $afterClose, WallActor $actor): void
    {
        $opening = self::moment($opensAt);
        $closing = self::moment($closesAt);
        if (null !== $opening && null !== $closing && $closing <= $opening) {
            throw new WallRefusal('wallWindowOrderMessage');
        }

        $before = self::window($wall);
        $wall->setWindow($opening, $closing, WallAfterClose::tryFrom($afterClose) ?? throw new WallRefusal('wallInvalidRequestMessage'));
        $this->journal->change($wall, $actor, WallEventType::DatesChanged, 'dates', $before, self::window($wall));
    }

    public function lockList(WallList $list, bool $locked, WallActor $actor): void
    {
        $before = $list->isLocked();
        $list->setLocked($locked);
        $this->journal->change($list->getWall(), $actor, WallEventType::ListChanged, 'locked', $before, $locked, $list);
    }

    public function delete(Wall $wall): void
    {
        $this->files->forgetWall($wall);
        $this->entityManager->remove($wall);
    }

    public function addList(Wall $wall, string $title, WallActor $actor): WallList
    {
        $list = new WallList($wall, $this->required($title, self::LIST_TITLE_MAX, 'wallEmptyTitleMessage'), $this->nextListPosition($wall));
        $list->setWrittenBy($actor);
        $this->entityManager->persist($list);
        $this->journal->record($wall, $actor, WallEventType::ListCreated, $list);

        return $list;
    }

    public function renameList(WallList $list, string $title, WallActor $actor): void
    {
        $before = $list->getTitle();
        $list->setTitle($this->required($title, self::LIST_TITLE_MAX, 'wallEmptyTitleMessage'));
        $this->journal->change($list->getWall(), $actor, WallEventType::ListChanged, 'title', $before, $list->getTitle(), $list);
    }

    public function colorList(WallList $list, string $color, WallActor $actor): void
    {
        $before = $list->getColor();
        $color = self::color($color);
        $list->setColor(self::DEFAULT_LIST_COLOR === $color ? null : $color);
        $this->journal->change($list->getWall(), $actor, WallEventType::ListChanged, 'color', $before, $list->getColor(), $list);
    }

    /** The pictures and the files of its cards stay in the bucket: its line may bring it back. */
    public function deleteList(WallList $list, WallActor $actor): void
    {
        $this->journal->record($list->getWall(), $actor, WallEventType::ListDeleted, $list, data: $this->snapshots->ofList($list), fileKeys: WallSnapshots::keysOfList($list));
        $list->getWall()->removeList($list);
        $this->entityManager->remove($list);
    }

    /** A new card goes to the foot of its list, awaiting validation if the wall asks its author for one. */
    public function addCard(WallList $list, WallActor $author, string $title): WallCard
    {
        $card = new WallCard($list, $this->required($title, self::TITLE_MAX, 'wallEmptyTitleMessage'), $author->user);
        $card->setWrittenBy($author);
        $card->setPosition($this->nextCardPosition($list, $card));
        $card->setStatus($this->access->statusOfNewCard($list->getWall(), $author));
        $this->entityManager->persist($card);
        $this->journal->record($list->getWall(), $author, WallEventType::CardCreated, $list, $card, ['list' => $list->getTitle()]);

        return $card;
    }

    /**
     * Writes the fields the call names and no other. A block is removed by naming it empty: an
     * empty text, an empty link, `image: null`.
     */
    public function updateCard(WallCard $card, JsonRequestPayload $fields, WallActor $actor): void
    {
        $before = self::fields($card);
        $fileKeys = ['image' => $card->getImageKey(), 'file' => $card->getFileKey()];

        if ($fields->has('title')) {
            $card->setTitle($this->required($fields->string('title'), self::TITLE_MAX, 'wallEmptyTitleMessage'));
        }

        if ($fields->has('label')) {
            $label = $this->clean($fields->string('label'), self::LABEL_MAX);
            $card->setLabel('' === $label ? null : $label, self::labelShade($fields->string('labelTone')) ?? $card->getLabelShade());
        }

        if ($fields->has('text')) {
            $text = mb_substr(trim($fields->string('text')), 0, self::TEXT_MAX);
            $card->setText('' === $text ? null : $text);
        }

        if ($fields->has('linkUrl')) {
            $url = trim($fields->string('linkUrl'));
            if ('' === $url) {
                $card->setLink(null);
            } else {
                $url = self::url($url);
                $title = $this->clean($fields->string('linkTitle'), self::TITLE_MAX);
                $card->setLink($url, '' === $title ? (string) parse_url($url, \PHP_URL_HOST) : $title);
            }
        }

        if ($fields->has('image')) {
            $token = $fields->string('image');
            $key = '' === $token ? null : $this->files->claimImage($token, $this->uploader($actor));
            $card->setImageKey($key);
        }

        if ($fields->has('file')) {
            $token = $fields->string('file');
            $file = '' === $token ? null : $this->files->claimFile($token, $this->uploader($actor));
            $card->setFile($file['key'] ?? null, $file['name'] ?? null, $file['size'] ?? null);
        }

        foreach (self::fields($card) as $field => $after) {
            $this->journal->change($card->getWall(), $actor, WallEventType::CardChanged, $field, $before[$field], $after, card: $card, fileKeys: isset($fileKeys[$field]) ? [$fileKeys[$field]] : []);
        }
    }

    /**
     * Puts a card in a list of its own wall, before the card named or at the foot. The neighbour
     * is named rather than a rank given: a participant does not see the cards awaiting validation,
     * so the rank they count is not the rank the list holds.
     */
    public function moveCard(WallCard $card, WallList $target, ?WallCard $before, WallActor $actor): void
    {
        if ($target->getWall() !== $card->getWall() || (null !== $before && ($before->getList() !== $target || $before === $card))) {
            throw new WallRefusal('wallInvalidRequestMessage');
        }

        $source = $card->getList();
        $rank = $card->getPosition();
        $card->setList($target);
        $this->place($target, $card, $before);
        if ($source !== $target) {
            $this->renumber($source);
        }
        $this->journalMove($card, $source, $rank, $actor);
    }

    /** The line of a move within the wall: the list it left and the one it joined, or its rank. */
    public function journalMove(WallCard $card, WallList $source, int $rank, WallActor $actor): void
    {
        $target = $card->getList();
        if ($source === $target) {
            $this->journal->change($card->getWall(), $actor, WallEventType::CardMoved, 'position', $rank, $card->getPosition(), card: $card);

            return;
        }
        $this->journal->change(
            $card->getWall(),
            $actor,
            WallEventType::CardMoved,
            'list',
            ['id' => $source->getId(), 'title' => $source->getTitle()],
            ['id' => $target->getId(), 'title' => $target->getTitle()],
            card: $card,
        );
    }

    /** Its picture and its file stay in the bucket: its line may bring it back with them. */
    public function deleteCard(WallCard $card, WallActor $actor): void
    {
        $this->remove($card, $actor, WallEventType::CardDeleted);
    }

    /** « Refuser » a card awaiting validation. */
    public function reject(WallCard $card, WallActor $actor): void
    {
        $this->remove($card, $actor, WallEventType::CardRejected);
    }

    private function remove(WallCard $card, WallActor $actor, WallEventType $type): void
    {
        $this->journal->record($card->getWall(), $actor, $type, card: $card, data: $this->snapshots->ofCard($card), fileKeys: WallSnapshots::keysOfCard($card));
        $list = $card->getList();
        $list->removeCard($card);
        $this->entityManager->remove($card);
        $this->renumber($list);
    }

    public function approve(WallCard $card, WallActor $actor): void
    {
        if (!$card->isPending()) {
            return;
        }
        $card->setStatus(WallCardStatus::Published);
        $this->journal->record($card->getWall(), $actor, WallEventType::CardApproved, card: $card);
    }

    public function addChecklistItem(WallCard $card, string $text, WallActor $actor): void
    {
        $items = $card->getChecklist();
        if (\count($items) >= self::CHECKLIST_MAX_ITEMS) {
            throw new WallRefusal('wallChecklistFullMessage');
        }

        $item = ['id' => bin2hex(random_bytes(4)), 'text' => $this->required($text, self::CHECKLIST_ITEM_MAX, 'wallEmptyTitleMessage'), 'done' => false];
        $card->setChecklist([...$items, $item]);
        $this->journal->record($card->getWall(), $actor, WallEventType::CardItemAdded, card: $card, data: ['item' => $item['text']]);
    }

    /** An item somebody else has just removed is simply not there any more: nothing to refuse. */
    public function toggleChecklistItem(WallCard $card, string $itemId, WallActor $actor): void
    {
        $item = self::item($card, $itemId);
        if (null === $item) {
            return;
        }

        $card->setChecklist(array_map(
            static fn (array $item): array => $item['id'] === $itemId ? ['id' => $item['id'], 'text' => $item['text'], 'done' => !$item['done']] : $item,
            $card->getChecklist(),
        ));
        $this->journal->change(
            $card->getWall(),
            $actor,
            WallEventType::CardTicked,
            'check:'.$itemId,
            ['text' => $item['text'], 'done' => $item['done']],
            ['text' => $item['text'], 'done' => !$item['done']],
            card: $card,
        );
    }

    public function removeChecklistItem(WallCard $card, string $itemId, WallActor $actor): void
    {
        $item = self::item($card, $itemId);
        if (null === $item) {
            return;
        }

        $this->journal->record($card->getWall(), $actor, WallEventType::CardItemRemoved, card: $card, data: ['item' => $item['text']]);
        $card->setChecklist(array_filter($card->getChecklist(), static fn (array $item): bool => $item['id'] !== $itemId));
    }

    public function comment(WallCard $card, WallActor $author, string $text): WallComment
    {
        $text = mb_substr(trim($text), 0, self::COMMENT_MAX);
        if ('' === $text) {
            throw new WallRefusal('wallEmptyCommentMessage');
        }

        $comment = new WallComment($card, $author->user, $text);
        $comment->setWrittenBy($author);
        $this->entityManager->persist($comment);
        $this->journal->record($card->getWall(), $author, WallEventType::CommentAdded, card: $card, data: ['text' => $text]);

        return $comment;
    }

    public function deleteComment(WallComment $comment, WallActor $actor): void
    {
        $this->journal->record($comment->getCard()->getWall(), $actor, WallEventType::CommentDeleted, card: $comment->getCard(), data: ['text' => $comment->getText(), 'author' => $comment->getAuthorName()]);
        $comment->getCard()->getComments()->removeElement($comment);
        $this->entityManager->remove($comment);
    }

    /** Inserts the card before its neighbour (or last) and rewrites the list's ranks 0..n. */
    public function place(WallList $list, WallCard $card, ?WallCard $before = null): void
    {
        $ordered = [];
        foreach ($this->sorted($list) as $other) {
            if ($other === $card) {
                continue;
            }
            if ($other === $before) {
                $ordered[] = $card;
            }
            $ordered[] = $other;
        }
        if (null === $before) {
            $ordered[] = $card;
        }

        foreach ($ordered as $position => $each) {
            $each->setPosition($position);
        }
    }

    public function renumber(WallList $list): void
    {
        foreach ($this->sorted($list) as $position => $card) {
            $card->setPosition($position);
        }
    }

    public function nextListPosition(Wall $wall): int
    {
        $last = -1;
        foreach ($wall->getLists() as $list) {
            $last = max($last, $list->getPosition());
        }

        return $last + 1;
    }

    /** A colour as the picker and the swatches send it: `#rrggbb`, lowercased. */
    public static function color(string $value): string
    {
        $value = mb_strtolower(trim($value));
        if (1 !== preg_match('/\A#[0-9a-f]{6}\z/', $value)) {
            throw new WallRefusal('wallInvalidColorMessage');
        }

        return $value;
    }

    /** A label's colour: one of the six tones by name, any other as the picker sends it, null when none is named. */
    private static function labelShade(string $value): ?string
    {
        return '' === $value ? null : WallLabelTone::tryFrom($value)->value ?? self::color($value);
    }

    /**
     * A link somebody typed: `ovhcloud.com/fr/vps` is what people write, so a missing scheme is
     * https. Anything that is then not a plain web address - `javascript:`, a file path - is refused.
     */
    public static function url(string $value): string
    {
        $url = 1 === preg_match('#\A[a-z][a-z0-9+.-]*:#i', $value) ? $value : 'https://'.$value;
        $scheme = mb_strtolower((string) parse_url($url, \PHP_URL_SCHEME));

        if (mb_strlen($url) > self::LINK_MAX || !\in_array($scheme, ['http', 'https'], true) || false === filter_var($url, \FILTER_VALIDATE_URL)) {
            throw new WallRefusal('wallInvalidLinkMessage');
        }

        return $url;
    }

    /**
     * What a card says, field by field as its history tells them.
     *
     * @return array{title: string, label: ?array{text: string, tone: ?string}, text: ?string, link: ?array{url: string, title: ?string}, image: ?string, file: ?array{key: string, name: ?string, size: ?int}}
     */
    private static function fields(WallCard $card): array
    {
        return [
            'title' => $card->getTitle(),
            'label' => null === $card->getLabel() ? null : ['text' => $card->getLabel(), 'tone' => $card->getLabelShade()],
            'text' => $card->getText(),
            'link' => null === $card->getLinkUrl() ? null : ['url' => $card->getLinkUrl(), 'title' => $card->getLinkTitle()],
            'image' => $card->getImageKey(),
            'file' => null === $card->getFileKey() ? null : ['key' => $card->getFileKey(), 'name' => $card->getFileName(), 'size' => $card->getFileSize()],
        ];
    }

    /** @return array{opensAt: ?string, closesAt: ?string, afterClose: string} */
    private static function window(Wall $wall): array
    {
        return [
            'opensAt' => $wall->getOpensAt()?->format('Y-m-d H:i'),
            'closesAt' => $wall->getClosesAt()?->format('Y-m-d H:i'),
            'afterClose' => $wall->getAfterClose()->value,
        ];
    }

    /** @return ChecklistItem|null */
    private static function item(WallCard $card, string $itemId): ?array
    {
        return array_find($card->getChecklist(), static fn (array $item): bool => $item['id'] === $itemId);
    }

    /** The picture that was there is kept: the history names it, and shows it. */
    private function changeBackground(Wall $wall, WallActor $actor, \Closure $write): void
    {
        $read = static fn (): array => ['color' => $wall->getBackgroundColor(), 'image' => $wall->getBackgroundImageKey()];
        $before = $read();
        $write();
        $this->journal->change($wall, $actor, WallEventType::WallChanged, 'background', $before, $read(), fileKeys: null === $before['image'] ? [] : [$before['image']]);
    }

    private static function moment(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);
        if ('' === $value) {
            return null;
        }

        $moment = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        // A four-digit year typed digit by digit passes through « 0002 »: not a date anybody means.
        if (false === $moment || $moment->format('Y-m-d\TH:i') !== $value || (int) $moment->format('Y') < 2000) {
            throw new WallRefusal('wallInvalidDateMessage');
        }

        return $moment;
    }

    private function nextCardPosition(WallList $list, WallCard $card): int
    {
        $last = -1;
        foreach ($list->getCards() as $other) {
            if ($other !== $card) {
                $last = max($last, $other->getPosition());
            }
        }

        return $last + 1;
    }

    /** @return list<WallCard> */
    private function sorted(WallList $list): array
    {
        $cards = $list->getCards()->toArray();
        usort($cards, static fn (WallCard $a, WallCard $b): int => [$a->getPosition(), $a->getId() ?? \PHP_INT_MAX] <=> [$b->getPosition(), $b->getId() ?? \PHP_INT_MAX]);

        return $cards;
    }

    /**
     * The account a file is staged by: a visitor has none, and so attaches nothing - opening the
     * bucket to anonymous uploads is not a consequence to take in passing (§2.3 of the design).
     */
    private function uploader(WallActor $actor): User
    {
        return $actor->user ?? throw new WallRefusal('wallGuestNoFileMessage');
    }

    private function clean(string $value, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, $max);
    }

    private function required(string $value, int $max, string $refusalKey): string
    {
        $value = $this->clean($value, $max);

        return '' === $value ? throw new WallRefusal($refusalKey) : $value;
    }
}
