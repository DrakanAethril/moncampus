<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ClassBoard;
use App\Entity\EvaluationPeriod;
use App\Entity\EvaluationPeriodGroup;
use App\Entity\FeatureRoleSetting;
use App\Entity\GuestAccount;
use App\Entity\IpRange;
use App\Entity\Modality;
use App\Entity\OnlineCourse;
use App\Entity\Program;
use App\Entity\Progression;
use App\Entity\ProxmoxHost;
use App\Entity\QuizAttempt;
use App\Entity\QuizAttemptAnswer;
use App\Entity\QuizInstance;
use App\Entity\QuizInstanceQuestion;
use App\Entity\QuizTemplate;
use App\Entity\QuizTournament;
use App\Entity\QuizTournamentDuel;
use App\Entity\QuizTournamentRound;
use App\Entity\SeatingPlan;
use App\Entity\SeriousGame;
use App\Entity\SeriousGameRoleSetting;
use App\Entity\Topic;
use App\Entity\TopicGroup;
use App\Entity\User;
use App\Entity\UserFeatureAccess;
use App\Entity\VmBatch;
use App\Entity\Wall;
use App\Enum\Feature;
use App\Enum\FeatureAccessState;
use App\Enum\GameTrack;
use App\Enum\QuestionType;
use App\Enum\QuizMode;
use App\Enum\QuizTournamentDuelOrigin;
use App\Enum\QuizTournamentPalette;
use App\Enum\WallFormat;
use App\Service\SeatingPlan\SeatingPlanDocument;
use App\Service\SeatingPlan\SeatingRoomTemplates;
use Doctrine\ORM\EntityManagerInterface;

/**
 * One HTTP request per (role, main screen), asserting what the app answers.
 *
 * This is the cheap safety net this repository was missing: with 663 routes, twelve Voters and no
 * other functional test, most regressions show up as a screen that stops rendering (500) or as one
 * that quietly starts letting the wrong role in. Both are caught here.
 *
 * The expected codes are pinned deliberately, not asserted loosely as "not a 500":
 *
 *   200 - the screen renders for that role
 *   403 - the screen exists but that role must not reach it (access_control or a Voter)
 *   302 - the screen hands over to a program-scoped URL (the role has exactly one program here)
 *
 * A 403 turning into a 200 is a security regression; a 200 turning into a 403 is a broken screen.
 * Neither is caught by asserting "< 500", which is why the table below is explicit.
 *
 * Everything runs against the empty `_test` schema plus the minimal fixture built in
 * FunctionalTestCase, so a screen that only renders because the developer's database happens to
 * hold the right data fails here.
 */
class RoleAccessSmokeTest extends FunctionalTestCase
{
    private User $student;
    private User $teacher;
    private User $admin;
    private User $tutor;
    private Program $program;
    private int $studentAccountId;
    private int $teacherAccountId;
    private int $batchId;
    private string $timelinePath;
    private string $statementsPath;
    private string $gesturesPath;
    private string $rewardsPath;
    private string $observationPath;
    private string $gameSettingsPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = $this->createUser(['ROLE_USER', 'ROLE_STUDENT', 'ROLE_CAMPUS'], 'smoke.student');
        $this->teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER', 'ROLE_CAMPUS'], 'smoke.teacher');
        $this->admin = $this->createUser(['ROLE_USER', 'ROLE_ADMIN'], 'smoke.admin');
        $this->tutor = $this->createUser(['ROLE_USER', 'ROLE_TUTOR'], 'smoke.tutor');

        $this->program = $this->createProgram([$this->student], [$this->teacher], $this->admin);
        $this->createMachineAccounts();
        $this->createSupervisedAttempt();
        $this->openTheGame();
        $this->statementsPath = '/programs/'.$this->program->getId().'/game/statements';
        $this->gesturesPath = '/programs/'.$this->program->getId().'/game/gestures';
        $this->rewardsPath = '/programs/'.$this->program->getId().'/game/rewards';
        $this->observationPath = '/programs/'.$this->program->getId().'/game/observation';
        $this->gameSettingsPath = '/programs/'.$this->program->getId().'/settings/game';
    }

    /**
     * The campus game switched on for the fixture formation, with a calendar it can actually score.
     *
     * Both switches are needed and the second one is the point: the feature being on for every role
     * (FunctionalTestCase opens the whole catalogue) still shows nobody a game until a formation has
     * declared itself. Without the period group the screens would answer « pas de période » - a 200,
     * but not the screen anybody is trying to pin.
     */
    private function openTheGame(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $today = new \DateTimeImmutable('today');

        $group = new EvaluationPeriodGroup('Semestres de test');
        $group->setCreatedBy($this->admin);
        $entityManager->persist($group);

        $period = new EvaluationPeriod();
        $period->setName('Semestre de test');
        $period->setStartDate($today->modify('-2 months'));
        $period->setEndDate($today->modify('+2 months'));
        $period->setEvaluationPeriodGroup($group);
        $entityManager->persist($period);

        $this->program->setEvaluationPeriodGroup($group);
        $this->program->setGameEnabled(true);
        $this->program->setGameTrack(GameTrack::Sisr);

        $entityManager->flush();
    }

    /**
     * One supervised évaluation with one attempt on it, so the frise has something to render.
     *
     * Built here rather than left out for the same reason as the machine accounts above: the
     * refusal cannot be proved against a timeline that does not exist - a missing attempt answers
     * 404, and the student line would then pass for the wrong reason. With a real supervised
     * attempt, the 403 is StructureAccessChecker::isProgramTeacher()'s, which is what is under test.
     */
    private function createSupervisedAttempt(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $template = new QuizTemplate($this->teacher);
        $template->setName('Contrôle de test');
        $template->setCreatedBy($this->teacher);
        $entityManager->persist($template);

        $instance = new QuizInstance($this->program, $this->teacher);
        $instance->setName('Contrôle de test');
        $instance->setMode(QuizMode::Evaluation);
        $instance->setSourceTemplate($template);
        $instance->setSupervised(true);
        $entityManager->persist($instance);

        $question = new QuizInstanceQuestion($instance);
        $question->setType(QuestionType::Qcm);
        $question->setLabel('Question de test');
        $instance->addQuestion($question);
        $entityManager->persist($question);

        $attempt = new QuizAttempt($instance, $this->student);
        $answer = new QuizAttemptAnswer($attempt, $question);
        $attempt->addAttemptAnswer($answer);
        $entityManager->persist($attempt);
        $entityManager->persist($answer);

        $entityManager->flush();

        $this->timelinePath = \sprintf(
            '/programs/%d/quiz/%d/attempt/%d/timeline',
            $this->program->getId() ?? 0,
            $instance->getId() ?? 0,
            $attempt->getId() ?? 0,
        );
    }

    /**
     * One machine of one batch, with an account for the student and one for the teacher.
     *
     * Built here rather than left out because the console's refusal cannot be proved against a
     * machine that does not exist: /console/{id} on a missing account answers 404, which would make
     * the line below pass for the wrong reason. With a real account owned by the student, the 403
     * is App\Security\Voter\GuestConsoleVoter's, which is the thing under test.
     */
    private function createMachineAccounts(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $host = new ProxmoxHost('Hôte de test', 'pve-test', 'svc');
        $range = new IpRange('Plage de test', $host, '10.42.7.0/24', '10.42.7.254', '10.42.7.10', '10.42.7.200');
        $batch = new VmBatch('Lot de test', $this->program, $host, $range, 9000, 'pve');

        foreach ([$host, $range, $batch] as $row) {
            // AuditableTrait: created_by is NOT NULL on all three.
            $row->setCreatedBy($this->admin);
            $entityManager->persist($row);
        }

        foreach ([[$this->student, 'smoke-student'], [$this->teacher, 'smoke-teacher']] as [$owner, $login]) {
            $account = new GuestAccount($host, 'pve', 1203, $login);
            $account->setUser($owner);
            $account->setBatch($batch);
            $entityManager->persist($account);
        }

        $entityManager->flush();

        $this->batchId = $batch->getId() ?? 0;
        $accounts = $entityManager->getRepository(GuestAccount::class)->findBy(['batch' => $batch]);

        foreach ($accounts as $account) {
            if ($account->getUser() === $this->student) {
                $this->studentAccountId = $account->getId() ?? 0;
            } else {
                $this->teacherAccountId = $account->getId() ?? 0;
            }
        }
    }

    public function testStudentScreens(): void
    {
        $this->assertScreens($this->student, [
            '/' => 200,
            '/student-work' => 200,
            // The campus game. « Ma progression » exists for the student of a formation that plays;
            // the board of six levels is open to every role the feature is on for; the wording of
            // those levels is an administrator's screen; and the relevé is the teachers' - a class
            // stating its own attendance would not be a relevé.
            '/game' => 200,
            '/game/journal' => 200,
            '/game/levels' => 200,
            '/settings/game/levels' => 403,
            $this->statementsPath => 403,
            $this->gesturesPath => 403,
            // Declared engagement: the student files, a teacher of the class reviews.
            '/game/engagement/new' => 200,
            '/game/engagements' => 404,
            // « Leveling » - the student's own four-tab reading, from the profile menu.
            '/game/leveling' => 200,
            '/game/leveling/team' => 200,
            '/game/leveling/ranking' => 200,
            '/game/leveling/rules' => 200,
            '/settings/game/figures' => 403,
            // The catalogue is the teachers': a student reads their shelf, never the shelf's source.
            $this->rewardsPath => 403,
            // « Observation » is the administration's alone - it names every student beside their
            // index, which is the one thing the students' own ranking never does.
            $this->observationPath => 403,
            // Figures, ranking, teams. The ranking answers on the month running now; an earlier
            // month is the same screen with ?month=, and the year the same with ?scope=year.
            '/game/alias' => 200,
            // « Mon titre affiché » - the student's own choice among the titles of the levels they
            // have reached, in each filière they play in.
            '/game/title' => 200,
            '/game/ranking' => 200,
            '/game/ranking?scope=year' => 200,
            $this->gameSettingsPath => 403,
            // « Séquences de l'année » hands over to the single formation this student belongs to
            // rather than drawing a picker with one card in it (2026-08-17). The list still renders
            // for a student straddling two, and for the empty state.
            '/my/courses' => 302,
            // « Documents partagés » - open to the role, empty until a teacher shares something.
            '/my/shared-documents' => 200,
            '/my/applications' => 200,
            '/agenda' => 200,
            '/messages' => 200,
            '/tickets' => 200,
            // « Mes machines virtuelles » - open to every authenticated role and empty
            // until somebody holds an account on one; what may be *done* to a machine is the
            // GuestAccountVoter's answer, one machine at a time.
            '/my/machines' => 200,
            '/profile' => 200,
            // « Mon avatar »'s creation tunnel: every account draws one, outside any feature
            // (design/validated/quiz-tournament.md §16).
            '/profile/avatar/draw' => 200,
            // The Claude connector is a door of its own: a browser session opens nothing there, whatever
            // the role - only an OAuth access token does (App\Security\McpAccessTokenAuthenticator).
            '/mcp' => 401,
            '/about' => 200,
            '/help' => 200,
            '/changelog' => 200,
            // Open to every role on purpose: the source is public and the students are its readers.
            '/technical' => 200,
            // « Installer Formatool » (§13 of quiz-tournament.md): every role, outside the catalogue.
            '/install' => 200,
            // Jobboard. This base class opens the whole catalogue, so what is pinned here is the
            // role axis: a student may read the board (their own filière's offers, which is
            // JobboardPerimeterTest's business), and the two configuration screens are an
            // administrator's. That the feature ships **off for every role** is the matrix's
            // business and is pinned by FeatureDefaultsTest.
            '/jobboard' => 200,
            '/company-search' => 200,
            '/company-search/categories' => 403,
            '/enterprises' => 403,
            '/settings/jobboard/api' => 403,
            '/settings/jobboard/sources' => 403,
            '/settings/jobboard/import' => 403,
            '/settings/jobboard/history' => 403,
            '/technical/data-model' => 200,
            '/resources/mobile-app' => 200,
            // The documentation base is open to every account - what narrows it is the perimeter
            // and the visibility of each article, not the door.
            '/documentation' => 200,
            // Writing and the reading figures are not a reader's business.
            '/documentation/articles/new' => 403,
            '/documentation/manage/dashboard' => 403,
            '/documentation/manage/tags' => 403,
            // The wiki. /wiki/personal renders the invitation page rather than redirecting, since
            // nothing is created until its owner asks - that 200 is the consent rule holding.
            '/wiki' => 302,
            '/wiki/personal' => 200,
            '/wiki/shared' => 200,
            // Supervision and composing an audience are both teacher/staff business.
            '/wiki/students' => 403,
            '/wiki/new' => 403,
            // Both hand over to a screen scoped to the student's own program/mailbox.
            '/my/timetable' => 302,
            '/school-mail' => 302,
            // Teaching and back-office areas: a student must never get in.
            '/timetable' => 403,
            '/assignments' => 403,
            '/lesson-log' => 403,
            '/tools/gradebook' => 403,
            '/tools/quiz-live' => 403,
            // Outils › Concours live is a host's screen: a student plays from a contest's address.
            '/quiz-live' => 404,
            '/quiz-live/new' => 404,
            '/quiz-live/themes' => 404,
            '/tools/job-search-tracking' => 403,
            '/tools/quiz' => 403,
            // The word cloud is the one « Animer la classe » tool a student writes into, and the
            // picker is still not theirs: what they reach is /my/word-clouds/{id}, from the banner
            // on their dashboard. Piloting and writing are two doors, and this is the wrong one.
            '/tools/word-cloud' => 403,
            '/word-clouds' => 403,
            // They answer a feedback at /feedback/{code}, with or without an account.
            '/feedbacks' => 403,
            // They raise a paper card, and never open a screen.
            '/answer-cards' => 403,
            '/answer-cards/cards' => 403,
            // Collaborative documents: a student writes in the copies shared with them, from
            // Ressources, and never reaches the teachers' documents.
            '/collaborative-documents' => 403,
            '/collaborative-documents/new' => 403,
            '/my-collaborative-documents' => 200,
            // The frise of a supervised copy: the teachers of the formation and the staff read it,
            // never the student it is about.
            $this->timelinePath => 403,
            '/tools/videos' => 403,
            // No student library, and no entry point: what a student sees is unchanged - the file
            // inside the assignment, exactly as today (design/validated/file-library.md).
            '/tools/file-library' => 403,
            '/tools/file-library/trash' => 403,
            '/tools/file-library/search' => 403,
            // The quiz library's classement: the same door as the library itself.
            '/library/quiz' => 403,
            '/library/quiz/search' => 403,
            // « Lancer un quiz » from Quiz par classes: the launch screen with no quiz picked
            // yet. Same door as the library it draws its quizzes from.
            '/library/quiz/launch' => 403,
            '/library/quiz/import/assistant' => 403,
            '/library/quiz/import/batch' => 403,
            // The deployment banner's status route is public on purpose: the login screen polls
            // it, so somebody not yet logged in during a deploy gets told too.
            '/deployment/notice' => 200,
            // Outils > Sondages is the author's side: a student answers a survey, never writes one.
            '/surveys' => 403,
            '/surveys/templates' => 403,
            // The survey library's classement: the same door as the library itself.
            '/surveys/templates/search' => 403,
            '/surveys/campaigns' => 403,
            '/surveys/templates/new' => 403,
            // Their own door - open to every account, and empty until a campaign aims at them.
            '/my-surveys' => 200,
            '/progression' => 403,
            '/library/sequences' => 403,
            '/library/sequences/search' => 403,
            '/library/sequences/assistant' => 403,
            // Outils > Partages. A student is never a reader of a share, under any scope, and
            // neither is a tutor - the door says so once and ContentShareAccess says it again.
            '/shares' => 403,
            '/shares/mine' => 403,
            '/shares/catalog' => 403,
            '/help/manage' => 403,
            '/settings/configuration' => 403,
            '/settings/teaching' => 403,
            // Paramètres > Configuration > Aménagements - the catalogue of what may be granted to a
            // student with particular needs. Refused to the student side and to the teaching side
            // alike: who holds one is health-adjacent, and only the administration decides it.
            '/settings/structure/accommodations' => 403,
            // Paramètres › Pédagogique › Années scolaires › Importer (design/validated/school-year-import.md):
            // the access of the school-years tab, nothing wider.
            '/settings/structure/school-years/'.$this->program->getSchoolYear()?->getId().'/import' => 403,
            '/features' => 403,
            '/directory/users' => 403,
            '/ufa' => 403,
            '/ufa/list' => 403,
            '/ufa/enterprises' => 403,
            '/ufa/enterprises/siret-review' => 403,
            '/ufa/configuration/contract-import' => 403,
            '/ufa/configuration/emails' => 403,
            '/ufa/reminder-batches' => 403,
            '/ufa/reminder-batches/new' => 403,
            '/eco/parcours' => 403,
            '/eco/pwa-probe' => 403,
            // Dossiers documentaires. The two sides of the tool are two sets of routes, and this is
            // what keeps them apart: a cible reads « Mes dossiers » and nothing else, the whole
            // management side being gated to teachers and staff. What the *feature* delivers is a
            // separate question, and it delivers this to nobody - see FeatureDefaultsTest.
            '/my-dossiers' => 200,
            '/dossiers' => 403,
            '/dossiers/new' => 403,
            // Dossiers intervenants: the administration's screens are the UFA's, refused like the
            // rest of it. « Mes dossiers administratifs » asks for no role - being the intervenant
            // of a dossier is the whole right - so anybody reads it, as an empty list.
            '/ufa/teacher-dossiers' => 403,
            '/my-administrative-dossiers' => 200,
            // Portfolio: « Mon portfolio » exists only when a formation of the student runs it, and
            // the fixture's does not; the review side is the designated validateurs' - see
            // PortfolioAccessTest for both sides with a portfolio in place.
            '/my/portfolio' => 404,
            '/portfolios' => 404,
            '/settings/referentials' => 403,
        ]);
    }

    public function testTeacherScreens(): void
    {
        $this->assertScreens($this->teacher, [
            '/' => 200,
            // A teacher plays no game: they have no formation *as a student*, so their own screens
            // do not exist. The board of levels is a poster and stays open, and the relevé is
            // theirs.
            '/game' => 404,
            '/game/journal' => 404,
            '/game/levels' => 200,
            '/settings/game/levels' => 403,
            $this->statementsPath => 200,
            $this->gesturesPath => 200,
            // The council is the professeur principal's, and isProgramReferentTeacher() is
            // deliberately NOT staff-bypassed - a teacher of the class who does not carry the
            // referent remit does not get in, which is exactly what this row pins.
            // A teacher files nothing - they are nobody's student - and reviews everything.
            '/game/engagement/new' => 404,
            '/game/engagements' => 200,
            '/game/leveling' => 404,
            // The catalogue and the barème are the administration's while the game is being
            // settled (2026-08-28): a teacher gives gestures and holds relevés, and settles
            // nothing. Reopening either to the referent teacher is one line in each controller.
            $this->rewardsPath => 403,
            $this->observationPath => 403,
            '/game/alias' => 404,
            '/game/title' => 404,
            '/game/ranking' => 404,
            $this->gameSettingsPath => 403,
            // The course-space index is the student's own list of programs; a teacher reaches the
            // same sequences from their program screens instead.
            '/my/courses' => 403,
            // A teacher shares *from* their file library and reads the result back through the
            // file's utilisations; the student list is not their screen.
            '/my/shared-documents' => 403,
            '/timetable' => 200,
            '/assignments' => 200,
            '/progression' => 200,
            '/library/sequences' => 200,
            '/library/sequences/search' => 200,
            '/library/sequences/assistant' => 200,
            '/shares' => 200,
            '/shares/mine' => 200,
            '/shares/catalog' => 200,
            // Outils > Sondages - one entry serving teachers and staff alike, since the menu it
            // sits in is already gated on exactly those two.
            '/surveys' => 302,
            '/surveys/templates' => 200,
            '/surveys/templates/search' => 200,
            '/surveys/campaigns' => 200,
            '/surveys/templates/new' => 200,
            // Also a respondent: a teacher aimed at by a satisfaction survey has no travail à
            // faire, so this screen and the home card are their only door (§7.9).
            '/my-surveys' => 200,
            // The results screens hang off a campaign id, so an empty database answers 404 rather
            // than 403 - the door itself is pinned by SurveyVoterTest. What matters here is that
            // they are *reachable*: a 403 would mean the role lost access.
            '/surveys/campaigns/999999' => 404,
            '/surveys/campaigns/999999/responses' => 404,
            '/surveys/campaigns/999999/pending' => 404,
            '/surveys/campaigns/999999/export' => 404,
            '/surveys/campaigns/999999/replay' => 404,
            // The series screens, including the individual comparison - reachable only from the
            // wave comparison, never from the menu, but a route all the same (§7.15).
            '/surveys/series/999999' => 404,
            '/surveys/series/999999/individual' => 404,
            '/agenda' => 200,
            '/messages' => 200,
            '/tickets' => 200,
            // « Mes machines virtuelles » - open to every authenticated role and empty
            // until somebody holds an account on one; what may be *done* to a machine is the
            // GuestAccountVoter's answer, one machine at a time.
            '/my/machines' => 200,
            '/profile' => 200,
            // « Mon avatar »'s creation tunnel: every account draws one, outside any feature
            // (design/validated/quiz-tournament.md §16).
            '/profile/avatar/draw' => 200,
            '/mcp' => 401,
            '/about' => 200,
            '/help' => 200,
            '/changelog' => 200,
            // Open to every role on purpose: the source is public and the students are its readers.
            '/technical' => 200,
            '/install' => 200,
            // Jobboard: the board is readable, the keys handed to the collecting agent are not a
            // teacher's business.
            '/jobboard' => 200,
            '/company-search' => 200,
            '/company-search/categories' => 403,
            '/enterprises' => 200,
            '/enterprises/import' => 403,
            '/settings/jobboard/api' => 403,
            '/settings/jobboard/sources' => 403,
            '/settings/jobboard/import' => 403,
            '/settings/jobboard/history' => 403,
            '/technical/data-model' => 200,
            '/resources/mobile-app' => 200,
            // A teacher reads the base and writes in it, on their own perimeter; the reading
            // figures and the tag referential stay staff/admin business.
            '/documentation' => 200,
            '/documentation/articles/new' => 200,
            '/documentation/manage/dashboard' => 403,
            '/documentation/manage/tags' => 403,
            // The wiki, supervision side included: a teacher reads every student wiki, and
            // composes extra ones.
            '/wiki' => 302,
            '/wiki/personal' => 200,
            '/wiki/shared' => 200,
            '/wiki/students' => 200,
            '/wiki/new' => 200,
            // Student-only screens.
            '/my/timetable' => 403,
            '/student-work' => 403,
            '/school-mail' => 403,
            '/my/applications' => 403,
            // The cahier de texte asks for no class at all - it lists the teacher's own séances of
            // the week, every class together, and an empty week is a state of the screen rather
            // than a redirect.
            '/lesson-log' => 200,
            // The class pickers of the Outils menu. They render rather than redirect here
            // because Program::$visibility defaults to StaffAdmin, which puts the fixture's own
            // class out of findAllForTeacher's reach: the picker has nothing to offer and says so
            // (toolsNoVisibleClassMessage). A 403 would be the regression - having no class to
            // work on is a setting on the class, not a permission the teacher lacks.
            '/tools/gradebook' => 200,
            // The old picker's address now hands over to the contests list, which asks for no class.
            '/tools/quiz-live' => 302,
            '/quiz-live' => 200,
            '/quiz-live/new' => 200,
            '/quiz-live/themes' => 200,
            '/tools/job-search-tracking' => 200,
            // The old picker hands over to the clouds list, which asks for no class (2026-11-12).
            '/tools/word-cloud' => 302,
            '/word-clouds' => 200,
            '/word-clouds/new' => 200,
            '/feedbacks' => 200,
            '/feedbacks/new' => 200,
            '/answer-cards' => 200,
            '/answer-cards/cards' => 200,
            '/collaborative-documents' => 200,
            '/collaborative-documents/new' => 200,
            '/my-collaborative-documents' => 403,
            // Not a picker: the cross-class quiz list renders whatever the viewer teaches, empty
            // included, so it answers 200 rather than handing over to a class.
            '/tools/quiz' => 200,
            // The frise of a supervised copy - a teacher of the formation reads it.
            $this->timelinePath => 200,
            // Same reading: the video list shows what the viewer owns, empty included.
            '/tools/videos' => 200,
            // The library is personal and lazily created: an account with no file has an empty
            // library rather than a missing one, so these render rather than hand over.
            '/tools/file-library' => 200,
            '/tools/file-library/trash' => 200,
            '/tools/file-library/search' => 200,
            '/library/quiz' => 200,
            '/library/quiz/search' => 200,
            '/library/quiz/launch' => 200,
            '/library/quiz/import/assistant' => 200,
            // No batch in the session, so the batch verification screen sends the teacher back to
            // the paste step rather than rendering an empty rail.
            '/library/quiz/import/batch' => 302,
            '/deployment/notice' => 200,
            '/help/manage' => 403,
            '/settings/configuration' => 403,
            '/settings/teaching' => 403,
            '/settings/structure/accommodations' => 403,
            // Paramètres › Pédagogique › Années scolaires › Importer (design/validated/school-year-import.md):
            // the access of the school-years tab, nothing wider.
            '/settings/structure/school-years/'.$this->program->getSchoolYear()?->getId().'/import' => 403,
            '/features' => 403,
            '/settings/groups' => 403,
            '/settings/groups/hierarchy' => 403,
            '/directory/users' => 403,
            '/ufa' => 403,
            '/ufa/list' => 403,
            '/ufa/enterprises' => 403,
            '/ufa/enterprises/siret-review' => 403,
            '/ufa/configuration/contract-import' => 403,
            '/ufa/configuration/emails' => 403,
            '/ufa/reminder-batches' => 403,
            '/ufa/reminder-batches/new' => 403,
            '/eco/parcours' => 403,
            '/eco/pwa-probe' => 403,
            // Dossiers documentaires: a teacher composes one, and reads « Mes dossiers » as an
            // empty list - the cible screens are open to whoever a dossier names, and a dossier
            // names nobody here.
            '/dossiers' => 200,
            '/dossiers/new' => 200,
            '/my-dossiers' => 200,
            // Dossiers intervenants: a teacher is the one the pieces are asked *of*. They read
            // their own under « Mes dossiers administratifs » - an empty list here - and nothing of
            // the administration's side, models included (tests/Functional/TeacherDossierTest.php
            // pins the 404 on somebody else's dossier).
            '/ufa/teacher-dossiers' => 403,
            '/ufa/teacher-dossiers/templates' => 403,
            '/ufa/teacher-dossiers/new' => 403,
            '/my-administrative-dossiers' => 200,
            // Portfolio: a teacher nobody designated has no « Portfolios » at all (a 404, not a
            // refusal), and the référentiels are the administration's.
            '/portfolios' => 404,
            '/settings/referentials' => 403,
        ]);
    }

    public function testAdminScreens(): void
    {
        $this->assertScreens($this->admin, [
            '/' => 200,
            // The wording of the six levels is the administrator's, and the thresholds are nobody's:
            // they live in code, common to the whole establishment. Staff reach every formation's
            // teaching screens - isProgramTeacher() bypasses for them.
            '/game' => 404,
            '/game/levels' => 200,
            '/settings/game/levels' => 200,
            '/settings/game/figures' => 200,
            $this->statementsPath => 200,
            $this->gesturesPath => 200,
            '/game/engagement/new' => 404,
            '/game/engagements' => 200,
            '/game/leveling' => 404,
            $this->rewardsPath => 200,
            $this->observationPath => 200,
            '/game/alias' => 404,
            '/game/title' => 404,
            '/game/ranking' => 404,
            $this->gameSettingsPath => 200,
            '/settings/configuration' => 200,
            '/settings/teaching' => 200,
            '/settings/structure/accommodations' => 200,
            // Paramètres › Pédagogique › Années scolaires › Importer (design/validated/school-year-import.md):
            // the access of the school-years tab, nothing wider.
            '/settings/structure/school-years/'.$this->program->getSchoolYear()?->getId().'/import' => 200,
            // Groups are admin-only, deliberately stricter than the rest of Settings - see
            // App\Controller\SettingsGroupsController's own note.
            '/settings/groups' => 200,
            '/settings/groups/hierarchy' => 200,
            // Paramètres > Fonctionnalités, and the derogation list one of its counters leads to.
            // Admin-only and carrying no feature guard of their own on purpose: no setting made
            // here may close the screen the settings are made on
            // (design/validated/feature-access.md §8.8).
            '/features' => 200,
            '/features/agenda/overrides' => 200,
            '/directory/users' => 200,
            '/ufa' => 200,
            '/ufa/list' => 200,
            '/ufa/enterprises' => 200,
            // The SIRET queue hands over to the first employer « à confirmer », or back to the list.
            '/ufa/enterprises/siret-review' => 302,
            // The grouped screen became the reminder batches; its address leads there.
            '/ufa/reminders' => 301,
            '/ufa/reminder-batches' => 200,
            '/ufa/reminder-batches/new' => 200,
            '/ufa/configuration/contract-import' => 200,
            '/ufa/configuration/emails' => 200,
            '/ufa/teacher-dossiers' => 200,
            '/ufa/teacher-dossiers/templates' => 200,
            '/ufa/teacher-dossiers/new' => 200,
            '/my-administrative-dossiers' => 200,
            '/eco/parcours' => 200,
            '/eco/pwa-probe' => 200,
            '/assignments' => 200,
            '/progression' => 200,
            '/library/sequences' => 200,
            '/library/sequences/search' => 200,
            '/library/sequences/assistant' => 200,
            '/shares' => 200,
            '/shares/mine' => 200,
            '/shares/catalog' => 200,
            // Outils > Sondages - one entry serving teachers and staff alike, since the menu it
            // sits in is already gated on exactly those two.
            '/surveys' => 302,
            '/surveys/templates' => 200,
            '/surveys/templates/search' => 200,
            '/surveys/campaigns' => 200,
            '/surveys/templates/new' => 200,
            // Also a respondent: a teacher aimed at by a satisfaction survey has no travail à
            // faire, so this screen and the home card are their only door (§7.9).
            '/my-surveys' => 200,
            // The results screens hang off a campaign id, so an empty database answers 404 rather
            // than 403 - the door itself is pinned by SurveyVoterTest. What matters here is that
            // they are *reachable*: a 403 would mean the role lost access.
            '/surveys/campaigns/999999' => 404,
            '/surveys/campaigns/999999/responses' => 404,
            '/surveys/campaigns/999999/pending' => 404,
            '/surveys/campaigns/999999/export' => 404,
            '/surveys/campaigns/999999/replay' => 404,
            // The series screens, including the individual comparison - reachable only from the
            // wave comparison, never from the menu, but a route all the same (§7.15).
            '/surveys/series/999999' => 404,
            '/surveys/series/999999/individual' => 404,
            '/agenda' => 200,
            '/messages' => 200,
            '/tickets' => 200,
            // « Mes machines virtuelles » - open to every authenticated role and empty
            // until somebody holds an account on one; what may be *done* to a machine is the
            // GuestAccountVoter's answer, one machine at a time.
            '/my/machines' => 200,
            '/profile' => 200,
            // « Mon avatar »'s creation tunnel: every account draws one, outside any feature
            // (design/validated/quiz-tournament.md §16).
            '/profile/avatar/draw' => 200,
            '/mcp' => 401,
            '/about' => 200,
            '/help' => 200,
            '/changelog' => 200,
            // Open to every role on purpose: the source is public and the students are its readers.
            '/technical' => 200,
            '/install' => 200,
            // Jobboard. The administrator has every feature by construction, so the board opens
            // even though nobody is delivered it - and the two configuration screens are theirs
            // alone: the ingestion keys, and the manual import of a file of offers.
            '/jobboard' => 200,
            '/company-search' => 200,
            '/company-search/categories' => 200,
            '/enterprises' => 200,
            '/enterprises/hostings/choose' => 200,
            '/enterprises/import' => 200,
            '/settings/jobboard/api' => 200,
            '/settings/jobboard/sources' => 200,
            '/settings/jobboard/import' => 200,
            '/settings/jobboard/history' => 200,
            '/technical/data-model' => 200,
            // Writing the help is an admin's job, and only an admin's.
            '/help/manage' => 200,
            // The whole documentation base, its figures and its vocabulary.
            '/documentation' => 200,
            '/documentation/articles/new' => 200,
            '/documentation/manage/dashboard' => 200,
            '/documentation/manage/reads' => 200,
            '/documentation/manage/never-read' => 200,
            '/documentation/manage/tags' => 200,
            '/wiki' => 302,
            '/wiki/personal' => 200,
            '/wiki/shared' => 200,
            '/wiki/students' => 200,
            '/wiki/new' => 200,
            // The cahier de texte lists whoever is looking at their own séances, staff included -
            // it hands over to no class.
            '/lesson-log' => 200,
            // Staff pick a class first, so these hand over to the program-scoped screen.
            '/tools/gradebook' => 302,
            '/tools/quiz-live' => 302,
            '/quiz-live' => 200,
            '/quiz-live/new' => 200,
            '/tools/job-search-tracking' => 302,
            '/tools/word-cloud' => 302,
            '/word-clouds' => 200,
            '/feedbacks' => 200,
            '/answer-cards' => 200,
            '/answer-cards/cards' => 200,
            '/collaborative-documents' => 200,
            '/tools/quiz' => 200,
            // Staff read the frise too: StructureAccessChecker::isProgramTeacher() bypasses for them.
            $this->timelinePath => 200,
            '/tools/videos' => 200,
            // An admin holding ROLE_ADMIN also *owns* a library - that is the first row of the
            // access table, not the narrow "somebody else's quota" one.
            '/tools/file-library' => 200,
            '/tools/file-library/trash' => 200,
            '/library/quiz' => 200,
            '/library/quiz/search' => 200,
            '/library/quiz/launch' => 200,
            '/library/quiz/import/assistant' => 200,
            '/library/quiz/import/batch' => 302,
            '/deployment/notice' => 200,
            // An admin is neither enrolled nor teaching, so the two personal timetables stay shut.
            '/my/timetable' => 403,
            '/timetable' => 403,
            '/student-work' => 403,
            // Dossiers documentaires, the role the feature is delivered to on the day it ships.
            '/dossiers' => 200,
            '/dossiers/new' => 200,
            // « Mes dossiers » is not an administrator's screen in any useful sense - they are a
            // cible of nothing - but it renders, empty, like every other personal screen here.
            '/my-dossiers' => 200,
            // Portfolio, the role it is delivered to on the day it ships: the référentiels and the
            // class view (reading - deciding needs a designation, see PortfolioAccessTest).
            '/settings/referentials' => 200,
            '/settings/referentials/new' => 200,
            '/settings/referentials/rncp' => 200,
            '/portfolios' => 302,
            '/portfolios/classes' => 200,
        ]);
    }

    /**
     * The screens that edit the training referential (TSF). Program-scoped, unlike the table above,
     * so they are asserted here rather than folded into it - and they are the whole point of
     * pinning a role: a teacher must not reach a program's referential settings.
     *
     * Every tab of the UFA formation area is listed, not just the one being worked on: they share
     * one shell and their content partials get edited together, which is exactly how the
     * certification zone once shipped breaking a tab no test knew about.
     */
    public function testReferentialScreens(): void
    {
        $programId = $this->program->getId();

        $screens = [
            sprintf('/programs/%d/settings/skill-groups', $programId),
            sprintf('/ufa/programs/%d', $programId),
            sprintf('/ufa/programs/%d/tutors', $programId),
            // The certification rides the denomination tab rather than one of its own.
            sprintf('/ufa/programs/%d/denomination', $programId),
            // The booklet's « Équipe pédagogique », free text, and the panel that adds a line.
            sprintf('/ufa/programs/%d/teaching-team', $programId),
            sprintf('/ufa/programs/%d/teaching-team/new', $programId),
            sprintf('/ufa/programs/%d/contract-modalities', $programId),
            sprintf('/ufa/programs/%d/exam-modalities', $programId),
            // The two tabs the UFA team was given so it would stop having to walk through
            // Paramétrage: the calendar upload, and the referential under its own name.
            sprintf('/ufa/programs/%d/documents', $programId),
            sprintf('/ufa/programs/%d/skills', $programId),
            '/ufa/configuration/training-center',
        ];

        $this->assertScreens($this->admin, array_fill_keys($screens, 200));
        $this->assertScreens($this->teacher, array_fill_keys($screens, 403));
        $this->assertScreens($this->student, array_fill_keys($screens, 403));

        // The Documents tab's own doors onto its two files: a screen that frames one, and the two
        // routes that serve them. They are readable by exactly whoever may open the tab - the
        // alternance calendar has a published route elsewhere that reads a VisibilityLevel, but
        // *these* answer to the class guard alone. 404 for the admin because this program carries
        // neither file, 403 for everyone else - the guard answers before the action ever looks for
        // one.
        $documentFiles = [
            sprintf('/ufa/programs/%d/documents/calendar/view', $programId),
            sprintf('/ufa/programs/%d/documents/timetable/view', $programId),
            sprintf('/ufa/programs/%d/documents/calendar/pdf', $programId),
            sprintf('/ufa/programs/%d/documents/timetable/pdf', $programId),
        ];
        $this->assertScreens($this->admin, array_fill_keys($documentFiles, 404));
        $this->assertScreens($this->teacher, array_fill_keys($documentFiles, 403));
        $this->assertScreens($this->student, array_fill_keys($documentFiles, 403));
    }

    public function testTutorScreens(): void
    {
        // An external apprenticeship tutor sees almost nothing: their own alternance area, and the
        // few screens open to every account. Anything else must answer 403 - see
        // project_livret_alternant_tutor_access.
        $this->assertScreens($this->tutor, [
            '/' => 302,
            // Dossiers documentaires: nothing of the management side, and « Mes dossiers » as the
            // empty list every account gets - a tutor is a cible of nothing, and the day somebody
            // wants to collect a paper from one, that is a decision, not an oversight.
            '/dossiers' => 403,
            '/dossiers/new' => 403,
            '/my-dossiers' => 200,
            // The game stays between the student, their class and their teachers - a tutor reads
            // none of it (§1, « aucune vue tuteur ni famille »).
            '/game' => 404,
            '/game/levels' => 200,
            '/settings/game/levels' => 403,
            $this->statementsPath => 403,
            $this->gesturesPath => 403,
            '/game/engagement/new' => 404,
            '/game/engagements' => 404,
            '/game/leveling' => 404,
            $this->rewardsPath => 403,
            $this->observationPath => 403,
            '/game/alias' => 404,
            '/game/title' => 404,
            '/game/ranking' => 404,
            $this->gameSettingsPath => 403,
            '/agenda' => 200,
            '/messages' => 200,
            '/tickets' => 200,
            // « Mes machines virtuelles » - open to every authenticated role and empty
            // until somebody holds an account on one; what may be *done* to a machine is the
            // GuestAccountVoter's answer, one machine at a time.
            '/my/machines' => 200,
            '/profile' => 200,
            // « Mon avatar »'s creation tunnel: every account draws one, outside any feature
            // (design/validated/quiz-tournament.md §16).
            '/profile/avatar/draw' => 200,
            '/mcp' => 401,
            '/about' => 200,
            // Open to every account, and empty for anyone no article is addressed to: there is
            // nothing to protect in the help, only content written for someone else.
            '/help' => 200,
            '/changelog' => 200,
            // Open to every role on purpose: the source is public and the students are its readers.
            '/technical' => 200,
            '/install' => 200,
            // Jobboard: with the catalogue open the door is open, and what a tutor then reads is
            // nothing at all - they belong to no formation, so their perimeter is empty. An empty
            // board rather than a 404: the feature exists, it simply has nothing for them.
            '/jobboard' => 200,
            '/company-search' => 200,
            '/enterprises' => 403,
            '/settings/jobboard/api' => 403,
            '/settings/jobboard/sources' => 403,
            '/settings/jobboard/import' => 403,
            '/settings/jobboard/history' => 403,
            '/technical/data-model' => 200,
            '/resources/mobile-app' => 200,
            // Same door as everyone else: a tutor reaches the base and finds it empty for as
            // long as the annuaire gives them no perimeter group (see DocumentationAccess).
            '/documentation' => 200,
            '/documentation/articles/new' => 403,
            '/documentation/manage/dashboard' => 403,
            // The wiki excludes outside accounts entirely - no wiki of their own, never a member,
            // never a reader. Same posture as messaging, and the reason the menu hides it too.
            '/wiki' => 403,
            '/wiki/personal' => 403,
            '/wiki/shared' => 403,
            '/wiki/students' => 403,
            '/wiki/new' => 403,
            '/student-work' => 403,
            '/timetable' => 403,
            '/my/timetable' => 403,
            '/assignments' => 403,
            '/progression' => 403,
            '/library/sequences' => 403,
            '/library/sequences/search' => 403,
            '/library/sequences/assistant' => 403,
            // A tutor may be *targeted* by a survey - « Mes sondages » is their door, and their
            // only one (design/validated/surveys.md §11). The author's side is shut.
            '/my-surveys' => 200,
            '/surveys' => 403,
            '/surveys/templates' => 403,
            // The survey library's classement: the same door as the library itself.
            '/surveys/templates/search' => 403,
            '/surveys/campaigns' => 403,
            '/surveys/templates/new' => 403,
            '/shares' => 403,
            '/shares/mine' => 403,
            '/shares/catalog' => 403,
            '/tools/quiz-live' => 403,
            '/quiz-live' => 404,
            '/tools/job-search-tracking' => 403,
            '/tools/quiz' => 403,
            // An external tutor is not a teacher of the formation: the frise is closed to them too.
            $this->timelinePath => 403,
            '/tools/videos' => 403,
            // ROLE_TUTOR is excluded from the library entirely, as it is from the wiki and from
            // messaging (design/validated/file-library.md, "Who has a library").
            '/tools/file-library' => 403,
            '/tools/file-library/trash' => 403,
            '/tools/file-library/search' => 403,
            // The quiz library's classement: the same door as the library itself.
            '/library/quiz' => 403,
            '/library/quiz/search' => 403,
            '/library/quiz/launch' => 403,
            '/library/quiz/import/assistant' => 403,
            '/help/manage' => 403,
            '/settings/configuration' => 403,
            '/settings/teaching' => 403,
            '/settings/structure/accommodations' => 403,
            // Paramètres › Pédagogique › Années scolaires › Importer (design/validated/school-year-import.md):
            // the access of the school-years tab, nothing wider.
            '/settings/structure/school-years/'.$this->program->getSchoolYear()?->getId().'/import' => 403,
            '/features' => 403,
            '/directory/users' => 403,
            '/ufa' => 403,
            '/ufa/list' => 403,
            '/ufa/enterprises' => 403,
            '/ufa/enterprises/siret-review' => 403,
            '/ufa/configuration/contract-import' => 403,
            '/ufa/configuration/emails' => 403,
            '/ufa/reminder-batches' => 403,
            '/ufa/reminder-batches/new' => 403,
            '/eco/parcours' => 403,
            '/eco/pwa-probe' => 403,
        ]);
    }

    /**
     * One route per feature that §4 of design/validated/feature-access.md switches **off** by
     * default, asserted for each of the four roles.
     *
     * This table is the cheapest place in the repository to see that a role gained or lost an
     * access by accident, and it is the counterpart to FeatureCoverageTest: that one proves every
     * route belongs to a feature, this one proves the guard actually answers.
     *
     * The expected code is **404**, not 403, everywhere - an extinguished screen does not exist, it
     * is not forbidden (§7.1). Where a role would already have been refused on its own merits, the
     * 403 comes first (access_control runs before the controller is even resolved) and the line
     * says so; the ones that read 404 are the ones this system is answering.
     *
     * An admin is asserted separately, below: they must keep **everything**, whatever the matrix
     * says, and that is what makes switching a feature off a safe gesture.
     */
    public function testExtinguishedFeaturesAnswerNotFound(): void
    {
        $this->switchOffEveryRole(
            Feature::Agenda,
            Feature::Announcements,
            Feature::Documentation,
            Feature::Help,
            Feature::Timetable,
            Feature::FileLibrary,
            Feature::ContentSharing,
            Feature::CourseSpace,
            Feature::SharedDocuments,
            Feature::LessonLog,
            Feature::GradebookEntry,
            Feature::GradebookStudent,
            Feature::Directory,
            Feature::Messaging,
            Feature::SignupLists,
            Feature::Eco,
            Feature::WordCloud,
            Feature::Feedback,
            Feature::AnswerCards,
            Feature::CollaborativeDocuments,
        );

        // A 403 here would mean the role was refused before the feature was ever read, which is a
        // different answer to a different question - and the line would then prove nothing.
        $this->assertScreens($this->student, [
            '/agenda' => 404,
            '/documentation' => 404,
            '/help' => 404,
            '/my/courses' => 404,
            '/my/shared-documents' => 404,
            '/messages' => 404,
            '/signup-lists' => 404,
            '/my-collaborative-documents' => 404,
        ]);

        $this->assertScreens($this->teacher, [
            '/agenda' => 404,
            '/documentation' => 404,
            '/help' => 404,
            '/timetable' => 404,
            '/tools/file-library' => 404,
            '/tools/word-cloud' => 404,
            '/feedbacks' => 404,
            '/answer-cards' => 404,
            '/collaborative-documents' => 404,
            '/lesson-log' => 404,
            '/tools/gradebook' => 404,
            '/shares' => 404,
            '/messages' => 404,
        ]);

        // The tutor keeps their own doors - none of the features above is theirs - and loses the
        // ones that were switched off for everybody.
        $this->assertScreens($this->tutor, [
            '/agenda' => 404,
            '/documentation' => 404,
            '/messages' => 404,
            '/my-surveys' => 200,
        ]);
    }

    /**
     * The first thing to check, and the reason the whole design is safe to deploy: with every
     * feature switched off on every role, an admin still reads everything.
     */
    public function testAnAdminKeepsEverythingWhateverTheMatrixSays(): void
    {
        $this->switchOffEveryRole(...Feature::cases());

        $this->assertScreens($this->admin, [
            '/agenda' => 200,
            '/documentation' => 200,
            '/help' => 200,
            '/messages' => 200,
            '/directory/users' => 200,
            '/tools/file-library' => 200,
            '/features' => 200,
            '/eco/parcours' => 200,
            '/eco/pwa-probe' => 200,
            '/ufa' => 200,
            '/ufa/list' => 200,
            '/shares' => 200,
        ]);
    }

    /**
     * A derogation reopens a screen **for that person alone** - the other half of « une
     * fonctionnalité s'éteint pour un rôle, et se rallume pour une personne ».
     */
    public function testADerogationReopensAScreenForOnePersonOnly(): void
    {
        $this->switchOffEveryRole(Feature::Agenda);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(new UserFeatureAccess($this->student, Feature::Agenda, FeatureAccessState::Enabled));
        $entityManager->flush();

        $this->assertScreens($this->student, ['/agenda' => 200]);
        // Same role, same matrix, no derogation: nothing changed for them.
        $this->assertScreens($this->teacher, ['/agenda' => 404]);
    }

    /**
     * Switches these features off for every managed role.
     *
     * Updates the row when there already is one rather than inserting blindly: the matrix is seeded
     * by the migration the empty `_test` schema replays, so every pair already exists here - which
     * is also what production looks like.
     */
    private function switchOffEveryRole(Feature ...$features): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $repository = $entityManager->getRepository(FeatureRoleSetting::class);

        foreach ($features as $feature) {
            foreach (Feature::managedRoles() as $role) {
                $existing = $repository->findOneBy(['feature' => $feature, 'role' => $role]);

                if (null === $existing) {
                    $entityManager->persist(new FeatureRoleSetting($feature, $role, false));

                    continue;
                }

                $existing->setEnabled(false);
            }
        }

        $entityManager->flush();
    }

    /**
     * The Proxmox console. Asserted on its own rather than folded into the tables above, and it is
     * the one place in this file that is genuinely load-bearing rather than merely useful.
     *
     * /infrastructure appears in no menu at all - that is a frozen decision of its design, so no
     * screen anywhere links to it and nobody would notice by clicking that a role had gained
     * access. This table is the only thing that would. It also pins **staff**, who are not in the
     * fixtures above: they reach /settings and /directory, and the natural mistake when widening
     * this area later is to let them in here too. They must not - starting and stopping a
     * hypervisor's machines is not administrative work.
     */
    /**
     * Co-animation: the second formateur named on a progression reaches the same screens as its
     * owner, the PDF export included (design/validated/co-animation.md).
     *
     * The paths are built rather than listed in the tables above because they carry the
     * progression's id, but they go through the same assertScreens() helper - a co-animator whose
     * right stops one screen short of the export is precisely the half-shipped state this design
     * warns about, and only an HTTP request says whether it happened.
     *
     * The export's expected code is read off the OWNER rather than hard-coded, so the assertion
     * stays about co-animation: whether Gotenberg answers in this environment is not what is being
     * pinned here - that the two teachers get the same answer is.
     */
    public function testCoAnimatorReachesTheSharedProgression(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $coTeacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER', 'ROLE_CAMPUS'], 'smoke.coteacher');
        $this->program->addTeacher($coTeacher);

        // A Topic needs its group: topic_group_id is NOT NULL, which is the timetable import's own
        // shape (a matière belongs to a "groupe de matières" of the class).
        $topicGroup = new TopicGroup('Groupe de matières de test', $this->program);
        $topicGroup->setCreatedBy($this->admin);
        $entityManager->persist($topicGroup);

        $topic = new Topic('Matière co-animée', $this->program, $topicGroup);
        $topic->addTeacher($this->teacher);
        $topic->setCreatedBy($this->admin);
        $entityManager->persist($topic);

        $progression = new Progression($topic, $this->teacher);
        $progression->addCoTeacher($coTeacher);
        $entityManager->persist($progression);
        $entityManager->flush();

        $show = '/progression/'.$progression->getId();
        $export = $show.'/export.pdf';

        $this->client->loginUser($this->teacher);
        $this->client->request('GET', $export);
        $ownerExportCode = $this->client->getResponse()->getStatusCode();

        $this->assertScreens($this->teacher, [
            '/progression/management' => 200,
            $show => 200,
            $export => $ownerExportCode,
        ]);

        $this->assertScreens($coTeacher, [
            '/progression/management' => 200,
            $show => 200,
            $export => $ownerExportCode,
        ]);

        // The door is a link on this progression, never a property of the class: a colleague who
        // teaches the same class and was named on nothing still gets nothing.
        $stranger = $this->createUser(['ROLE_USER', 'ROLE_TEACHER', 'ROLE_CAMPUS'], 'smoke.otherteacher');
        $this->program->addTeacher($stranger);
        $entityManager->flush();

        $this->assertScreens($stranger, [
            '/progression/management' => 200,
            $show => 403,
            $export => 403,
        ]);
    }

    public function testInfrastructureIsAdminOnly(): void
    {
        $screens = [
            '/infrastructure',
            '/infrastructure/hosts',
            '/infrastructure/hosts/new',
            // Machines et Images ne sont plus les écrans d'un hôte : ils lisent tous les
            // hôtes déclarés, donc ils ont une URL fixe et ont leur place ici.
            '/infrastructure/guests',
            '/infrastructure/images',
            '/infrastructure/operations',
            '/infrastructure/ip-ranges',
            '/infrastructure/ip-ranges/new',
            '/infrastructure/batches',
            '/infrastructure/batches/new',
            // Le journal des consoles : la trace d'une porte qui ouvre un shell root-capable, donc
            // aussi fermée que le reste de l'espace - et pas même ouverte au personnel.
            '/infrastructure/console-sessions',
        ];

        $this->assertScreens($this->admin, array_fill_keys($screens, 200));

        $staff = $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.staff');
        $staffLead = $this->createUser(['ROLE_USER', 'ROLE_STAFF-LEAD'], 'smoke.stafflead');

        foreach ([$this->student, $this->teacher, $this->tutor, $staff, $staffLead] as $user) {
            $this->assertScreens($user, array_fill_keys($screens, 403));
        }
    }

    /**
     * The class import. Asserted on its own for the same reason as the Proxmox console above: the
     * rest of Annuaire is open to staff, and this one screen is not.
     *
     * That asymmetry is the whole point and the easiest thing to undo by accident - widening the
     * directory area later, or folding this controller's #[IsGranted] into the one the other
     * directory screens share, would hand thirty accounts on a click to a role that is meant to
     * go on creating them one at a time. Nothing in the interface would show it: the button is
     * rendered under the same condition, so it would simply appear.
     *
     * The batch route is pinned with an id nobody holds: an admin must get a 404 (the route exists
     * and its \d+ requirement keeps `check`, `confirm` and `template.csv` out of it), and everybody
     * else a 403 - refused before the controller ever looks for the row.
     */
    public function testClassImportIsAdminOnly(): void
    {
        $this->assertScreens($this->admin, [
            '/directory/users/class-import' => 200,
            '/directory/users/class-import/template.csv' => 200,
            // Nothing parked in the session yet: back to step ① rather than an empty analysis.
            '/directory/users/class-import/check' => 302,
            '/directory/users/class-import/999999' => 404,
        ]);

        $staff = $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.import.staff');
        $staffLead = $this->createUser(['ROLE_USER', 'ROLE_STAFF-LEAD'], 'smoke.import.stafflead');

        $refused = [
            '/directory/users/class-import' => 403,
            '/directory/users/class-import/template.csv' => 403,
            '/directory/users/class-import/check' => 403,
            '/directory/users/class-import/999999' => 403,
        ];

        foreach ([$this->student, $this->teacher, $this->tutor, $staff, $staffLead] as $user) {
            $this->assertScreens($user, $refused);
        }
    }

    /**
     * The laptop inventory import. Asserted on its own because it is the one laptop screen that
     * writes a whole box of machines on a single click, and because its access is a *copy* of the
     * area's - a copy is exactly what drifts.
     *
     * Same three roles as the rest of « Ordinateurs portables », no wider: adding thirty machines
     * to the inventory is the same act as « Ajouter un ordinateur », done thirty times. A teacher
     * or a student is refused before the controller runs at all.
     */
    public function testLaptopImportFollowsTheLaptopsArea(): void
    {
        $screens = [
            '/laptops/import' => 200,
            '/laptops/import/template.csv' => 200,
            // Nothing parked in the session yet: back to step ① rather than an empty analysis.
            '/laptops/import/check' => 302,
            '/laptops/import/result' => 302,
        ];

        $staff = $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.laptop.staff');
        $staffLead = $this->createUser(['ROLE_USER', 'ROLE_STAFF-LEAD'], 'smoke.laptop.stafflead');

        foreach ([$this->admin, $staff, $staffLead] as $user) {
            $this->assertScreens($user, $screens);
        }

        $refused = array_fill_keys(array_keys($screens), 403);

        foreach ([$this->student, $this->teacher, $this->tutor] as $user) {
            $this->assertScreens($user, $refused);
        }
    }

    /**
     * Gestion > Matériel: kept by the administration and the technical support, and by nobody
     * else. The support-tech account is the one worth pinning - it is delivered nothing by default
     * (App\Enum\Feature::ROLES_WITHOUT_DEFAULTS) and this is the first area of Gestion it reaches.
     */
    public function testEquipmentIsKeptByTheAdministrationAndTheSupport(): void
    {
        $screens = [
            '/equipment' => 200,
            '/equipment/types/new' => 200,
            '/equipment/labels' => 200,
            '/equipment/settings' => 200,
            '/equipment/report' => 200,
            '/equipment/reorder' => 200,
            '/equipment/reorder?all=1' => 200,
            // The PDF export goes through Gotenberg, a second container: not asserted here.
            '/equipment/reorder/export.csv' => 200,
            '/equipment/stocktakes' => 200,
            '/equipment/stocktakes/999999' => 404,
            // Not a code at all: handed back to the stock list, filtered by name.
            '/equipment/search?q=souris' => 302,
            '/equipment/types/999999' => 404,
            '/equipment/items/999999' => 404,
        ];

        $staff = $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.equipment.staff');
        $staffLead = $this->createUser(['ROLE_USER', 'ROLE_STAFF-LEAD'], 'smoke.equipment.stafflead');
        $support = $this->createUser(['ROLE_USER', 'ROLE_SUPPORT-TECH'], 'smoke.equipment.support');

        foreach ([$this->admin, $staff, $staffLead, $support] as $user) {
            $this->assertScreens($user, $screens);
        }

        $refused = array_fill_keys(['/equipment', '/equipment/types/new', '/equipment/labels', '/equipment/settings', '/equipment/report', '/equipment/reorder', '/equipment/reorder/export.csv', '/equipment/stocktakes'], 403);

        foreach ([$this->student, $this->teacher, $this->tutor] as $user) {
            $this->assertScreens($user, $refused);
        }
    }

    /**
     * The « Exporter » button of the two class lists, whose routes carry two guards rather than one
     * and are therefore worth a table of their own: the `IsGranted` says staff and admin, and
     * App\Enum\Feature::ClassListExports says whether the establishment runs the exports at all.
     *
     * The émargement PDF is deliberately absent: it goes through Gotenberg, which is a second
     * container, and a smoke test that needs one proves the wrong thing when it fails. What the
     * guards do is the same on both routes - they are the same two attributes on the same class.
     */
    public function testClassListExportsAreStaffAndAdminOnly(): void
    {
        $programId = $this->program->getId();
        $csv = [
            sprintf('/programs/%d/students/list.csv', $programId) => 200,
            sprintf('/programs/%d/teachers/list.csv', $programId) => 200,
        ];

        $this->assertScreens($this->admin, $csv);
        $this->assertScreens($this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.export.staff'), $csv);
        $this->assertScreens($this->createUser(['ROLE_USER', 'ROLE_STAFF-LEAD'], 'smoke.export.stafflead'), $csv);

        // A 403, not a 404: the fixture opens the whole catalogue, so the feature is on and it is
        // the role that refuses.
        $refused = array_map(static fn (): int => 403, $csv);
        foreach ([$this->student, $this->teacher, $this->tutor] as $user) {
            $this->assertScreens($user, $refused);
        }

        // The other half of the rule, and the one that says the two guards are not the same
        // question: an establishment that has not switched the exports on answers a staff member a
        // 404 - the screen does not exist - where a student is refused a screen that does.
        $this->switchOffEveryRole(Feature::ClassListExports);
        $this->assertScreens(
            $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.export.staff.off'),
            array_map(static fn (): int => 404, $csv),
        );
    }

    /**
     * Section > Formation > « Livrets d'alternance »: read by the teachers of a formation in
     * alternance (staff bypassed, as for every « teacher of this class » question), refused to its
     * students and to a tutor - and absent, 404, from a formation that carries no alternance
     * modality, which is what the fixture is until the second half of this method.
     * tests/Functional/ProgramInternshipBookletsTest.php pins the rest: the menu entry, a teacher
     * of another class, and that the screen only reads.
     */
    public function testTheClassBookletsAreReadByTheTeachersOfAFormationInAlternance(): void
    {
        $list = sprintf('/programs/%d/internship-booklets', $this->program->getId());

        foreach ([$this->admin, $this->teacher, $this->student, $this->tutor] as $user) {
            $this->assertScreens($user, [$list => 404]);
        }

        // Read again rather than reused: the requests above rebooted the kernel, and the fixture's
        // own objects are no longer managed by this entity manager.
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $program = $entityManager->find(Program::class, $this->program->getId());
        self::assertInstanceOf(Program::class, $program);
        $modality = new Modality('Alternance', '#1b6ec2');
        $modality->setIsAlternance(true);
        $modality->setCreatedBy($entityManager->find(User::class, $this->admin->getId()));
        $entityManager->persist($modality);
        $program->addModality($modality);
        $entityManager->flush();

        $this->assertScreens($this->admin, [$list => 200]);
        $this->assertScreens($this->teacher, [$list => 200]);
        $this->assertScreens($this->student, [$list => 403]);
        $this->assertScreens($this->tutor, [$list => 403]);
    }

    /**
     * Outils > École Directe is tried by administrators alone for now: a teacher is refused like
     * everybody else - and with the feature off an administrator still keeps it, as everything.
     */
    public function testEcoleDirecteIsAdminOnlyForNow(): void
    {
        $this->assertScreens($this->admin, ['/ecole-directe' => 200]);

        foreach ([$this->teacher, $this->student, $this->tutor, $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.ed.staff')] as $user) {
            $this->assertScreens($user, ['/ecole-directe' => 403]);
        }

        $this->switchOffEveryRole(Feature::EcoleDirecte);
        $this->assertScreens($this->admin, ['/ecole-directe' => 200]);
    }

    /**
     * The virtual board (design/validated/tableau-virtuel.md, §2): a teacher's tool, under
     * class_tools - a student and a tutor are delivered nothing, so the screen does not exist for
     * them. And a board is its owner's alone: an administrator opening a teacher's board gets the
     * 404 of a board that does not exist, not a 403.
     */
    public function testTheVirtualBoardIsItsOwnersAlone(): void
    {
        $this->assertScreens($this->teacher, ['/tools/boards' => 200]);
        $this->assertScreens($this->admin, ['/tools/boards' => 200]);
        $this->assertScreens($this->student, ['/tools/boards' => 404]);
        $this->assertScreens($this->tutor, ['/tools/boards' => 404]);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $board = new ClassBoard(
            $entityManager->getReference(User::class, $this->teacher->getId()),
            'Tableau du smoke test',
            $entityManager->getReference(Program::class, $this->program->getId()),
        );
        $entityManager->persist($board);
        $entityManager->flush();
        $path = '/tools/boards/'.$board->getId();

        $this->assertScreens($this->teacher, [$path => 200]);
        $this->assertScreens($this->admin, [$path => 404]);
        $this->assertScreens($this->student, [$path => 404]);
    }

    /**
     * « Plans de classe » (design/validated/plans-de-classe.md): a teacher's tool - the
     * administration has the list too, students and tutors have no screen at all. A plan is its
     * author's: an administrator asking for a teacher's plan gets the 404 of a plan that does not
     * exist. The feature ships off for every role, the administrator alone keeping the list.
     */
    public function testSeatingPlansAreATeachersTool(): void
    {
        $this->assertScreens($this->teacher, ['/tools/seating-plans' => 200]);
        $this->assertScreens($this->admin, ['/tools/seating-plans' => 200]);
        $this->assertScreens($this->student, ['/tools/seating-plans' => 404]);
        $this->assertScreens($this->tutor, ['/tools/seating-plans' => 404]);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $plan = new SeatingPlan(
            $entityManager->getReference(User::class, $this->teacher->getId()),
            $entityManager->getReference(Program::class, $this->program->getId()),
            'Plan du smoke test',
            null,
            'B204',
            SeatingPlanDocument::forRoom((new SeatingRoomTemplates())->rows())->toArray(),
        );
        $entityManager->persist($plan);
        $entityManager->flush();
        $path = '/tools/seating-plans/'.$plan->getId();

        $this->assertScreens($this->teacher, [$path => 200, $path.'/print' => 200]);
        $this->assertScreens($this->admin, [$path => 404, $path.'/print' => 404]);
        $this->assertScreens($this->student, [$path => 404]);
    }

    /**
     * The CRM des inscriptions: the feature alone decides who has it, whatever the role. It ships off
     * for every role - the administrator, who has everything, keeping the screens - and an unlit
     * CRM does not exist for anybody else.
     */
    public function testTheCrmBelongsToWhoeverTheFeatureIsLitFor(): void
    {
        $screens = ['/crm' => 200, '/crm/settings' => 200, '/crm/settings?tab=pieces' => 200];
        $this->assertScreens($this->admin, $screens);
        $this->assertScreens($this->teacher, $screens);

        $this->switchOffEveryRole(Feature::Crm);
        $this->assertScreens($this->admin, $screens);
        $this->assertScreens($this->teacher, ['/crm' => 404, '/crm/settings' => 404]);
        $this->assertScreens($this->student, ['/crm' => 404]);
        $this->assertScreens($this->tutor, ['/crm' => 404]);
    }

    /**
     * « Murs collaboratifs » (design/design_handoff_murs_collaboratifs): both sides of the room have
     * walls of their own - a tutor has none, the screen does not exist for them. A wall is opened
     * by its owner and by whoever it was shared with: an administrator asking for a teacher's wall
     * gets the 404 of a wall that does not exist. And the feature ships off for every role: with
     * the line unlit, the administrator is the only one left with the screen.
     */
    public function testWallsBelongToThoseTheyWereOpenedTo(): void
    {
        $this->assertScreens($this->teacher, ['/walls' => 200, '/walls?tab=shared' => 200, '/walls?tab=' => 200, '/walls/new' => 200]);
        $this->assertScreens($this->student, ['/walls' => 200, '/walls/new' => 200]);
        $this->assertScreens($this->admin, ['/walls' => 200, '/walls/new' => 200]);
        $this->assertScreens($this->tutor, ['/walls' => 404, '/walls/new' => 404]);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $wall = new Wall($entityManager->getReference(User::class, $this->teacher->getId()), 'Mur du smoke test', WallFormat::Columns);
        $wall->addProgram($entityManager->getReference(Program::class, $this->program->getId()));
        $entityManager->persist($wall);
        $entityManager->flush();
        $path = '/walls/'.$wall->getId();

        // Its history is its creator's alone, whoever else the wall is open to.
        $this->assertScreens($this->teacher, [$path => 200, $path.'/history' => 200]);
        $this->assertScreens($this->student, [$path => 200, $path.'/history' => 404]);
        $this->assertScreens($this->admin, [$path => 404, $path.'/history' => 404]);
        $this->assertScreens($this->tutor, [$path => 404, $path.'/history' => 404]);

        // Public, it has an address of its own: whoever has walls is sent on to the wall itself,
        // anybody else - an outside account here - reads it there. Its QR code is its creator's.
        $this->assertScreens($this->teacher, [$path.'/qr' => 404]);
        $shared = static::getContainer()->get(EntityManagerInterface::class)->find(Wall::class, $wall->getId());
        self::assertNotNull($shared);
        $shared->makePublic('SMQKE2');
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->assertScreens($this->teacher, [$path.'/qr' => 200, '/wall' => 200, '/wall/SMQKE2' => 302]);
        $this->assertScreens($this->student, [$path.'/qr' => 404, '/wall/SMQKE2' => 302]);
        $this->assertScreens($this->admin, [$path => 200, $path.'/qr' => 404, '/wall/SMQKE2' => 302]);
        $this->assertScreens($this->tutor, [$path => 404, $path.'/qr' => 404, '/wall/SMQKE2' => 200, '/wall/NXNE22' => 404]);

        // « Murs étudiants » is a teacher's screen: it lists the classes one teaches, and an
        // administrator who does not teach has none to read - for them it does not exist.
        $this->assertScreens($this->teacher, ['/walls/students' => 200, '/walls/students?class=' => 200]);
        $this->assertScreens($this->admin, ['/walls/students' => 404]);
        $this->assertScreens($this->student, ['/walls/students' => 404]);
        $this->assertScreens($this->tutor, ['/walls/students' => 404]);

        $this->switchOffEveryRole(Feature::Walls);
        $this->assertScreens($this->teacher, ['/walls' => 404, '/walls/students' => 404, $path => 404]);
        $this->assertScreens($this->student, ['/walls' => 404, $path => 404]);
        $this->assertScreens($this->tutor, ['/wall/SMQKE2' => 404]);
        $this->assertScreens($this->admin, ['/walls' => 200]);
    }

    /**
     * « Cours en ligne », the author's side (design/validated/cours-en-ligne.md, §3): a teacher's
     * tool under online_courses - a student and a tutor are delivered nothing. A course is its
     * author's alone: an administrator opening a teacher's card gets the 404 of a course that does
     * not exist. The public pages have a test of their own (OnlineCoursePublicPagesTest).
     */
    public function testOnlineCoursesAreWrittenByTheirAuthorAlone(): void
    {
        $screens = ['/tools/online-courses', '/tools/online-courses/new', '/tools/online-courses/page', '/tools/online-courses/tags', '/tools/online-courses/paths', '/tools/online-courses/paths/new'];

        $this->assertScreens($this->teacher, array_fill_keys($screens, 200));
        $this->assertScreens($this->admin, array_fill_keys($screens, 200));
        $this->assertScreens($this->student, array_fill_keys($screens, 404));
        $this->assertScreens($this->tutor, array_fill_keys($screens, 404));

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $course = new OnlineCourse($entityManager->getReference(User::class, $this->teacher->getId()), 'Cours du smoke test', 'cours-du-smoke-test');
        $entityManager->persist($course);
        $entityManager->flush();
        $card = '/tools/online-courses/'.$course->getId();

        $this->assertScreens($this->teacher, [$card => 200, $card.'/materials/new/pdf' => 200, $card.'/materials/new/nope' => 404]);
        $this->assertScreens($this->admin, [$card => 404, $card.'/materials/new/pdf' => 404]);
        $this->assertScreens($this->student, [$card => 404]);
    }

    /**
     * Following a learning path (design/validated/cours-en-ligne.md, §10) asks for an account and
     * nothing more: « Mes parcours » answers every role the feature is lit for, an empty list
     * included. LearningPathFollowTest pins the rest - the plan, the doors, the follow-up.
     */
    public function testMyLearningPathsAnswerEveryAccount(): void
    {
        foreach ([$this->student, $this->teacher, $this->admin, $this->tutor] as $user) {
            $this->assertScreens($user, ['/paths' => 200]);
        }
    }

    /**
     * The console, one line per role - and the student's line is the one this table exists for.
     *
     * `/console/{id}` is reached *through an account*, so the id here is a real GuestAccount owned
     * by the person in question: a 403 on a missing row would prove nothing. The four verdicts are
     * the whole access rule of the feature:
     *
     *   - a **student** who owns the account is refused, because they do not teach the class. They
     *     already have a shell on that machine - their own - and a console opens on `moncampus`,
     *     which has sudo.
     *   - an **administrator** is refused *here*, and that is deliberate: their door is
     *     /infrastructure, guarded by access_control. The voter has no ROLE_STAFF bypass and must
     *     never gain one.
     *   - a **tutor** has no account at all, so there is nothing to be refused about - 403 too.
     *   - a **teacher** of the class who owns the account gets in.
     */
    public function testOnlyATeacherOfTheClassOpensAConsoleOnItsMachines(): void
    {
        $this->assertScreens($this->student, ['/console/'.$this->studentAccountId => 403]);
        $this->assertScreens($this->tutor, ['/console/'.$this->studentAccountId => 403]);
        $this->assertScreens($this->admin, ['/console/'.$this->studentAccountId => 403]);
        $this->assertScreens($this->admin, ['/console/'.$this->teacherAccountId => 403]);
        // The teacher's own account on the same machine: the door opens. The screen it lands on
        // says the machine has no known address, because this fixture allocates none - which is a
        // console refusing for the right reason, not a door refusing.
        $this->assertScreens($this->teacher, ['/console/'.$this->teacherAccountId => 200]);

        // « Mes extraits de commande » suit la même porte : c'est la moitié personnelle de la
        // palette d'une console, et un étudiant n'en ouvre aucune.
        $this->assertScreens($this->teacher, ['/console/snippets' => 200]);
        $this->assertScreens($this->admin, ['/console/snippets' => 200]);
        $this->assertScreens($this->student, ['/console/snippets' => 403]);
        $this->assertScreens($this->tutor, ['/console/snippets' => 403]);
    }

    /**
     * Le mur de consoles : la classe entière, en lecture seule.
     *
     * Il suit les deux portes de la console sans en inventer une troisième — enseignant de la
     * formation du lot, ou administrateur — et rien d'autre. Un étudiant du lot n'y entre pas : ce
     * qu'il verrait, c'est l'écran de ses camarades.
     */
    public function testTheConsoleWallFollowsTheSameTwoDoors(): void
    {
        $wall = '/console/batch/'.$this->batchId;

        $this->assertScreens($this->teacher, [$wall => 200]);
        $this->assertScreens($this->admin, [$wall => 200]);
        $this->assertScreens($this->student, [$wall => 403]);
        $this->assertScreens($this->tutor, [$wall => 403]);
    }

    /**
     * Désactiver et réactiver un compte : `ROLE_ADMIN` et personne d'autre.
     *
     * Une ligne par rôle, et les deux lignes qui comptent sont celles du personnel : tout le reste
     * de l'Annuaire leur est ouvert (`access_control` sur `^/directory`), et le contrôleur porte le
     * même `#[IsGranted]` à trois rôles que ses voisins. Ce qui tient la porte, ce sont les deux
     * `isGranted('ROLE_ADMIN')` écrits à l'intérieur des deux actions — exactement le genre de
     * garde qu'une harmonisation de contrôleur fait disparaître sans que rien ne se voie.
     *
     * En POST, parce que les deux routes n'existent qu'en POST : un GET répondrait 405 à
     * l'administrateur et masquerait la question. Le sondage du bandeau et le « Réessayer » suivent
     * la même porte — le premier dit d'un compte s'il est fermé et par qui, le second dépose une
     * demande dans la file de l'annuaire.
     */
    public function testDeactivatingAnAccountIsAdminOnly(): void
    {
        $staff = $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.deact.staff');
        $staffLead = $this->createUser(['ROLE_USER', 'ROLE_STAFF-LEAD'], 'smoke.deact.stafflead');
        $target = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'smoke.deact.target');
        $targetId = $target->getId();

        foreach ([$this->student, $this->teacher, $this->tutor, $staff, $staffLead] as $user) {
            foreach (['deactivate', 'reactivate', 'change-login'] as $action) {
                // No CSRF token on purpose: the role check runs first, so a 403 here is the role's.
                $this->client->loginUser($user);
                $this->client->request('POST', '/directory/users/'.$targetId.'/'.$action);

                self::assertSame(403, $this->client->getResponse()->getStatusCode(), \sprintf(
                    'POST %s as %s must be refused.',
                    $action,
                    implode('/', $user->getRoles()),
                ));
            }
        }

        self::assertNull(
            static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->find($targetId)?->getInactiveDate(),
            'Not one of those requests may have gone through.',
        );

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/directory/users');
        $this->client->request('POST', '/directory/users/'.$targetId.'/deactivate', [
            '_token' => $this->csrfToken('directory_user_deactivate'),
        ]);

        self::assertSame(302, $this->client->getResponse()->getStatusCode());

        // Le sondage du bandeau et la disponibilité d'un login : 200 pour l'administrateur, 403
        // pour tous les autres. La seconde répond « ce login est-il pris ? », ce qui est une
        // question sur l'annuaire entier, pas sur la fiche ouverte.
        $polling = [
            '/directory/users/'.$targetId.'/account-status' => 200,
            '/directory/users/'.$targetId.'/login-availability?login=quelquun' => 200,
            // Le journal, et son point d'alimentation. Il est dans l'Annuaire, ouvert au personnel,
            // et lui ne l'est pas : c'est toute la raison d'un contrôleur à part.
            '/directory/accounts' => 200,
            '/directory/accounts/data' => 200,
            // Les filtres du bandeau soumettent « Toutes » en chaîne vide, ce qui répondait 400
            // partout où un getInt() lisait la valeur. QueryValue est ce qui l'en empêche ici.
            '/directory/accounts/data?action=&state=' => 200,
        ];
        $this->assertScreens($this->admin, $polling);
        foreach ([$this->student, $this->teacher, $this->tutor, $staff, $staffLead] as $user) {
            $this->assertScreens($user, array_fill_keys(array_keys($polling), 403));
        }

        // Re-read rather than trusted: a request in between may well have cleared the manager, so
        // the object this test still holds is not necessarily the row the controller wrote.
        $reloaded = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)
            ->find($targetId);
        self::assertNotNull($reloaded?->getInactiveDate(), 'The administrator, and only the administrator, closes the account.');
    }

    /**
     * The serious games (design/validated/serious-games.md §3): a student plays once the module is lit
     * for them and the game's targeting reaches their class (design/validated/quiz-tournament.md
     * §14), an adult once the module and the game are lit for their role; a student reaches the
     * games through « Jouer » (/play, §15), the adults through Ressources. The teachers of the class read the class and its students; another student is
     * nobody's to read but their own teachers'. A tutor gets nothing anywhere, and the staff reads
     * no student by name. The statistics of every game are read by every teacher - a class of
     * theirs or not - and the administrator, never by the staff (design/validated/serious-games-neko-con.md §6).
     */
    public function testSeriousGamesArePlayedByAddressAndReadByTheTeachersOfTheClass(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $game = (new SeriousGame('observatoire', 'L’Observatoire'))->setPublished(true);
        $entityManager->persist($game);
        $entityManager->persist(new SeriousGameRoleSetting($game, 'ROLE_TEACHER', true));
        $game->addTargetProgram($this->program);
        $stranger = $this->createUser(['ROLE_USER', 'ROLE_STUDENT', 'ROLE_CAMPUS'], 'smoke.stranger');
        $staff = $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.staff');
        $entityManager->flush();

        $class = '/serious-games/results/'.$this->program->getId().'/observatoire';
        $studentCard = '/serious-games/results/student/'.$this->student->getId();
        $strangerCard = '/serious-games/results/student/'.$stranger->getId();
        $own = ['/serious-games' => 200, '/serious-games/me' => 200, '/serious-games/play/observatoire' => 200];

        $this->assertScreens($this->student, $own + ['/play' => 200, '/serious-games/play/nope' => 404, '/serious-games/results' => 404, $class => 404, $strangerCard => 404]);
        $this->assertScreens($this->teacher, $own + ['/play' => 404, '/serious-games/results' => 200, $class => 200, $studentCard => 200, $strangerCard => 404]);
        $targeting = '/settings/serious-games/observatoire/students';
        $this->assertScreens($this->admin, $own + ['/play' => 404, '/serious-games/results' => 200, $class => 200, $studentCard => 200, $strangerCard => 200, '/settings/serious-games' => 200, $targeting => 200]);
        $this->assertScreens($staff, ['/serious-games' => 404, '/serious-games/results' => 200, $class => 404, $studentCard => 404, '/settings/serious-games' => 404, $targeting => 404]);
        $this->assertScreens($stranger, ['/play' => 404, '/serious-games' => 404, '/serious-games/play/observatoire' => 404]);
        $this->assertScreens($this->tutor, array_fill_keys(array_keys($own), 404) + ['/play' => 404, '/serious-games/results' => 404, $class => 404, $studentCard => 404]);
        // The editor moved to « Mon profil » (design/validated/quiz-tournament.md §16): its old
        // address sends everybody there, module lit or not.
        foreach ([$this->student, $this->teacher, $this->tutor, $staff] as $user) {
            $this->assertScreens($user, ['/serious-games/avatar' => 301]);
        }
        $this->assertScreens($this->teacher, ['/settings/serious-games' => 403, $targeting => 403]);
        $this->assertScreens($this->student, [$targeting => 403]);

        $stats = ['/serious-games/stats' => 200, '/serious-games/stats?game=observatoire&program='.$this->program->getId() => 200];
        $this->assertScreens($this->teacher, $stats);
        $this->assertScreens($this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'smoke.other.teacher'), $stats);
        $this->assertScreens($this->admin, $stats);
        $this->assertScreens($this->student, ['/serious-games/stats' => 404]);
        $this->assertScreens($staff, ['/serious-games/stats' => 404]);
        $this->assertScreens($this->tutor, ['/serious-games/stats' => 404]);

        // The student's door is « Jouer » in their bar, the teacher's Ressources, read off the home page.
        $this->client->loginUser($this->student);
        $this->client->request('GET', '/');
        self::assertStringContainsString('href="/play"', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('href="/serious-games"', (string) $this->client->getResponse()->getContent());
        $this->client->loginUser($this->teacher);
        $this->client->request('GET', '/');
        self::assertStringContainsString('href="/serious-games"', (string) $this->client->getResponse()->getContent());

        // The targeting emptied: the module no longer exists for students.
        $entityManager->getConnection()->executeStatement('DELETE FROM serious_game_program');
        $this->assertScreens($this->student, ['/play' => 404, '/serious-games' => 404, '/serious-games/play/observatoire' => 404]);

        // The module switched off: nobody but the administrator plays.
        $this->switchOffEveryRole(Feature::SeriousGames);
        $this->assertScreens($this->teacher, ['/serious-games' => 404, '/serious-games/results' => 404]);
        $this->assertScreens($this->admin, ['/serious-games' => 200]);
    }

    /**
     * The quiz tournaments (design/validated/quiz-tournament.md §2 and §3): the standings are read by
     * the students the targeting reaches, the teachers of a targeted class and the staff once the
     * tournament is opened, by the administrators always; a tutor reads nothing. « Mes défis » is a
     * student's alone (§7), « Mes duels » too; a duel, its result and its correction are its two
     * players' alone (QuizTournamentChallengesTest, QuizTournamentDuelTest). Creating, editing and
     * opening is the administrators' alone (Paramètres › Pédagogique › Tournois) - the staff reach
     * Paramètres but find no such screen. A closed tournament is nobody else's to see. A round in class
     * (§8) is opened by a teacher of a targeted class and projected by them alone - administrators
     * included get a 404 (QuizTournamentRoundsTest); its card is a student's. A student reaches them
     * from « Jouer » (/play, §15), a pure student's page (PlayHubTest).
     */
    public function testQuizTournamentsAreReadByThoseTheyReachAndRunByTheAdministrators(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $opened = new QuizTournament('Tournoi RGPD', new \DateTimeImmutable('-1 week'), new \DateTimeImmutable('+2 months'), QuizTournamentPalette::Lavender, $this->admin);
        $opened->addTargetProgram($this->program)->open($this->admin, new \DateTimeImmutable('-1 week'));
        $closed = new QuizTournament('Tournoi réseau', new \DateTimeImmutable('-1 week'), new \DateTimeImmutable('+2 months'), QuizTournamentPalette::Mint, $this->admin);
        $closed->addTargetProgram($this->program);
        $entityManager->persist($opened);
        $entityManager->persist($closed);
        $staff = $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'smoke.tournament.staff');
        $rival = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'smoke.tournament.rival');
        // A duel without questions: over as soon as one of its players opens it.
        $duel = new QuizTournamentDuel($opened, $this->student, $rival, QuizTournamentDuelOrigin::Challenge, 1, new \DateTimeImmutable('-1 minute'), 1000, 1000, false, false);
        $entityManager->persist($duel);
        $round = new QuizTournamentRound($opened, $this->program, $this->teacher, new \DateTimeImmutable('-5 minutes'));
        $entityManager->persist($round);
        $entityManager->flush();

        $page = '/tournaments/'.$opened->getId();
        $newRound = $page.'/rounds/new';
        $roundPage = $page.'/rounds/'.$round->getId();
        $roundEntry = $page.'/round-entry';
        $duels = $page.'/duels';
        $duelPage = $duels.'/'.$duel->getId();
        $closedPage = '/tournaments/'.$closed->getId();
        $edit = '/settings/tournaments/'.$opened->getId().'/edit';

        $challenges = $page.'/challenges';
        $this->assertScreens($this->student, ['/play' => 200, '/tournaments' => 200, $page => 200, $challenges => 200, $duels => 200, $duelPage => 302, $duelPage.'/result' => 200, $duelPage.'/correction' => 200, $closedPage => 404, $closedPage.'/challenges' => 404, $closedPage.'/duels' => 404, '/settings/tournaments' => 403, $newRound => 404, $roundPage => 404, $roundPage.'/board' => 404, $roundEntry => 200]);
        $this->assertScreens($this->teacher, ['/play' => 404, '/tournaments' => 200, $page => 200, $challenges => 404, $duels => 404, $duelPage.'/result' => 404, $closedPage => 404, '/settings/tournaments' => 403, $edit => 403, $newRound => 200, $roundPage => 200, $roundPage.'/board' => 200, $roundEntry => 404]);
        $this->assertScreens($staff, ['/tournaments' => 200, $page => 200, $challenges => 404, $duels => 404, $duelPage.'/result' => 404, $closedPage => 404, '/settings/tournaments' => 404, '/settings/tournaments/new' => 404, $edit => 404, $newRound => 404, $roundPage => 404]);
        $this->assertScreens($this->tutor, ['/tournaments' => 200, $page => 404, $challenges => 404, $duels => 404, $duelPage.'/result' => 404, '/settings/tournaments' => 403, $newRound => 404, $roundPage => 404]);
        $this->assertScreens($this->admin, ['/tournaments' => 200, $page => 200, $challenges => 404, $duels => 404, $duelPage => 404, $duelPage.'/result' => 404, $closedPage => 200, '/settings/tournaments' => 200, '/settings/tournaments/new' => 200, $edit => 200, $newRound => 404, $roundPage => 404]);

        // The feature switched off: nobody but the administrator finds a tournament.
        $this->switchOffEveryRole(Feature::QuizTournaments);
        $this->assertScreens($this->student, ['/play' => 404, '/tournaments' => 404, $page => 404, $challenges => 404, $duels => 404, $duelPage.'/result' => 404, $roundEntry => 404]);
        $this->assertScreens($this->teacher, [$newRound => 404, $roundPage => 404]);
        $this->assertScreens($this->admin, ['/tournaments' => 200, '/settings/tournaments' => 200]);
    }
}
