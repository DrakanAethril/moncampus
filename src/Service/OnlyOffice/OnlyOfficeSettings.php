<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

/**
 * The four values that tie Formatool to its OnlyOffice server
 * (design/validated/collaborative-office-documents.md §4.1, §12.2):
 *
 * - ONLYOFFICE_PUBLIC_URL - the web address, the browsers' and only theirs;
 * - ONLYOFFICE_INTERNAL_URL - the local address, Formatool's for its commands and downloads;
 * - ONLYOFFICE_CALLBACK_BASE_URL - Formatool as the `office` VM reaches it, for the file and the
 *   callback routes;
 * - ONLYOFFICE_JWT_SECRET - the secret both sides sign with.
 *
 * **A blank value is not silent**: the screens say « Serveur bureautique non configuré » and
 * app:office-services:check exits in error.
 */
final class OnlyOfficeSettings
{
    private readonly string $publicUrl;
    private readonly string $internalUrl;
    private readonly string $callbackBaseUrl;

    public function __construct(
        string $onlyofficePublicUrl,
        string $onlyofficeInternalUrl,
        string $onlyofficeCallbackBaseUrl,
        #[\SensitiveParameter]
        private readonly string $onlyofficeJwtSecret,
    ) {
        $this->publicUrl = rtrim(trim($onlyofficePublicUrl), '/');
        $this->internalUrl = rtrim(trim($onlyofficeInternalUrl), '/');
        $this->callbackBaseUrl = rtrim(trim($onlyofficeCallbackBaseUrl), '/');
    }

    public function isConfigured(): bool
    {
        return [] === $this->missing();
    }

    /** @return list<string> the variables left blank */
    public function missing(): array
    {
        return array_keys(array_filter([
            'ONLYOFFICE_PUBLIC_URL' => '' === $this->publicUrl,
            'ONLYOFFICE_INTERNAL_URL' => '' === $this->internalUrl,
            'ONLYOFFICE_CALLBACK_BASE_URL' => '' === $this->callbackBaseUrl,
            'ONLYOFFICE_JWT_SECRET' => '' === trim($this->onlyofficeJwtSecret),
        ]));
    }

    public function publicUrl(): string
    {
        return $this->publicUrl;
    }

    public function internalUrl(): string
    {
        return $this->internalUrl;
    }

    public function callbackBaseUrl(): string
    {
        return $this->callbackBaseUrl;
    }

    public function jwtSecret(): string
    {
        return $this->onlyofficeJwtSecret;
    }

    /** The editor's script, loaded by the browser from the web address - never through AssetMapper. */
    public function apiScriptUrl(): string
    {
        return $this->publicUrl.'/web-apps/apps/api/documents/api.js';
    }
}
