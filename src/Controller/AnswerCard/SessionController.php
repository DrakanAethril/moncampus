<?php

declare(strict_types=1);

namespace App\Controller\AnswerCard;

use App\Attribute\RequiresFeature;
use App\Entity\AnswerCardSession;
use App\Enum\Feature;
use App\Repository\AnswerCardSessionRepository;
use App\Service\AnswerCard\AnswerCardBoard;
use App\Service\AnswerCard\AnswerCardDeck;
use App\Service\AnswerCard\AnswerCardLive;
use App\Service\AnswerCard\AnswerCardRunner;
use App\Service\JsonRequestPayload;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * A session while it runs (design/validated/answer-cards.md), on two screens of the same teacher: the
 * page the class sees, and the one that reads the cards - the phone, or the page itself with a webcam.
 *
 * Every gesture is one POST to act(), answered with the state as it then is; both screens draw the
 * fragments they are given and no rule of their own. **The page the class sees never says who answered
 * what**: the controls that do are only sent to the screen that reads.
 */
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::AnswerCards)]
#[Route(requirements: ['id' => '\d+'])]
class SessionController extends AbstractController
{
    use AnswerCardControllerTrait;

    public function __construct(
        private readonly AnswerCardSessionRepository $sessions,
        private readonly AnswerCardBoard $board,
        private readonly AnswerCardLive $live,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    #[Route(path: '/answer-cards/{id}', name: 'app_answer_card_show', methods: ['GET'])]
    public function show(int $id, Request $request): Response
    {
        $session = $this->findSession($id, $this->sessions);
        if (!$session->isRunning()) {
            return $this->redirectToRoute('app_answer_card_report', ['id' => $id]);
        }
        $remoteUrl = $this->urls->generate('app_answer_card_remote', ['id' => $id], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->render('answer_card/session.html.twig', $this->screen($request, $session) + [
            'remoteUrl' => $remoteUrl,
            // Without the XML prolog: it is drawn inside the page.
            'qrSvg' => (string) preg_replace('/^<\?xml[^>]*>\s*/', '', (new Builder(writer: new SvgWriter(), data: $remoteUrl, size: 240, margin: 0))->build()->getString()),
        ]);
    }

    /** The phone that reads the cards, and holds the teacher's buttons. */
    #[Route(path: '/answer-cards/{id}/remote', name: 'app_answer_card_remote', methods: ['GET'])]
    public function remote(int $id, Request $request): Response
    {
        $session = $this->findSession($id, $this->sessions);
        if (!$session->isRunning()) {
            return $this->redirectToRoute('app_answer_card_report', ['id' => $id]);
        }

        return $this->render('answer_card/remote.html.twig', $this->screen($request, $session));
    }

    #[Route(path: '/answer-cards/{id}/state', name: 'app_answer_card_state', methods: ['GET'])]
    public function state(int $id, Request $request): JsonResponse
    {
        return $this->answer($this->findSession($id, $this->sessions), $request->query->getBoolean('controls'));
    }

    #[Route(path: '/answer-cards/{id}/act', name: 'app_answer_card_act', methods: ['POST'])]
    public function act(int $id, Request $request, AnswerCardRunner $runner): JsonResponse
    {
        $session = $this->findSession($id, $this->sessions);
        $payload = JsonRequestPayload::fromRequest($request);
        $this->assertToken($payload->string('_token'));
        $runner->act($session, $payload->string('action'), $payload);

        return $this->answer($session, $payload->bool('controls'));
    }

    private function answer(AnswerCardSession $session, bool $withControls): JsonResponse
    {
        if (!$session->isRunning()) {
            // One nobody answered is deleted as it ends, and has no report.
            return new JsonResponse(['url' => null === $session->getId() ? $this->generateUrl('app_answer_cards') : $this->generateUrl('app_answer_card_report', ['id' => $session->getId()])]);
        }
        $view = $this->board->view($session);

        return new JsonResponse([
            'revision' => $session->getRevision(),
            'position' => $session->getPosition(),
            'round' => $session->getRound(),
            'phase' => $session->getPhase()->value,
            'options' => \count($view->options),
            'right' => $view->question->getCorrectOption(),
            'stage' => $this->renderView('answer_card/_stage.html.twig', ['view' => $view]),
            'steps' => $this->renderView('answer_card/_steps.html.twig', ['view' => $view]),
            'controls' => $withControls ? $this->renderView('answer_card/_controls.html.twig', ['view' => $view]) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function screen(Request $request, AnswerCardSession $session): array
    {
        return [
            'view' => $this->board->view($session),
            'mercureUrl' => $this->live->subscribe($request, $session),
            'topic' => $this->live->topic((int) $session->getId()),
            'deck' => ['patterns' => AnswerCardDeck::patterns(), 'sides' => AnswerCardDeck::sides()],
        ];
    }
}
