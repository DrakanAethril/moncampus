<?php

declare(strict_types=1);

namespace App\Controller\OnlyOffice;

use App\Repository\OfficeFileRepository;
use App\Service\CollaborativeDocument\CollaborativeDocumentLive;
use App\Service\OnlyOffice\InvalidOnlyOfficeToken;
use App\Service\OnlyOffice\OfficeFileSaver;
use App\Service\OnlyOffice\OnlyOfficeCallback;
use App\Service\OnlyOffice\OnlyOfficeJwt;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * OnlyOffice's callback (design/validated/collaborative-office-documents.md §4.4): who is in a file,
 * and the file handed back - App\Service\OnlyOffice\OfficeFileSaver does the work.
 *
 * Outside every Symfony firewall, authenticated by the JWT of the body or of the header; an unsigned
 * or badly signed callback is refused. **No `#[RequiresFeature]`** (named in FeatureCoverageTest's
 * exemptions): switching the feature off must not lose a save. Nothing here reads a right or a date
 * either, for the same reason. Answered only on the local address: the school's reverse proxy refuses
 * `/office/*` on the web one.
 */
class OnlyOfficeCallbackController extends AbstractController
{
    public function __construct(
        private readonly OfficeFileRepository $files,
        private readonly OnlyOfficeJwt $jwt,
        private readonly OfficeFileSaver $saver,
        private readonly CollaborativeDocumentLive $live,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route(path: '/office/callback/{id}', name: 'app_office_callback', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function callback(int $id, Request $request): JsonResponse
    {
        try {
            $callback = OnlyOfficeCallback::fromArray($this->jwt->verifiedBody($request));
        } catch (InvalidOnlyOfficeToken|\InvalidArgumentException $exception) {
            $this->logger->warning('An OnlyOffice callback was refused: '.$exception->getMessage(), ['officeFile' => $id]);

            return new JsonResponse(['error' => 1], JsonResponse::HTTP_FORBIDDEN);
        }

        $file = $this->files->find($id);
        // The key names its file: a callback for one file on another's address is not one of ours.
        if (null === $file || !str_starts_with($callback->key, $file->getToken().'-')) {
            $this->logger->warning('An OnlyOffice callback named a file Formatool does not know.', ['officeFile' => $id, 'key' => $callback->key]);

            return new JsonResponse(['error' => 1], JsonResponse::HTTP_NOT_FOUND);
        }

        $error = $this->saver->handle($file, $callback);
        if (0 === $error) {
            $this->live->fileChanged($file);
        }

        return new JsonResponse(['error' => $error]);
    }
}
