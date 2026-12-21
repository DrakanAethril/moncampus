<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What kind of work an Assignment asks of the student - only ToSubmit opens the file submission
 * box (the original Assignment behavior, and the migration default for pre-existing rows); the
 * other natures are announce-only items surfaced on the student dashboard's "Travail à réaliser"
 * card (design_handoff_dashboards etu-a).
 *
 * Exercices/Quiz/Autre viennent du cahier de texte (design_handoff_cahier_de_texte 2b). ToPrepare
 * lui est antérieur et reste en place, avec ses devoirs : il ne figure pas dans la grille de types
 * du 2b, qui reprend celle de la maquette, mais l'écran devoir historique continue de l'offrir.
 *
 * Listening is never picked: it can only be born of an audio recording, from the "Enregistrements
 * audio" tool, which opens the wizard with the nature already set - a card for it would offer a
 * nature with nothing to attach to it. It is therefore absent from forLessonLog(), the grid of
 * natures on offer.
 *
 * Watching used to be in the same position and no longer is: since videos live in the file library,
 * the card has something to attach - the wizard asks for one of the teacher's library videos when it
 * is picked (App\Form\AssignmentWizardType, `libraryVideo`), and App\Service\FileLibraryWorkFactory
 * builds the video resource from it exactly as the library's own « Créer un travail » does.
 */
enum AssignmentNature: string implements HasBadge
{
    case ToSubmit = 'to_submit';
    case ToRevise = 'to_revise';
    case ToPrepare = 'to_prepare';
    case ToRead = 'to_read';
    case Exercices = 'exercices';
    case Quiz = 'quiz';
    case Autre = 'autre';
    case SelfAssessment = 'self_assessment';
    case Listening = 'listening';
    case Watching = 'watching';
    case Survey = 'survey';
    case CollaborativeDocument = 'collaborative_document';

    /**
     * The types offered when creating an assignment from a séance, in the mockup's order.
     *
     * @return list<self>
     */
    public static function forLessonLog(): array
    {
        return [self::ToSubmit, self::ToRead, self::Watching, self::Exercices, self::ToRevise, self::Quiz, self::SelfAssessment, self::Autre];
    }

    public function labelKey(): string
    {
        return match ($this) {
            self::ToSubmit => 'assignmentNatureToSubmitLabel',
            self::ToRevise => 'assignmentNatureToReviseLabel',
            self::ToPrepare => 'assignmentNatureToPrepareLabel',
            self::ToRead => 'assignmentNatureToReadLabel',
            self::Exercices => 'assignmentNatureExercicesLabel',
            self::Quiz => 'assignmentNatureQuizLabel',
            self::Autre => 'assignmentNatureAutreLabel',
            self::SelfAssessment => 'assignmentNatureSelfAssessmentLabel',
            self::Listening => 'assignmentNatureListeningLabel',
            self::Watching => 'assignmentNatureWatchingLabel',
            self::Survey => 'assignmentNatureSurveyLabel',
            self::CollaborativeDocument => 'assignmentNatureCollaborativeDocumentLabel',
        };
    }

    // Sub-text of the type card in the 2b modal - what the type implies for the student.
    public function hintKey(): string
    {
        return match ($this) {
            self::ToSubmit => 'assignmentNatureToSubmitHint',
            self::ToRevise => 'assignmentNatureToReviseHint',
            self::ToPrepare => 'assignmentNatureToPrepareHint',
            self::ToRead => 'assignmentNatureToReadHint',
            self::Exercices => 'assignmentNatureExercicesHint',
            self::Quiz => 'assignmentNatureQuizHint',
            self::Autre => 'assignmentNatureAutreHint',
            self::SelfAssessment => 'assignmentNatureSelfAssessmentHint',
            self::Listening => 'assignmentNatureListeningHint',
            self::Watching => 'assignmentNatureWatchingHint',
            self::Survey => 'assignmentNatureSurveyHint',
            self::CollaborativeDocument => 'assignmentNatureCollaborativeDocumentHint',
        };
    }

    // Dashboard grammar (PROMPT_CLAUDE_CODE_DASHBOARDS §2): À rendre = blue, À réviser = amber,
    // À préparer / À lire = gray.
    public function badgeTone(): BadgeTone
    {
        return match ($this) {
            self::ToSubmit => BadgeTone::Blue,
            self::ToRevise => BadgeTone::Gold,
            self::Quiz => BadgeTone::Purple,
            self::SelfAssessment => BadgeTone::Blue,
            self::Listening => BadgeTone::Teal,
            self::Watching => BadgeTone::Teal,
            self::Survey => BadgeTone::Purple,
            self::CollaborativeDocument => BadgeTone::Blue,
            self::ToPrepare, self::ToRead, self::Exercices, self::Autre => BadgeTone::Gray,
        };
    }

    /**
     * What « fait » is called on this nature, in the teacher's follow-up screen. A quiz is answered,
     * a recording is listened to, a deposit is handed in: the three read differently, and the screen
     * that says « Non rendu » about a quiz is the screen that is wrong.
     */
    public function followUpDoneLabelKey(): string
    {
        return match ($this) {
            self::ToSubmit, self::CollaborativeDocument => 'assignmentSubmissionStatusSubmittedLabel',
            self::Quiz, self::Survey => 'assignmentFollowUpAnsweredLabel',
            self::Listening => 'assignmentFollowUpListenedLabel',
            self::Watching => 'assignmentFollowUpWatchedLabel',
            self::SelfAssessment => 'assignmentFollowUpSelfAssessedLabel',
            self::ToRevise, self::ToPrepare, self::ToRead, self::Exercices, self::Autre => 'assignmentFollowUpDoneLabel',
        };
    }

    /** And what it is called while nothing has come - the same vocabulary, negated. */
    public function followUpPendingLabelKey(): string
    {
        return match ($this) {
            self::ToSubmit, self::CollaborativeDocument => 'assignmentSubmissionStatusMissingLabel',
            self::Quiz, self::Survey => 'assignmentFollowUpNotAnsweredLabel',
            self::Listening => 'assignmentFollowUpNotListenedLabel',
            self::Watching => 'assignmentFollowUpNotWatchedLabel',
            self::SelfAssessment => 'assignmentFollowUpNotSelfAssessedLabel',
            self::ToRevise, self::ToPrepare, self::ToRead, self::Exercices, self::Autre => 'assignmentFollowUpNotDoneLabel',
        };
    }

    /**
     * The header of the date column beside it. « Déposé le » over a column holding the moment a quiz
     * was handed in reads as a deposit that never happened.
     */
    public function followUpDateColumnLabelKey(): string
    {
        return match ($this) {
            self::ToSubmit, self::CollaborativeDocument => 'assignmentSubmittedAtColumnLabel',
            self::Quiz, self::Survey => 'assignmentFollowUpAnsweredAtColumnLabel',
            self::Listening => 'assignmentFollowUpListenedAtColumnLabel',
            self::Watching => 'assignmentFollowUpWatchedAtColumnLabel',
            self::SelfAssessment => 'assignmentFollowUpSelfAssessedAtColumnLabel',
            self::ToRevise, self::ToPrepare, self::ToRead, self::Exercices, self::Autre => 'assignmentFollowUpDoneAtColumnLabel',
        };
    }

    public function expectsSubmission(): bool
    {
        return self::ToSubmit === $this;
    }

    /**
     * An assignment with neither submission nor attempt is settled by a declaration from the student:
     * « marquer comme fait » (mockup 4a). Submissions and quizzes have their own proof of completion.
     */
    public function expectsSelfDeclaration(): bool
    {
        return !\in_array($this, [self::ToSubmit, self::Quiz, self::SelfAssessment, self::Listening, self::Watching, self::Survey, self::CollaborativeDocument], true);
    }

    // The self-assessment has its own proof of completion - the submitted estimate - as submissions
    // and quizzes have theirs, hence its exclusion from expectsSelfDeclaration() above.
    public function expectsSelfAssessment(): bool
    {
        return self::SelfAssessment === $this;
    }

    /**
     * Listening carries its own proof of completion too - the listen tracking, which says exactly
     * what the student heard - hence its exclusion from expectsSelfDeclaration() above: there is no
     * point declaring yourself done when the platform already knows.
     */
    public function expectsListening(): bool
    {
        return self::Listening === $this;
    }

    /**
     * And so does Watching, for the same reason and through the same shape: the watch tracking says
     * what was really seen (App\Service\VideoWatchTracker), which is a stronger proof than a
     * declaration and does not have to be asked for.
     */
    public function expectsWatching(): bool
    {
        return self::Watching === $this;
    }

    /**
     * A reading, the one nature whose document *is* the work: opening it settles the travail
     * (App\Controller\StudentWorkController::openAttachment), wherever the student clicked from.
     *
     * Unlike the expectsX() predicates above, this one does **not** take the nature out of
     * expectsSelfDeclaration(): a reading with nothing attached - « lisez le chapitre 3 du manuel »
     * - has no document to open and is settled the way it always was, by the student's word. Which
     * is why the rule is read here and not by asking whether an attachment exists.
     */
    public function expectsReading(): bool
    {
        return self::ToRead === $this;
    }

    /**
     * A survey carries its own proof of completion too - the response itself, recorded on
     * survey_target.responded_at - hence its exclusion from expectsSelfDeclaration() above. That
     * exclusion is the single most expensive trap of design/validated/surveys.md (§7.7): without
     * it the student gets a « Marquer comme fait » button that closes the survey without answering
     * it, and the response rate lies for good.
     */
    public function expectsSurvey(): bool
    {
        return self::Survey === $this;
    }

    /**
     * A collaborative document is handed in by its freeze (design/validated/collaborative-office-
     * documents.md §7): the copy frozen is the hand-in of each of its members, so there is nothing to
     * declare and nothing to upload - hence its exclusion from expectsSelfDeclaration() above, and
     * from expectsSubmission(), whose deposit box would offer a second way to hand it in.
     */
    public function expectsCollaborativeDocument(): bool
    {
        return self::CollaborativeDocument === $this;
    }
}
