<?php

declare(strict_types=1);

namespace App\Tests\Service\Feedback;

use App\Entity\Feedback;
use App\Entity\User;
use App\Enum\FeedbackElementType;
use App\Repository\FeedbackResponseRepository;
use App\Service\Feedback\FeedbackDocument;
use App\Service\Feedback\FeedbackProblem;
use App\Service\Feedback\FeedbackStarters;
use App\Service\Feedback\FeedbackWriter;
use App\Service\Feedback\InvalidFeedbackException;
use App\Service\JsonRequestPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/** What the editor sends: written whole or refused whole, and frozen by the first answer. */
class FeedbackWriterTest extends TestCase
{
    private function writer(bool $answered = false): FeedbackWriter
    {
        $responses = $this->createStub(FeedbackResponseRepository::class);
        $responses->method('hasAny')->willReturn($answered);

        return new FeedbackWriter($responses);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private static function document(array $changes = []): array
    {
        return $changes + [
            'name' => 'Formation Git',
            'publicTitle' => '',
            'welcomeEnabled' => true,
            'thanks' => 'Merci !',
            'theme' => 'lagon',
            'audience' => 'everyone',
            'opensAt' => '2026-12-16T16:30',
            'closesAt' => '2026-12-18T20:00',
            'elements' => [self::row('rating')],
        ];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private static function row(string $type, array $changes = []): array
    {
        return $changes + ['id' => null, 'type' => $type, 'question' => 'Alors ?', 'required' => true];
    }

    /** @return list<array{id: string, label: string}> */
    private static function labels(string ...$labels): array
    {
        return array_map(static fn (string $label): array => ['id' => '', 'label' => $label], array_values($labels));
    }

    /** @param array<string, mixed> $document */
    private function write(Feedback $feedback, array $document, bool $answered = false): void
    {
        $this->writer($answered)->write($feedback, JsonRequestPayload::fromArray($document), [], $feedback->getOwner());
    }

    private function feedback(): Feedback
    {
        return new Feedback(new User('author'), 'ABC234');
    }

    public function testADocumentIsWrittenWhole(): void
    {
        $feedback = $this->feedback();
        $this->write($feedback, self::document(['publicTitle' => '  Votre   avis ', 'elements' => [
            self::row('stars', ['words' => ['a', 'b', 'c', 'd', 'e']]),
            self::row('top', ['top' => 2, 'options' => self::labels('Un', 'Deux', 'Trois')]),
        ]]));

        self::assertSame('Votre avis', $feedback->displayTitle());
        self::assertSame('lagon', $feedback->getTheme()->value);
        [$stars, $top] = $feedback->getElements();
        self::assertSame(FeedbackElementType::Stars, $stars->getType());
        self::assertSame(2, $top->getSettings()->top);
        self::assertCount(3, array_unique($top->getSettings()->optionIds()));
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('refusals')]
    public function testAProblemNamesItsFieldAndChangesNothing(array $changes, string $field, string $message): void
    {
        $feedback = $this->feedback();
        try {
            $this->write($feedback, self::document($changes));
            self::fail('It was written.');
        } catch (InvalidFeedbackException $exception) {
            self::assertContainsEquals([$field, $message], array_map(static fn (FeedbackProblem $problem): array => [$problem->field, $problem->messageKey], $exception->problems));
        }
        self::assertSame('', $feedback->getName());
        self::assertSame([], $feedback->getElements());
    }

    /** @return iterable<string, array{array<string, mixed>, string, string}> */
    public static function refusals(): iterable
    {
        yield 'no name' => [['name' => '  '], 'name', 'feedbackNameRequiredError'];
        yield 'no closing message' => [['thanks' => " \n"], 'thanks', 'feedbackThanksRequiredError'];
        yield 'a class nobody chose' => [['audience' => 'program'], 'program', 'feedbackProgramRequiredError'];
        yield 'no opening' => [['opensAt' => ''], 'opensAt', 'feedbackOpensAtRequiredError'];
        yield 'closing before opening' => [['closesAt' => '2026-12-16T16:30'], 'closesAt', 'feedbackClosesBeforeOpeningError'];
        yield 'no element' => [['elements' => []], 'elements', 'feedbackNoElementError'];
        yield 'too many elements' => [['elements' => array_fill(0, 21, self::row('rating'))], 'elements', 'feedbackTooManyElementsError'];
        yield 'an unknown type' => [['elements' => [self::row('nps')]], 'elements.0', 'feedbackElementTypeError'];
        yield 'no question' => [['elements' => [self::row('rating'), self::row('text', ['question' => ''])]], 'elements.1', 'feedbackQuestionRequiredError'];
        yield 'a star without a word' => [['elements' => [self::row('stars', ['words' => ['a', 'b', '', 'd', 'e']])]], 'elements.0', 'feedbackStarWordsError'];
        yield 'one option' => [['elements' => [self::row('choice', ['options' => self::labels('Seul')])]], 'elements.0', 'feedbackOptionCountError'];
        yield 'the same option twice' => [['elements' => [self::row('choice', ['options' => self::labels('Oui', 'oui')])]], 'elements.0', 'feedbackSameOptionError'];
        yield 'a top of everything' => [['elements' => [self::row('top', ['top' => 3, 'options' => self::labels('a', 'b', 'c')])]], 'elements.0', 'feedbackOptionCountError'];
        yield 'a ceiling above the list' => [['elements' => [self::row('multi', ['max' => 5, 'options' => self::labels('a', 'b', 'c')])]], 'elements.0', 'feedbackMaxError'];
    }

    public function testOnceAnsweredOnlyTheWordingMoves(): void
    {
        $feedback = $this->feedback();
        $this->write($feedback, self::document(['elements' => [
            self::row('choice', ['options' => self::labels('Trop lant', 'Adapté')]),
            self::row('text', ['required' => false]),
        ]]));
        $ids = [];
        foreach ($feedback->getElements() as $index => $element) {
            (new \ReflectionProperty($element, 'id'))->setValue($element, $index + 1);
            $ids[] = $element->getSettings()->optionIds();
        }

        $this->write($feedback, self::document(['name' => 'Autre nom', 'theme' => 'prune', 'audience' => 'program', 'elements' => [
            self::row('rating', ['id' => 2, 'question' => 'Un mot ?', 'required' => true]),
            self::row('rating', ['id' => null]),
            self::row('choice', ['id' => 1, 'question' => 'Le rythme ?', 'required' => false, 'options' => [['id' => $ids[0][0], 'label' => 'Trop lent']]]),
        ]]), answered: true);

        [$choice, $text] = $feedback->getElements();
        self::assertCount(2, $feedback->getElements());
        self::assertSame([FeedbackElementType::Choice, FeedbackElementType::Text], [$choice->getType(), $text->getType()]);
        self::assertSame(['Le rythme ?', 'Un mot ?'], [$choice->getQuestion(), $text->getQuestion()]);
        self::assertSame([true, false], [$choice->isRequired(), $text->isRequired()]);
        self::assertSame(['Trop lent', 'Adapté'], array_column($choice->getSettings()->options, 'label'));
        self::assertSame($ids[0], $choice->getSettings()->optionIds());
        self::assertSame(['Autre nom', 'prune', false], [$feedback->getName(), $feedback->getTheme()->value, $feedback->isReservedToProgram()]);
    }

    public function testEveryStarterCanBeSavedAsItComes(): void
    {
        $starters = new FeedbackStarters(\dirname(__DIR__, 3).'/config/feedback/starters.yaml', new FeedbackDocument(new IdentityTranslator()));
        self::assertSame(['formation', 'intervention', 'cours'], array_keys($starters->choices()));

        foreach (array_keys($starters->choices()) as $slug) {
            $document = $starters->document($slug, new \DateTimeImmutable('2026-12-16 16:30'));
            self::assertNotNull($document);
            $feedback = $this->feedback();
            $this->write($feedback, ['name' => 'Test'] + $document);
            self::assertNotSame([], $feedback->getElements());
        }
        self::assertNull($starters->document('unknown', new \DateTimeImmutable()));
    }
}
