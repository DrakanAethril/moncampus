<?php

declare(strict_types=1);

namespace App\Controller\OnlyOffice;

use App\Repository\OfficeFileRepository;
use App\Service\OnlyOffice\OfficeFileStorage;
use App\Service\QueryValue;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Where OnlyOffice fetches the file it was told to open, or the model it was told to convert
 * (design/validated/collaborative-office-documents.md §4.1, §9, §12.3), read from the bucket on the
 * way. The `office` VM never reaches S3 nor the Internet - these routes are what lets the firewall
 * shut both.
 *
 * Outside every Symfony firewall (`office` in security.yaml): the caller is OnlyOffice, which has no
 * session. What authenticates it is the signature of the address, made for a few minutes with the
 * shared secret (OfficeFileStorage::fetchUrl()). **No `#[RequiresFeature]`**: switching the feature
 * off must not stop a session under way from loading. The school's reverse proxy refuses `/office/*`
 * on the web address; only the local one answers.
 */
class OnlyOfficeFileController extends AbstractController
{
    public function __construct(
        private readonly OfficeFileRepository $files,
        private readonly OfficeFileStorage $storage,
    ) {
    }

    #[Route(path: '/office/files/{id}', name: 'app_office_file', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function fetch(int $id, Request $request): Response
    {
        $file = $this->files->find($id);
        $expires = QueryValue::int($request, 'expires', 0);
        $signature = QueryValue::string($request, 'signature');

        if (null === $file || !$this->storage->isFetchSignatureValid($file, $expires, $signature)) {
            throw $this->createNotFoundException();
        }

        return new Response($this->storage->read($file->getStorageKey()), Response::HTTP_OK, [
            'Content-Type' => $file->getType()->mimeType(),
            'Content-Disposition' => 'attachment; filename="document.'.$file->getType()->extension().'"',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** A model being converted (OfficeFileStorage::modelFetchUrl()): any object, but the signed one only. */
    #[Route(path: '/office/files/model', name: 'app_office_model', methods: ['GET'])]
    public function model(Request $request): Response
    {
        $key = QueryValue::string($request, 'key');
        if ('' === $key || !$this->storage->isModelSignatureValid($key, QueryValue::int($request, 'expires', 0), QueryValue::string($request, 'signature'))) {
            throw $this->createNotFoundException();
        }

        return new Response($this->storage->read($key), Response::HTTP_OK, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="model"',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
