<?php

declare(strict_types=1);

namespace App\Controller\Feedback;

use App\Entity\Feedback;
use App\Entity\User;
use App\Enum\Feature;
use App\Repository\FeedbackRepository;
use App\Security\FeatureAccess;
use App\Service\Feedback\FeedbackDocument;
use App\Service\Feedback\FeedbackGuestToken;
use App\Service\Feedback\FeedbackPublicCodes;
use App\Service\Feedback\FeedbackRecorder;
use App\Service\Feedback\FeedbackRefusal;
use App\Service\Feedback\FeedbackResponseRefused;
use App\Service\Feedback\FeedbackScreenTexts;
use App\Service\JsonRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * A feedback's address, /feedback/{code} - what its QR code and its link open
 * (design/validated/feedback.md §5). `^/feedback(/|$)` is PUBLIC_ACCESS (config/packages/security.yaml);
 * /feedbacks, the author's screens, does not match it.
 *
 * The page is read once and sends once: between the two, nothing goes through the network. Whoever
 * is signed in answers with no name all the same; their account is only looked at when the feedback
 * is reserved to a class, and the answer does not keep it.
 *
 * **No CSRF token**: the page may sit on a phone for longer than a session lives, and losing the
 * answers to an expired token would be the one unforgivable thing here. The POST must be
 * application/json, which another site cannot send without a preflight nobody answers, and the
 * session's cookie is SameSite=Lax.
 *
 * No #[RequiresFeature]: a visitor has no role to read the matrix with. A feedback exists here only
 * while the feature is lit for its author - else a 404 (FeatureCoverageTest names these routes).
 */
#[Route(requirements: ['code' => '[A-Za-z0-9]{4,8}'])]
class PublicController extends AbstractController
{
    use TargetPathTrait;

    public function __construct(
        private readonly FeedbackRepository $feedbacks,
        private readonly FeedbackRecorder $recorder,
        private readonly FeatureAccess $features,
    ) {
    }

    /** The address without its code: a page that asks for it, and sends a code it finds on. */
    #[Route(path: '/feedback', name: 'app_feedback_public_join', methods: ['GET'])]
    public function join(Request $request): Response
    {
        $typed = $request->query->has('code') ? trim($request->query->getString('code')) : null;
        $error = null;
        if (null !== $typed) {
            $code = FeedbackPublicCodes::codeOf($typed);
            $feedback = null !== $code ? $this->find($code) : null;
            if (null !== $feedback) {
                return $this->redirectToRoute('app_feedback_public', ['code' => $feedback->getPublicCode()]);
            }
            $error = '' === $typed ? 'feedbackJoinEmpty' : 'feedbackJoinUnknown';
        }

        return $this->render('feedback/public_join.html.twig', [
            'typed' => $typed ?? '',
            'error' => $error,
        ], new Response('', 'feedbackJoinUnknown' === $error ? Response::HTTP_NOT_FOUND : Response::HTTP_OK));
    }

    #[Route(path: '/feedback/{code}', name: 'app_feedback_public', methods: ['GET'])]
    public function show(string $code, Request $request, FeedbackDocument $documents, FeedbackScreenTexts $texts): Response
    {
        $feedback = $this->feedback($code);
        $now = new \DateTimeImmutable();
        $refusal = $this->recorder->refusalFor($feedback, $this->account(), $this->tokenHash($request, $feedback), $now);

        $response = $this->render('feedback/public.html.twig', [
            'feedback' => $feedback,
            'refusal' => $refusal,
            // The questions are only handed to whoever may answer them now.
            'questionnaire' => null === $refusal ? $documents->forRespondent($feedback) : null,
            'texts' => $texts->all(),
            'opensInMs' => max(0, ($feedback->getOpensAt()->getTimestamp() - $now->getTimestamp()) * 1000),
        ]);
        // « Retour » after sending must ask again, or the browser shows the questionnaire it kept.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /** « Se connecter », for a feedback reserved to a class: the login leads back here. */
    #[Route(path: '/feedback/{code}/sign-in', name: 'app_feedback_public_sign_in', methods: ['GET'])]
    public function signIn(string $code, Request $request): Response
    {
        $feedback = $this->feedback($code);
        $this->saveTargetPath($request->getSession(), 'main', $this->generateUrl('app_feedback_public', ['code' => $feedback->getPublicCode()]));

        return $this->redirectToRoute('app_login');
    }

    #[Route(path: '/feedback/{code}/answers', name: 'app_feedback_public_answer', methods: ['POST'])]
    public function answer(string $code, Request $request, #[Autowire(service: 'limiter.feedback_guest')] RateLimiterFactory $limiter): JsonResponse
    {
        $feedback = $this->feedback($code);
        if ('json' !== $request->getContentTypeFormat()) {
            return $this->refused(FeedbackRefusal::Impossible);
        }
        // Against a script: a cookie is thrown away, the address is not. Wide enough for a whole
        // school behind one of them.
        if (!$limiter->create('ip:'.$request->getClientIp())->consume()->isAccepted()) {
            return $this->refused(FeedbackRefusal::TooMany);
        }

        $token = FeedbackGuestToken::fromRequest($request, $feedback) ?? FeedbackGuestToken::mint();
        $document = JsonRequestPayload::fromRequest($request);
        try {
            $this->recorder->record(
                $feedback,
                $this->account(),
                $feedback->isReservedToProgram() ? null : FeedbackGuestToken::hash($token),
                $document->string('key'),
                $document->object('answers')->toArray(),
                new \DateTimeImmutable(),
            );
        } catch (FeedbackResponseRefused $refused) {
            return $this->refused($refused->refusal);
        }

        $response = $this->json(['recorded' => true]);
        if (!$feedback->isReservedToProgram()) {
            $response->headers->setCookie(FeedbackGuestToken::cookie($feedback, $token, $request->isSecure()));
        }

        return $response;
    }

    private function refused(FeedbackRefusal $refusal): JsonResponse
    {
        return $this->json(['refusal' => $refusal->value], $refusal->httpStatus());
    }

    private function feedback(string $code): Feedback
    {
        return $this->find($code) ?? throw $this->createNotFoundException();
    }

    private function find(string $code): ?Feedback
    {
        $feedback = $this->feedbacks->findOneByPublicCode($code);

        return null !== $feedback && $this->features->isEnabled(Feature::Feedback, $feedback->getOwner()) ? $feedback : null;
    }

    private function account(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }

    private function tokenHash(Request $request, Feedback $feedback): ?string
    {
        $token = FeedbackGuestToken::fromRequest($request, $feedback);

        return null !== $token ? FeedbackGuestToken::hash($token) : null;
    }
}
