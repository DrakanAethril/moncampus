<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Enterprise;
use App\Entity\InternshipEvaluationPeriod;
use App\Entity\InternshipLivretEngagement;
use App\Entity\InternshipStudentEvaluation;
use App\Entity\InternshipTutorEvaluation;
use App\Entity\InternshipTutorLink;
use App\Entity\Modality;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\ContractTypeCode;
use App\Repository\InternshipTutorLinkRepository;
use App\Service\AlternanceListStep;
use App\Service\AlternanceListSteps;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The « Étape » filter of the UFA list keeps the alternances standing at that step - the status
 * resolver's decision, read for a whole formation at once - and the list stays in surname order.
 * When the next signature is the centre's own, the row offers « Signer », straight to it.
 */
class UfaDashboardStepFilterTest extends FunctionalTestCase
{
    private EntityManagerInterface $entityManager;
    private User $author;
    private Program $program;
    private Enterprise $enterprise;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->author = $this->createUser(['ROLE_USER', 'ROLE_ADMIN'], 'step.author');
        $this->program = $this->createProgram([], [], $this->author);
        $this->enterprise = new Enterprise('ACME');
        $this->enterprise->setCreatedBy($this->author);
        $this->entityManager->persist($this->enterprise);
    }

    public function testEachAlternanceStandsAtItsOwnStep(): void
    {
        $nothingSigned = $this->alternance('zola', 'Émile', 'Zola');
        $tutorSigned = $this->alternance('adam', 'Paul', 'Adam', tutor: true);
        $centerWaiting = $this->alternance('blum', 'Léon', 'Blum', tutor: true, student: true);
        $firstBilan = $this->alternance('curie', 'Marie', 'Curie', tutor: true, student: true, center: true);
        $terminated = $this->alternance('dumas', 'Alex', 'Dumas');
        $terminated->setInactiveDate(new \DateTimeImmutable('-1 day'));

        $period = new InternshipEvaluationPeriod($this->program);
        $period->setName('Bilan d’automne')
            ->setStartDate(new \DateTimeImmutable('-1 month'))
            ->setEndDate(new \DateTimeImmutable('+1 month'));
        $period->setCreatedBy($this->author);
        $this->entityManager->persist($period);
        $this->entityManager->flush();

        $keys = static::getContainer()->get(AlternanceListSteps::class)->keysForProgram($this->program);

        self::assertSame([
            $nothingSigned->getId() => 'engagement_tutor',
            $tutorSigned->getId() => 'engagement_student',
            $centerWaiting->getId() => 'engagement_center',
            $firstBilan->getId() => 'tutor:1',
        ], $keys);
    }

    public function testTheListKeepsOnlyTheChosenStepInSurnameOrder(): void
    {
        $this->alternance('zola', 'Émile', 'Zola');
        $this->alternance('adam', 'Paul', 'Adam');
        $this->alternance('blum', 'Léon', 'Blum', tutor: true);
        $this->entityManager->flush();

        $step = AlternanceListStep::fromKey('engagement_tutor');
        self::assertNotNull($step);
        $ids = static::getContainer()->get(AlternanceListSteps::class)->tutorLinkIdsAt([$this->program], $step);
        $repository = static::getContainer()->get(InternshipTutorLinkRepository::class);

        self::assertSame(2, $repository->countForDashboard([$this->program], false, null, null, false, $ids));
        self::assertSame(
            ['adam', 'zola'],
            array_map(
                static fn (InternshipTutorLink $link): string => (string) $link->getStudent()?->getUsername(),
                $repository->findDashboardPage([$this->program], false, null, null, false, 0, 50, $ids),
            ),
        );
        self::assertSame(0, $repository->countForDashboard([$this->program], false, null, null, false, []));
    }

    public function testARowWaitingOnTheCentreOffersToSignStraightAway(): void
    {
        $modality = (new Modality('Alternance', '#445566'))->setIsAlternance(true);
        $modality->setCreatedBy($this->author);
        $this->entityManager->persist($modality);
        $this->program->addModality($modality);

        $engagementWaiting = $this->alternance('blum', 'Léon', 'Blum', tutor: true, student: true);
        $bilanWaiting = $this->alternance('curie', 'Marie', 'Curie', tutor: true, student: true, center: true);
        $tutorTurn = $this->alternance('zola', 'Émile', 'Zola', tutor: true, student: true, center: true);
        // An engagement is overdue as soon as it is waited on: nobody has signed this one.
        $overdue = $this->alternance('adam', 'Paul', 'Adam');

        $period = new InternshipEvaluationPeriod($this->program);
        $period->setName('Bilan d’automne')
            ->setStartDate(new \DateTimeImmutable('-1 month'))
            ->setEndDate(new \DateTimeImmutable('+1 month'));
        $period->setCreatedBy($this->author);
        $this->entityManager->persist($period);

        $tutorEvaluation = new InternshipTutorEvaluation($bilanWaiting, $period);
        $tutorEvaluation->setSignedAt(new \DateTimeImmutable('-2 days'));
        $tutorEvaluation->setCreatedBy($this->author);
        $this->entityManager->persist($tutorEvaluation);
        $student = $bilanWaiting->getStudent();
        self::assertNotNull($student);
        $studentEvaluation = new InternshipStudentEvaluation($student, $this->program, $period);
        $studentEvaluation->setSignedAt(new \DateTimeImmutable('-1 day'));
        $studentEvaluation->setCreatedBy($this->author);
        $this->entityManager->persist($studentEvaluation);
        $this->entityManager->flush();

        $this->client->loginUser($this->author);
        $this->client->request('GET', '/ufa?formation='.$this->program->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(\sprintf('a[href="/ufa/alternances/%d/engagement"]', $engagementWaiting->getId()), 'Signer');
        // A bilan's Signer skips the three reading steps: it lands on the closing signature.
        self::assertSelectorTextContains(\sprintf('a[href="/ufa/alternances/%d/periods/%d/supervisor/remarques"]', $bilanWaiting->getId(), $period->getId()), 'Signer');
        // Signing comes in addition: the booklet can still be read without signing it.
        self::assertSelectorExists(\sprintf('td.text-end a[href="/ufa/alternances/%d/booklet"]', $engagementWaiting->getId()));
        self::assertSelectorExists(\sprintf('td.text-end a[href="/ufa/alternances/%d/booklet"]', $bilanWaiting->getId()));
        // Relancer comes in addition too, and never on a row only the centre has to sign.
        self::assertSelectorTextContains(\sprintf('td.text-end a.text-warning[href="/ufa/alternances/%d"]', $overdue->getId()), 'Relancer');
        self::assertSelectorExists(\sprintf('td.text-end a[href="/ufa/alternances/%d/booklet"]', $overdue->getId()));
        self::assertSelectorNotExists(\sprintf('td.text-end a.text-warning[href="/ufa/alternances/%d"]', $engagementWaiting->getId()));
        self::assertSelectorNotExists(\sprintf('a[href="/ufa/alternances/%d/engagement"]', $tutorTurn->getId()));
        self::assertSelectorNotExists(\sprintf('a[href^="/ufa/alternances/%d/periods/"]', $tutorTurn->getId()));
    }

    private function alternance(string $username, string $firstname, string $lastname, bool $tutor = false, bool $student = false, bool $center = false): InternshipTutorLink
    {
        $alternant = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], $username);
        $alternant->setFirstname($firstname);
        $alternant->setLastname($lastname);
        $this->program->addStudent($alternant);

        $tutorLink = new InternshipTutorLink($this->program);
        $tutorLink->setStudent($alternant)
            ->setTutor($this->createUser(['ROLE_USER', 'ROLE_TUTOR'], 'tutor.'.$username))
            ->setEnterprise($this->enterprise)
            ->setContractStartDate(new \DateTimeImmutable('-2 months'))
            ->setContractEndDate(new \DateTimeImmutable('+1 year'))
            ->setContractType(ContractTypeCode::Apprentissage);
        $tutorLink->setCreatedBy($this->author);
        $this->entityManager->persist($tutorLink);

        $engagement = new InternshipLivretEngagement($tutorLink);
        $engagement->setSignedTutorAt($tutor ? new \DateTimeImmutable() : null)
            ->setSignedStudentAt($student ? new \DateTimeImmutable() : null)
            ->setSignedCenterAt($center ? new \DateTimeImmutable() : null);
        $engagement->setCreatedBy($this->author);
        $this->entityManager->persist($engagement);
        $this->entityManager->flush();

        return $tutorLink;
    }
}
