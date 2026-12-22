<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

use App\Entity\OfficeFile;
use App\Enum\OfficeFileType;
use App\Service\FileUploadService;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The bytes of the collaborative documents (design/validated/collaborative-office-documents.md §3,
 * §5), on the model of App\Service\TeacherDossier\TeacherDossierFiles.
 *
 * **Nothing here ever hands out the CDN address**: these are pupils' writings. OnlyOffice fetches a
 * file through a route of Formatool's local address (App\Controller\OnlyOffice\OnlyOfficeFileController)
 * signed for a few minutes by this class; a person downloads one through an S3 address signed for a
 * few minutes too. `file_url()` must never be called on one of these keys.
 *
 * Keys are `collaborative-documents/{file token}/{32 hex}.{ext}`: a new name at every version, so a
 * version once written is never rewritten.
 */
final class OfficeFileStorage
{
    public const string PREFIX = 'collaborative-documents/';

    // How long OnlyOffice has to fetch a file it was told to open.
    private const int FETCH_LIFETIME = 600;

    public function __construct(
        private readonly FileUploadService $files,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly OnlyOfficeSettings $settings,
    ) {
    }

    /**
     * Writes bytes as a new version of a file, through the antivirus like any upload.
     *
     * @return non-empty-string the storage key
     */
    public function write(string $token, OfficeFileType $type, string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'office-');
        if (false === $path || false === file_put_contents($path, $bytes)) {
            throw new \RuntimeException('Could not stage an office file for storage.');
        }

        try {
            // test: true - the bytes did not arrive through PHP's upload handling.
            $upload = new UploadedFile($path, 'document.'.$type->extension(), $type->mimeType(), null, true);

            return $this->files->upload(self::PREFIX.$token.'/', bin2hex(random_bytes(16)).'.'.$type->extension(), $upload);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /** @return non-empty-string the new key */
    public function copy(string $sourceKey, string $token, OfficeFileType $type): string
    {
        $key = self::PREFIX.$token.'/'.bin2hex(random_bytes(16)).'.'.$type->extension();
        $this->files->copy($sourceKey, $key);

        return $key;
    }

    public function read(string $key): string
    {
        return $this->files->read($key);
    }

    /** Hands an object to the deferred purge. */
    public function forget(string $key): void
    {
        $this->files->delete($key);
    }

    /** A short-lived address that saves this version under a readable name. */
    public function downloadUrl(string $key, string $filename): string
    {
        return $this->files->attachmentUrl($key, $filename);
    }

    /**
     * The address OnlyOffice fetches the file's current version from: Formatool as the `office` VM
     * sees it (ONLYOFFICE_CALLBACK_BASE_URL), signed for a few minutes with the shared secret.
     *
     * Signed by hand over the path rather than with Symfony's UriSigner over the whole URL: the
     * scheme and host Formatool reconstructs behind its proxies need not be the ones OnlyOffice used.
     */
    public function fetchUrl(OfficeFile $file, ?int $now = null): string
    {
        $expires = ($now ?? time()) + self::FETCH_LIFETIME;

        return $this->settings->callbackBaseUrl().$this->urlGenerator->generate('app_office_file', [
            'id' => (int) $file->getId(),
            'expires' => $expires,
            'signature' => $this->fetchSignature($file, $expires),
        ]);
    }

    public function isFetchSignatureValid(OfficeFile $file, int $expires, string $signature, ?int $now = null): bool
    {
        return '' !== trim($this->settings->jwtSecret())
            && $expires >= ($now ?? time())
            && hash_equals($this->fetchSignature($file, $expires), $signature);
    }

    /**
     * The address OnlyOffice fetches a **model** from while it converts it: an object that is not one
     * of ours - a file of the teacher's library, or one just staged - read where it already is rather
     * than copied for the occasion. The signature covers the key: no other object can be asked for.
     */
    public function modelFetchUrl(string $storageKey, ?int $now = null): string
    {
        $expires = ($now ?? time()) + self::FETCH_LIFETIME;

        return $this->settings->callbackBaseUrl().$this->urlGenerator->generate('app_office_model', [
            'key' => $storageKey,
            'expires' => $expires,
            'signature' => $this->modelSignature($storageKey, $expires),
        ]);
    }

    public function isModelSignatureValid(string $storageKey, int $expires, string $signature, ?int $now = null): bool
    {
        return '' !== trim($this->settings->jwtSecret())
            && $expires >= ($now ?? time())
            && hash_equals($this->modelSignature($storageKey, $expires), $signature);
    }

    public function callbackUrl(OfficeFile $file): string
    {
        return $this->settings->callbackBaseUrl().$this->urlGenerator->generate('app_office_callback', ['id' => (int) $file->getId()]);
    }

    private function fetchSignature(OfficeFile $file, int $expires): string
    {
        return hash_hmac('sha256', \sprintf('office-file|%d|%s|%d', (int) $file->getId(), $file->getToken(), $expires), $this->settings->jwtSecret());
    }

    private function modelSignature(string $storageKey, int $expires): string
    {
        return hash_hmac('sha256', \sprintf('office-model|%s|%d', $storageKey, $expires), $this->settings->jwtSecret());
    }
}
