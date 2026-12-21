<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

use App\Entity\OfficeFile;
use App\Entity\User;
use App\Enum\OfficeEditorMode;

/**
 * The configuration an editor opens with (design/validated/collaborative-office-documents.md §4.2):
 * which file, which key, who, with which rights - **signed**, so that OnlyOffice refuses anything
 * Formatool did not hand out. Built again at every opening, never cached: the dates of a share are
 * permissions, and the key moves.
 *
 * OnlyOffice's plugin manager is hidden (`customization.plugins: false`): it would open on the
 * editor's online catalogue, and no outside service is used (§13).
 */
final class OnlyOfficeConfigBuilder
{
    public function __construct(
        private readonly OnlyOfficeJwt $jwt,
        private readonly OfficeFileStorage $storage,
    ) {
    }

    /**
     * @param bool $canReview whether this person may switch the review mode (« suivi des
     *                        modifications ») on: the share's author, the document's writers
     *
     * @return array<string, mixed>
     */
    public function build(OfficeFile $file, string $title, OfficeEditorMode $mode, User $user, bool $canReview = false, bool $canDownload = true): array
    {
        $editing = OfficeEditorMode::Edit === $mode;

        $config = [
            'document' => [
                'fileType' => $file->getType()->extension(),
                'key' => $file->getEditingKey(),
                'title' => self::filename($title, $file),
                'url' => $this->storage->fetchUrl($file),
                'permissions' => [
                    'edit' => $editing,
                    'comment' => $editing,
                    'review' => $editing && $canReview,
                    'chat' => $editing,
                    'download' => $canDownload,
                    'print' => true,
                    'copy' => true,
                ],
            ],
            'documentType' => $file->getType()->value,
            'editorConfig' => [
                'mode' => $mode->value,
                'lang' => 'fr',
                'region' => 'fr-FR',
                'user' => [
                    'id' => (string) $user->getId(),
                    'name' => self::shortName($user),
                ],
                'coEditing' => ['mode' => 'fast', 'change' => false],
                'customization' => [
                    'forcesave' => true,
                    'plugins' => false,
                    'autosave' => true,
                    'comments' => true,
                    'compactHeader' => false,
                    'hideRightMenu' => false,
                ],
            ],
        ];

        // A reader never saves: OnlyOffice is given nowhere to send a file.
        if ($editing) {
            $config['editorConfig']['callbackUrl'] = $this->storage->callbackUrl($file);
        }

        $config['token'] = $this->jwt->sign($config);

        return $config;
    }

    /** « Prénom N. », the name the other editors read beside the cursor. */
    public static function shortName(User $user): string
    {
        $first = trim((string) $user->getFirstname());
        $last = trim((string) $user->getLastname());

        if ('' === $first && '' === $last) {
            return $user->getUsername();
        }

        return trim($first.('' === $last ? '' : ' '.mb_strtoupper(mb_substr($last, 0, 1)).'.'));
    }

    public static function filename(string $title, OfficeFile $file): string
    {
        $base = trim(preg_replace('/[\\\\\/:*?"<>|]+/u', ' ', $title) ?? '');

        return ('' === $base ? 'document' : $base).'.'.$file->getType()->extension();
    }
}
