<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

/**
 * The typed reading of a callback OnlyOffice sends (design/validated/collaborative-office-documents.md
 * §4.4), keeping only the keys Formatool reads.
 *
 * | status | meaning |
 * |--------|---------|
 * | 1      | somebody connected or disconnected |
 * | 2      | everybody left, the file is ready (`url`) |
 * | 3 / 7  | the save / the forced save failed |
 * | 4      | closed without a change |
 * | 6      | a forced save (`url`) - the session goes on |
 */
final readonly class OnlyOfficeCallback
{
    public const int EDITING = 1;
    public const int READY_FOR_SAVING = 2;
    public const int SAVE_ERROR = 3;
    public const int CLOSED_UNCHANGED = 4;
    public const int FORCE_SAVED = 6;
    public const int FORCE_SAVE_ERROR = 7;

    /**
     * @param list<int>        $users   who is in the file now
     * @param array<int, int>  $authors who changed what since the last save: user id => changes
     */
    public function __construct(
        public int $status,
        public string $key,
        public ?string $url,
        public array $users,
        public array $authors,
    ) {
    }

    /** @param array<string, mixed> $body the verified body */
    public static function fromArray(array $body): self
    {
        $status = $body['status'] ?? null;
        $key = $body['key'] ?? null;
        if (!\is_int($status) || !\is_string($key) || '' === $key) {
            throw new \InvalidArgumentException('A callback needs a status and a key.');
        }

        $url = $body['url'] ?? null;

        $users = [];
        $rawUsers = $body['users'] ?? [];
        if (\is_array($rawUsers)) {
            foreach ($rawUsers as $user) {
                if ((\is_string($user) || \is_int($user)) && ctype_digit((string) $user)) {
                    $users[] = (int) $user;
                }
            }
        }

        $authors = [];
        $history = $body['history'] ?? null;
        $changes = \is_array($history) ? ($history['changes'] ?? null) : null;
        if (\is_array($changes)) {
            foreach ($changes as $change) {
                $user = \is_array($change) ? ($change['user'] ?? null) : null;
                $id = \is_array($user) ? ($user['id'] ?? null) : null;
                if ((\is_string($id) || \is_int($id)) && ctype_digit((string) $id) && (int) $id > 0) {
                    $authors[(int) $id] = ($authors[(int) $id] ?? 0) + 1;
                }
            }
        }

        return new self($status, $key, \is_string($url) && '' !== $url ? $url : null, array_values(array_unique($users)), $authors);
    }

    public function carriesFile(): bool
    {
        return \in_array($this->status, [self::READY_FOR_SAVING, self::FORCE_SAVED], true) && null !== $this->url;
    }
}
