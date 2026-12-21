<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Cohort;
use App\Entity\CollaborativeDocument;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\OfficeFile;
use App\Entity\Program;
use App\Entity\SchoolYear;
use App\Entity\User;
use App\Enum\CollaborativeDocumentDistribution;
use App\Enum\OfficeFileType;
use App\Security\Voter\CollaborativeDocumentVoter;
use App\Service\CollaborativeDocument\CollaborativeDocumentPermissions;
use Symfony\Component\Clock\MockClock;

/**
 * A document is its owner's and its co-authors'; a share is followed by the class's teachers; a copy
 * is its members' to write while the dates allow, and nobody else's - administrators and staff
 * included (design/validated/collaborative-office-documents.md §8).
 */
class CollaborativeDocumentVoterTest extends VoterTestCase
{
    private User $owner;
    private User $coAuthor;
    private User $classTeacher;
    private User $student;
    private User $classmate;
    private Program $program;
    private CollaborativeDocument $document;
    private CollaborativeDocumentShare $share;
    private CollaborativeDocumentCopy $copy;
    private int $nextId = 1;

    protected function setUp(): void
    {
        $this->owner = $this->person(['ROLE_TEACHER'], 'owner');
        $this->coAuthor = $this->person(['ROLE_TEACHER'], 'co.author');
        $this->classTeacher = $this->person(['ROLE_TEACHER'], 'class.teacher');
        $this->student = $this->person(['ROLE_STUDENT'], 'student');
        $this->classmate = $this->person(['ROLE_STUDENT'], 'classmate');

        $this->program = new Program('SIO-2 2026-2027', 'SIO-2', $this->createStub(Cohort::class), $this->createStub(SchoolYear::class));
        $this->program->addTeacher($this->owner);
        $this->program->addTeacher($this->classTeacher);
        $this->program->addStudent($this->student);
        $this->program->addStudent($this->classmate);

        $this->document = new CollaborativeDocument($this->owner, 'Compte rendu', new OfficeFile(OfficeFileType::Word, 'k', 1));
        $this->document->setCoAuthors([$this->coAuthor]);
        $this->share = new CollaborativeDocumentShare($this->document, $this->owner, $this->program, CollaborativeDocumentDistribution::PerStudent);
        $this->copy = new CollaborativeDocumentCopy($this->share, 'student', 1, new OfficeFile(OfficeFileType::Word, 'c', 1));
        $this->copy->addMember($this->student);
    }

    public function testTheOwnerAndTheCoAuthorsWriteTheDocumentTheOwnerAloneManagesIt(): void
    {
        $voter = $this->voter();
        $this->assertGranted($voter, $this->owner, $this->document, CollaborativeDocumentVoter::WRITE);
        $this->assertGranted($voter, $this->owner, $this->document, CollaborativeDocumentVoter::MANAGE);
        $this->assertGranted($voter, $this->coAuthor, $this->document, CollaborativeDocumentVoter::WRITE);
        $this->assertDenied($voter, $this->coAuthor, $this->document, CollaborativeDocumentVoter::MANAGE);
        $this->assertDenied($voter, $this->classTeacher, $this->document, CollaborativeDocumentVoter::WRITE);
    }

    public function testTheClassTeachersFollowTheShareItsAuthorManagesIt(): void
    {
        $voter = $this->voter();
        $this->assertGranted($voter, $this->owner, $this->share, CollaborativeDocumentVoter::FOLLOW_SHARE);
        $this->assertGranted($voter, $this->owner, $this->share, CollaborativeDocumentVoter::MANAGE_SHARE);
        $this->assertGranted($voter, $this->classTeacher, $this->share, CollaborativeDocumentVoter::FOLLOW_SHARE);
        $this->assertDenied($voter, $this->classTeacher, $this->share, CollaborativeDocumentVoter::MANAGE_SHARE);
        $this->assertDenied($voter, $this->student, $this->share, CollaborativeDocumentVoter::FOLLOW_SHARE);
    }

    public function testAMemberWritesTheCopyAClassmateDoesNot(): void
    {
        $voter = $this->voter();
        $this->assertGranted($voter, $this->student, $this->copy, CollaborativeDocumentVoter::EDIT_COPY);
        $this->assertGranted($voter, $this->student, $this->copy, CollaborativeDocumentVoter::OPEN_COPY);
        $this->assertDenied($voter, $this->classmate, $this->copy, CollaborativeDocumentVoter::OPEN_COPY);
    }

    public function testAFrozenCopyOpensReadOnly(): void
    {
        $this->share->setDates(null, new \DateTimeImmutable('2026-12-20 18:00'), null);
        $voter = $this->voter();

        $this->assertGranted($voter, $this->student, $this->copy, CollaborativeDocumentVoter::OPEN_COPY);
        $this->assertDenied($voter, $this->student, $this->copy, CollaborativeDocumentVoter::EDIT_COPY);
    }

    public function testACopyIsNotOpenBeforeItsOpeningDate(): void
    {
        $this->share->setDates(new \DateTimeImmutable('2026-12-22 08:00'), null, null);

        $this->assertDenied($this->voter(), $this->student, $this->copy, CollaborativeDocumentVoter::OPEN_COPY);
    }

    public function testAStudentWhoLeftTheClassLosesTheCopy(): void
    {
        $this->program->removeStudent($this->student);

        $this->assertDenied($this->voter(), $this->student, $this->copy, CollaborativeDocumentVoter::OPEN_COPY);
    }

    public function testNeitherAdministratorsNorStaffAreAnybodyHere(): void
    {
        $voter = $this->voter();
        foreach ([$this->person(['ROLE_ADMIN'], 'admin'), $this->person(['ROLE_STAFF'], 'staff'), $this->person(['ROLE_TEACHER'], 'other'), null] as $user) {
            $this->assertDenied($voter, $user, $this->document, CollaborativeDocumentVoter::WRITE);
            $this->assertDenied($voter, $user, $this->share, CollaborativeDocumentVoter::FOLLOW_SHARE);
            $this->assertDenied($voter, $user, $this->copy, CollaborativeDocumentVoter::OPEN_COPY);
        }
    }

    public function testADeletedDocumentIsNobodysAnyMore(): void
    {
        $this->document->delete(new \DateTimeImmutable('2026-12-21 09:00'));
        $voter = $this->voter();

        $this->assertDenied($voter, $this->owner, $this->document, CollaborativeDocumentVoter::WRITE);
        $this->assertDenied($voter, $this->owner, $this->share, CollaborativeDocumentVoter::FOLLOW_SHARE);
        $this->assertDenied($voter, $this->student, $this->copy, CollaborativeDocumentVoter::OPEN_COPY);
    }

    public function testItStaysOutOfOtherSubjectsAndAttributes(): void
    {
        $this->assertAbstains($this->voter(), $this->owner, new \stdClass(), CollaborativeDocumentVoter::WRITE);
        $this->assertAbstains($this->voter(), $this->owner, $this->document, CollaborativeDocumentVoter::OPEN_COPY);
    }

    private function voter(): CollaborativeDocumentVoter
    {
        return new CollaborativeDocumentVoter(new CollaborativeDocumentPermissions(new MockClock('2026-12-21 10:00')));
    }

    /** @param list<string> $roles */
    private function person(array $roles, string $username): User
    {
        $user = $this->user(['ROLE_USER', ...$roles], $username);
        // The rules compare ids, as Doctrine's identity map would; give each person one.
        new \ReflectionProperty(User::class, 'id')->setValue($user, $this->nextId++);

        return $user;
    }
}
