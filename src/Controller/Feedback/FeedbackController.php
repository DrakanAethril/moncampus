<?php

declare(strict_types=1);

namespace App\Controller\Feedback;

use App\Attribute\RequiresFeature;
use App\Entity\Feedback;
use App\Entity\FeedbackAnswer;
use App\Entity\User;
use App\Enum\Feature;
use App\Repository\FeedbackRepository;
use App\Repository\FeedbackResponseRepository;
use App\Repository\UserRepository;
use App\Security\Voter\FeedbackVoter;
use App\Service\Feedback\FeedbackCsvExporter;
use App\Service\Feedback\FeedbackFilename;
use App\Service\Feedback\FeedbackLiveNotifier;
use App\Service\Feedback\FeedbackPdfFonts;
use App\Service\Feedback\FeedbackPublicAddress;
use App\Service\Feedback\FeedbackResults;
use App\Service\Feedback\FeedbackWriter;
use App\Service\GotenbergClient;
use App\Service\GotenbergPageSetup;
use App\Service\GotenbergUnavailableException;
use App\Service\QueryValue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * One feedback once it exists (design/validated/feedback.md §7): « Résultats » and « Partage » - the
 * address, the QR code, the poster, the projected screen, the dates - which the colleagues it is
 * shared with open like its author. Naming those colleagues and deleting it are the author's alone.
 * « Contenu » is ListController's editor.
 *
 * Below FeedbackResults::MIN_RESPONSES answers, the results show how many there are and the two
 * exports do not exist.
 */
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::Feedback)]
#[Route(requirements: ['id' => '\d+', 'answerId' => '\d+'])]
class FeedbackController extends AbstractController
{
    use FeedbackControllerTrait;

    /** What « Prolonger » offers, in hours. */
    private const array EXTENSIONS = [1, 24, 168];

    /** Who it may be shared with: whoever may have feedbacks of their own. */
    private const array COLLEAGUE_ROLES = ['ROLE_TEACHER', 'ROLE_STAFF', 'ROLE_STAFF-LEAD', 'ROLE_ADMIN'];

    public function __construct(
        private readonly FeedbackRepository $feedbacks,
        private readonly FeedbackResponseRepository $responses,
        private readonly FeedbackResults $results,
        private readonly FeedbackWriter $writer,
        private readonly FeedbackPublicAddress $address,
        private readonly FeedbackLiveNotifier $notifier,
        private readonly FeedbackPdfFonts $fonts,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route(path: '/feedbacks/{id}', name: 'app_feedback_show', methods: ['GET'])]
    public function show(int $id, Request $request, HubInterface $hub, Authorization $mercureAuthorization): Response
    {
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::VIEW);
        $live = $this->grantLiveSubscription($request, $mercureAuthorization, $this->notifier, $feedback);

        return $this->render('feedback/results.html.twig', $this->reading($feedback) + [
            'mercurePublicUrl' => $live ? $hub->getPublicUrl() : '',
            'topic' => $this->notifier->topic($feedback),
        ]);
    }

    /** The results as they are now, for the page the hub has just told. */
    #[Route(path: '/feedbacks/{id}/results', name: 'app_feedback_results', methods: ['GET'])]
    public function results(int $id): Response
    {
        return $this->render('feedback/_results.html.twig', $this->reading($this->findFeedback($id, $this->feedbacks, FeedbackVoter::VIEW)));
    }

    #[Route(path: '/feedbacks/{id}/share', name: 'app_feedback_share', methods: ['GET'])]
    public function share(int $id): Response
    {
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::EDIT);

        return $this->render('feedback/share.html.twig', [
            'feedback' => $feedback,
            'status' => $feedback->statusAt(new \DateTimeImmutable()),
            'responses' => $this->responses->countFor($feedback),
            'url' => $this->address->url($feedback),
            'label' => $this->address->label($feedback),
            'joinLabel' => $this->address->joinLabel(),
            'qrSvg' => $this->address->qrSvg($feedback),
            'extensions' => self::EXTENSIONS,
        ]);
    }

    /** The code on a wall, in the theme, with how many have answered and nothing else. */
    #[Route(path: '/feedbacks/{id}/qr', name: 'app_feedback_qr', methods: ['GET'])]
    public function qr(int $id, Request $request, HubInterface $hub, Authorization $mercureAuthorization): Response
    {
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::EDIT);
        $live = $this->grantLiveSubscription($request, $mercureAuthorization, $this->notifier, $feedback);

        return $this->render('feedback/qr.html.twig', [
            'feedback' => $feedback,
            'status' => $feedback->statusAt(new \DateTimeImmutable()),
            'responses' => $this->responses->countFor($feedback),
            'qrSvg' => $this->address->qrSvg($feedback, 720),
            'joinLabel' => $this->address->joinLabel(),
            'mercurePublicUrl' => $live ? $hub->getPublicUrl() : '',
            'topic' => $this->notifier->topic($feedback),
        ]);
    }

    #[Route(path: '/feedbacks/{id}/qr.{format}', name: 'app_feedback_qr_file', requirements: ['format' => 'png|svg'], methods: ['GET'])]
    public function qrFile(int $id, string $format): Response
    {
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::EDIT);

        return $this->download($this->address->qrFile($feedback, $format), 'svg' === $format ? 'image/svg+xml' : 'image/png', FeedbackFilename::of($feedback, 'qr', $format));
    }

    #[Route(path: '/feedbacks/{id}/poster.pdf', name: 'app_feedback_poster', methods: ['GET'])]
    public function poster(int $id, GotenbergClient $gotenberg): Response
    {
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::EDIT);

        return $this->pdf($gotenberg, $feedback, 'feedback/poster_pdf.html.twig', [
            'feedback' => $feedback,
            'qrSvg' => $this->address->qrSvg($feedback, 720),
            'joinLabel' => $this->address->joinLabel(),
        ], 'affiche', 'app_feedback_share', new GotenbergPageSetup(marginTop: '0', marginBottom: '0', marginLeft: '0', marginRight: '0'));
    }

    #[Route(path: '/feedbacks/{id}/export.csv', name: 'app_feedback_export_csv', methods: ['GET'])]
    public function exportCsv(int $id, FeedbackCsvExporter $exporter): Response
    {
        $feedback = $this->readable($id);

        return $this->download(
            $exporter->export($feedback->getElements(), $this->responses->findResponseRows($feedback), $this->responses->findAnswerRows($feedback)),
            'text/csv; charset=utf-8',
            FeedbackFilename::of($feedback, '', 'csv'),
        );
    }

    #[Route(path: '/feedbacks/{id}/export.pdf', name: 'app_feedback_export_pdf', methods: ['GET'])]
    public function exportPdf(int $id, GotenbergClient $gotenberg): Response
    {
        $feedback = $this->readable($id);

        return $this->pdf($gotenberg, $feedback, 'feedback/export_pdf.html.twig', $this->reading($feedback) + ['exportedAt' => new \DateTimeImmutable()], 'synthese', 'app_feedback_show');
    }

    /** « Masquer » a message, or bring it back: off the screens and the exports, still counted. */
    #[Route(path: '/feedbacks/{id}/messages/{answerId}', name: 'app_feedback_message_toggle', methods: ['POST'])]
    public function toggleMessage(int $id, int $answerId, Request $request): Response
    {
        $this->assertToken($request->request->getString('_token'));
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::EDIT);

        $answer = $this->entityManager->find(FeedbackAnswer::class, $answerId);
        if (null === $answer || null === $answer->getText() || $answer->getResponse()->getFeedback() !== $feedback) {
            throw $this->createNotFoundException();
        }
        $answer->setHidden($request->request->getBoolean('hidden'));
        $this->entityManager->flush();
        $this->notifier->publish($feedback);

        return $this->redirectToRoute('app_feedback_show', ['id' => $id, '_fragment' => 'element-'.$answer->getElement()->getId()], Response::HTTP_SEE_OTHER);
    }

    /** « Ouvrir maintenant », « Clore maintenant », « Prolonger ». */
    #[Route(path: '/feedbacks/{id}/period', name: 'app_feedback_period', methods: ['POST'])]
    public function period(int $id, Request $request): Response
    {
        $this->assertToken($request->request->getString('_token'));
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::EDIT);
        $now = new \DateTimeImmutable();
        $gesture = $request->request->getString('gesture');
        $hours = (int) $request->request->getString('extend');

        if ('open' === $gesture) {
            $this->writer->openNow($feedback, $now, $this->currentUser());
        } elseif ('close' === $gesture) {
            $this->writer->closeNow($feedback, $now, $this->currentUser());
        } elseif (\in_array($hours, self::EXTENSIONS, true)) {
            $this->writer->extend($feedback, $now, $hours, $this->currentUser());
        }
        $this->entityManager->flush();

        return $this->redirectToRoute('app_feedback_share', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /** The whole list at once; an empty one stops the sharing. */
    #[Route(path: '/feedbacks/{id}/colleagues', name: 'app_feedback_share_with', methods: ['POST'])]
    public function shareWith(int $id, Request $request, UserRepository $users): Response
    {
        $this->assertToken($request->request->getString('_token'));
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::MANAGE);

        $ids = array_values(array_filter(array_map('intval', $request->request->all('colleagues')), static fn (int $userId): bool => $userId > 0));
        $feedback->shareWith(array_filter(
            [] === $ids ? [] : $users->findByIds($ids),
            static fn (User $user): bool => [] !== array_intersect(self::COLLEAGUE_ROLES, $user->getRoles()),
        ));
        $this->entityManager->flush();
        $this->addFlash('success', [] === $feedback->getSharedWith() ? 'feedbackUnsharedFlashMessage' : 'feedbackSharedFlashMessage');

        return $this->redirectToRoute('app_feedback_share', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /** The colleague picker of « Partage » - tomselect + ajax, the platform's rule for picking people. */
    #[Route(path: '/feedbacks/colleagues', name: 'app_feedback_colleagues', methods: ['GET'])]
    public function colleagues(Request $request, UserRepository $users): JsonResponse
    {
        return $this->json([
            'results' => array_map(static fn (User $user): array => [
                'id' => $user->getId(),
                'text' => $user->getDisplayName() ?? $user->getUsername(),
            ], \array_slice($users->findActiveMatchingAnyRole(self::COLLEAGUE_ROLES, [(int) $this->currentUser()->getId()], QueryValue::trimmed($request, 'q')), 0, 20)),
            'pagination' => ['more' => false],
        ]);
    }

    #[Route(path: '/feedbacks/{id}/delete', name: 'app_feedback_delete', methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        $this->assertToken($request->request->getString('_token'));
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::MANAGE);

        // The answers go with it, by the foreign keys.
        $this->entityManager->remove($feedback);
        $this->entityManager->flush();
        $this->addFlash('success', 'feedbackDeletedFlashMessage');

        return $this->redirectToRoute('app_feedbacks', [], Response::HTTP_SEE_OTHER);
    }

    /** Whose results have enough answers to be exported - a 404 otherwise, as if there were none. */
    private function readable(int $id): Feedback
    {
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::VIEW);
        if ($this->responses->countFor($feedback) < FeedbackResults::MIN_RESPONSES) {
            throw $this->createNotFoundException();
        }

        return $feedback;
    }

    /** @return array<string, mixed> */
    private function reading(Feedback $feedback): array
    {
        $count = $this->responses->countFor($feedback);
        $enough = $count >= FeedbackResults::MIN_RESPONSES;

        return [
            'feedback' => $feedback,
            'status' => $feedback->statusAt(new \DateTimeImmutable()),
            'responses' => $count,
            'minimum' => FeedbackResults::MIN_RESPONSES,
            'results' => $enough ? $this->results->of($feedback->getElements(), $this->responses->findAnswerRows($feedback)) : [],
        ];
    }

    /** @param array<string, mixed> $context */
    private function pdf(GotenbergClient $gotenberg, Feedback $feedback, string $template, array $context, string $suffix, string $fallbackRoute, ?GotenbergPageSetup $setup = null): Response
    {
        try {
            // Gotenberg has no browser origin: the stylesheet and the logo are asked of the internal host.
            $pdf = $gotenberg->convertHtmlToPdf($this->renderView($template, $context + ['assetBaseUrl' => 'http://php', 'fontFaces' => $this->fonts->css()]), $setup);
        } catch (GotenbergUnavailableException) {
            $this->addFlash('error', 'feedbackPdfFailedFlashMessage');

            return $this->redirectToRoute($fallbackRoute, ['id' => $feedback->getId()]);
        }

        return $this->download($pdf, 'application/pdf', FeedbackFilename::of($feedback, $suffix, 'pdf'));
    }

    private function download(string $bytes, string $type, string $filename): Response
    {
        return new Response($bytes, Response::HTTP_OK, [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
        ]);
    }
}
