<?php

declare(strict_types=1);

namespace App\Controller\AnswerCard;

use App\Attribute\RequiresFeature;
use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Enum\Feature;
use App\Repository\GroupBatchRepository;
use App\Service\AnswerCard\AnswerCardAssignments;
use App\Service\AnswerCard\AnswerCardDeck;
use App\Service\AnswerCard\AnswerCardUnit;
use App\Service\ClassBoard\ClassBoardPrograms;
use App\Service\Feedback\FeedbackPdfFonts;
use App\Service\GotenbergClient;
use App\Service\GotenbergPageSetup;
use App\Service\GotenbergUnavailableException;
use App\Service\PostValue;
use App\Service\QueryValue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Imprimer et attribuer les cartes » (design/validated/answer-cards.md). One deck of forty serves
 * every class: what is printed is a number, never a name. Printing settles who holds which card -
 * once on paper, a number must not follow the alphabet any more.
 */
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::AnswerCards)]
class DeckController extends AbstractController
{
    use AnswerCardControllerTrait;

    public function __construct(
        private readonly ClassBoardPrograms $programs,
        private readonly GroupBatchRepository $batches,
        private readonly AnswerCardAssignments $assignments,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route(path: '/answer-cards/cards', name: 'app_answer_card_deck', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->currentUser();
        $programs = $this->programs->linkable($user);
        $program = $this->programs->find($user, QueryValue::nullableInt($request, 'class')) ?? $programs[0] ?? null;
        $batches = null === $program ? [] : $this->batches->findAllReadableForTeacherAndPrograms($user, [$program]);
        $batch = null === $program ? null : $this->findBatch($this->batches, $user, $program, QueryValue::nullableInt($request, 'batch'));
        $units = null === $program ? [] : $this->assignments->units($user, $program, $batch);

        return $this->render('answer_card/deck.html.twig', [
            'programs' => $programs,
            'program' => $program,
            'batches' => $batches,
            'batch' => $batch,
            'units' => $units,
            'overflows' => AnswerCardAssignments::overflows(\count($units)),
            'samples' => array_map(static fn (int $number): array => [
                'number' => $number,
                'modules' => AnswerCardDeck::blackModules($number),
                'sides' => AnswerCardDeck::sides()[$number - 1],
            ], [5, 6]),
        ]);
    }

    /** Changing somebody's number swaps the two cards. */
    #[Route(path: '/answer-cards/cards/number', name: 'app_answer_card_number', methods: ['POST'])]
    public function number(Request $request): Response
    {
        $this->assertToken(PostValue::string($request, '_token'));
        [$program, $batch] = $this->holders($request);
        if ($this->assignments->change($this->currentUser(), $program, $batch, PostValue::int($request, 'key', -1), PostValue::int($request, 'card'))) {
            $this->entityManager->flush();
        }

        return $this->redirectToRoute('app_answer_card_deck', ['class' => $program->getId(), 'batch' => $batch?->getId(), '_fragment' => 'numbers']);
    }

    #[Route(path: '/answer-cards/cards/print', name: 'app_answer_card_print', methods: ['POST'])]
    public function print(Request $request, GotenbergClient $gotenberg, FeedbackPdfFonts $fonts): Response
    {
        $this->assertToken(PostValue::string($request, '_token'));
        $what = PostValue::string($request, 'what');
        $back = ['class' => PostValue::nullableInt($request, 'program'), 'batch' => PostValue::nullableInt($request, 'batch')];

        if ('one' === $what) {
            $number = PostValue::int($request, 'number');
            $numbers = AnswerCardDeck::has($number) ? [$number] : [];
        } elseif ('deck' === $what) {
            $numbers = range(1, AnswerCardDeck::SIZE);
        } else {
            [$program, $batch] = $this->holders($request);
            $units = $this->assignments->units($this->currentUser(), $program, $batch);
            $numbers = AnswerCardAssignments::overflows(\count($units)) ? [] : array_map(static fn (AnswerCardUnit $unit): int => $unit->card, $units);
            if ([] !== $numbers) {
                $this->assignments->settle($this->currentUser(), $program, $batch, $units);
                $this->entityManager->flush();
            }
            sort($numbers);
        }
        if ([] === $numbers) {
            $this->addFlash('error', 'answerCardNothingToPrintError');

            return $this->redirectToRoute('app_answer_card_deck', $back);
        }

        $small = 'a5' === PostValue::string($request, 'format');
        $html = $this->renderView('answer_card/cards_pdf.html.twig', [
            'sheets' => array_chunk(array_map(static fn (int $number): array => [
                'number' => $number,
                'modules' => AnswerCardDeck::blackModules($number),
                'sides' => AnswerCardDeck::sides()[$number - 1],
            ], $numbers), $small ? 2 : 1),
            'small' => $small,
            'fontFaces' => $fonts->css(),
        ]);
        try {
            $pdf = $gotenberg->convertHtmlToPdf($html, new GotenbergPageSetup(marginTop: '0', marginBottom: '0', marginLeft: '0', marginRight: '0'));
        } catch (GotenbergUnavailableException) {
            $this->addFlash('error', 'answerCardPdfUnavailableError');

            return $this->redirectToRoute('app_answer_card_deck', $back);
        }

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, 'cartes-reponses.pdf'),
        ]);
    }

    /** @return array{Program, ?GroupBatch} */
    private function holders(Request $request): array
    {
        $user = $this->currentUser();
        $program = $this->programs->find($user, PostValue::nullableInt($request, 'program')) ?? throw $this->createNotFoundException();

        return [$program, $this->findBatch($this->batches, $user, $program, PostValue::nullableInt($request, 'batch'))];
    }
}
