<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

use App\Entity\OfficeFile;
use App\Enum\OfficeFileType;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * OnlyOffice's own conversion service, by the local address, for the two things asked of it
 * (design/validated/collaborative-office-documents.md §9): the PDF export of a share's copies, and
 * the LibreOffice or older Office model a document starts from. Formatool never converts an Office file itself -
 * what OnlyOffice shows is what the PDF shows.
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
        return $this->convert([
            'filetype' => $file->getType()->extension(),
            // The conversion's own cache key: one per stored version.
            'key' => 'pdf-'.substr(hash('sha256', $file->getStorageKey()), 0, 40),
            'outputtype' => 'pdf',
            'title' => OnlyOfficeConfigBuilder::filename($title, $file),
            'url' => $this->storage->fetchUrl($file),
        ]);
    }

    /**
     * A model in the format its type is edited in.
     *
     * @param string $storageKey the model's object, in the uploads bucket
     *
     * @return string the .docx's, .xlsx's or .pptx's bytes
     */
    public function modelTo(OfficeFileType $type, string $storageKey, string $extension): string
    {
        return $this->convert([
            'filetype' => $extension,
            // Never the same twice: OnlyOffice answers a known key from its cache, and a library file
            // may have been replaced since.
            'key' => 'model-'.bin2hex(random_bytes(20)),
            'outputtype' => $type->extension(),
            'title' => 'model.'.$extension,
            'url' => $this->storage->modelFetchUrl($storageKey),
        ]);
    }

    /** @param array{filetype: string, key: string, outputtype: string, title: string, url: string} $request */
    private function convert(array $request): string
    {
        if (!$this->settings->isConfigured()) {
            throw new OnlyOfficeUnavailable('OnlyOffice is not configured.');
        }

        $request = ['async' => false] + $request;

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
