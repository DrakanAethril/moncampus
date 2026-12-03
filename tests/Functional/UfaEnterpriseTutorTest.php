<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Enterprise;
use App\Entity\InternshipTutorLink;
use App\Entity\User;
use App\Enum\ContractTypeCode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The tutor's sheet, opened from an employer's fiche (UFA › Entreprises): who the tutor is, the
 * alternances they follow there, and their contact address - which the UFA corrects, and which
 * may never be one another account already holds (User::$contactEmail is unique, and a tutor signs
 * in by it).
 */
class UfaEnterpriseTutorTest extends FunctionalTestCase
{
    private EntityManagerInterface $entityManager;
    private User $staff;
    private User $tutor;
    private Enterprise $enterprise;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->staff = $this->createUser(['ROLE_USER', 'ROLE_STAFF'], 'secretariat');
        $student = $this->createUser(['ROLE_USER', 'ROLE_STUDENT'], 'scarpin');
        $this->tutor = $this->createUser(['ROLE_USER', 'ROLE_TUTOR'], 'jmartin');
        $this->tutor->setContactEmail('jean.martin@acme.fr');
        $program = $this->createProgram([$student], [], $this->staff);

        $this->enterprise = new Enterprise('ACME');
        $this->enterprise->setCreatedBy($this->staff);
        $this->entityManager->persist($this->enterprise);

        $link = new InternshipTutorLink($program);
        $link->setStudent($student)
            ->setTutor($this->tutor)
            ->setEnterprise($this->enterprise)
            ->setContractStartDate(new \DateTimeImmutable('-1 month'))
            ->setContractEndDate(new \DateTimeImmutable('+1 year'))
            ->setContractType(ContractTypeCode::Apprentissage);
        $link->setCreatedBy($this->staff);
        $this->entityManager->persist($link);
        $this->entityManager->flush();
        $this->client->loginUser($this->staff);
    }

    public function testTheTutorsNameOnTheFicheOpensTheirSheet(): void
    {
        $crawler = $this->client->request('GET', '/ufa/enterprises/'.$this->enterprise->getId());
        $links = $crawler->filter(\sprintf('a[href="%s"]', $this->sheetUrl()));

        self::assertCount(2, $links, 'Under « Contacts » and in the alternances table.');

        $this->client->click($links->first()->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', 'Jmartin Test');
        self::assertInputValueSame('tutor_contact_email[contactEmail]', 'jean.martin@acme.fr');
        self::assertSelectorTextContains('body', 'Scarpin');
    }

    public function testTheContactAddressIsChangedAndTrusted(): void
    {
        $this->save('  j.martin@acme.fr ');

        self::assertResponseRedirects($this->sheetUrl());
        $this->entityManager->clear();
        $tutor = $this->entityManager->find(User::class, $this->tutor->getId());
        self::assertInstanceOf(User::class, $tutor);
        self::assertSame('j.martin@acme.fr', $tutor->getContactEmail());
        self::assertNotNull($tutor->getContactEmailVerifiedAt());
        self::assertNull($tutor->getPendingContactEmail());
    }

    public function testAnAddressAnotherAccountHoldsIsRefused(): void
    {
        $other = $this->createUser(['ROLE_USER', 'ROLE_TUTOR'], 'pdurand');
        $other->setContactEmail('paul.durand@acme.fr');
        $pending = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'prof');
        $pending->setPendingContactEmail('attente@acme.fr');
        $this->entityManager->flush();

        foreach (['paul.durand@acme.fr', 'PAUL.DURAND@acme.fr', 'attente@acme.fr'] as $taken) {
            $this->save($taken);
            self::assertResponseStatusCodeSame(422, $taken);
            self::assertSelectorTextContains('.invalid-feedback, .form-error-message, .cm-field-error', 'déjà utilisée');
        }
        $this->save('pas-une-adresse');
        self::assertResponseStatusCodeSame(422);
        $this->save('');
        self::assertResponseStatusCodeSame(422);

        $this->entityManager->clear();
        self::assertSame('jean.martin@acme.fr', $this->entityManager->find(User::class, $this->tutor->getId())?->getContactEmail());
    }

    public function testKeepingOnesOwnAddressIsNotADuplicate(): void
    {
        $this->save('jean.martin@acme.fr');

        self::assertResponseRedirects($this->sheetUrl());
    }

    public function testSomebodyWhoIsNotATutorOfThisEmployerHasNoSheetHere(): void
    {
        $stranger = $this->createUser(['ROLE_USER', 'ROLE_TUTOR'], 'ailleurs');

        $this->client->request('GET', \sprintf('/ufa/enterprises/%d/tutors/%d', $this->enterprise->getId(), $stranger->getId()));
        self::assertResponseStatusCodeSame(404);
    }

    public function testATeacherIsNotLetIn(): void
    {
        $this->client->loginUser($this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'enseignant'));

        $this->client->request('GET', $this->sheetUrl());
        self::assertResponseStatusCodeSame(403);
    }

    private function sheetUrl(): string
    {
        return \sprintf('/ufa/enterprises/%d/tutors/%d', $this->enterprise->getId(), $this->tutor->getId());
    }

    private function save(string $email): void
    {
        $crawler = $this->client->request('GET', $this->sheetUrl());
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['tutor_contact_email[contactEmail]'] = $email;
        $this->client->submit($form);
    }
}
