<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

use App\Entity\OfficeFile;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * A file as PDF, converted by OnlyOffice's own conversion service, by the local address: the export
 * of a share's copies (design/validated/collaborative-office-documents.md §9). Formatool never
 * converts an Office file itself - what OnlyOffice shows is what the PDF shows.
 */
final class OnlyOfficeConverter
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly OnlyOfficeSettings $settings,
        private readonly OnlyOfficeJwt $jwt,
        private readonly OnlyOfficeUrls $urls,
        private readonly OfficeFileStorage $storage,
    ) {
    }

    /** @return string the PDF's bytes */
    public function toPdf(OfficeFile $file, string $title): string
    {
        if (!$this->settings->isConfigured()) {
            throw new OnlyOfficeUnavailable('OnlyOffice is not configured.');
        }

        $request = [
            'async' => false,
            'filetype' => $file->getType()->extension(),
            // The conversion's own cache key: one per stored version.
            'key' => 'pdf-'.substr(hash('sha256', $file->getStorageKey()), 0, 40),
            'outputtype' => 'pdf',
            'title' => OnlyOfficeConfigBuilder::filename($title, $file),
            'url' => $this->storage->fetchUrl($file),
        ];

        try {
            $answer = $this->httpClient->request('POST', $this->settings->internalUrl().'/converter', [
                'json' => $request + ['token' => $this->jwt->sign($request)],
                'headers' => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$this->jwt->sign(['payload' => $request])],
                'timeout' => 120,
            ])->toArray(false);
        } catch (\Throwable $exception) {
            throw new OnlyOfficeUnavailable('OnlyOffice did not answer its conversion service.', 0, $exception);
        }

        $fileUrl = $answer['fileUrl'] ?? null;
        if (true !== ($answer['endConvert'] ?? null) || !\is_string($fileUrl)) {
            $error = $answer['error'] ?? null;
            throw new OnlyOfficeUnavailable(\sprintf('OnlyOffice could not convert the file (error %s).', \is_scalar($error) ? (string) $error : '?'));
        }

        try {
            return $this->httpClient->request('GET', $this->urls->internalize($fileUrl), ['timeout' => 120])->getContent();
        } catch (\Throwable $exception) {
            throw new OnlyOfficeUnavailable('The converted file could not be fetched from OnlyOffice.', 0, $exception);
        }
    }
}
