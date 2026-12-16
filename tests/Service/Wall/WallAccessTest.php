<?php

declare(strict_types=1);

namespace App\Tests\Service\Wall;

use App\Entity\Cohort;
use App\Entity\Program;
use App\Entity\SchoolYear;
use App\Entity\Section;
use App\Entity\Track;
use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallComment;
use App\Entity\WallList;
use App\Enum\WallAfterClose;
use App\Enum\WallCardStatus;
use App\Enum\WallFormat;
use App\Enum\WallRole;
use App\Repository\ProgramRepository;
use App\Repository\ProgramStudentOptionRepository;
use App\Service\ProgramSubsetMembers;
use App\Service\Wall\WallAccess;
use App\Service\Wall\WallActor;
use App\Service\Wall\WallReach;
use App\Service\Wall\WallRights;
use App\Service\Wall\WallSupervisors;
use App\Service\Wall\WallWindow;
use PHPUnit\Framework\TestCase;

/**
 * Who somebody is on a wall, and what the wall's rights grid, its locks, its moderation and its
 * dates then let them do (design/validated/collaborative-walls-v2.md §3, §4 and §6). The grid's
 * arithmetic itself is WallPermissionsTest's; here, that WallAccess hands it the right facts.
 */
class WallAccessTest extends TestCase
{
    private WallAccess $access;
    private User $teacher;
    private User $colleague;
    private User $student;
    private User $classmate;
    private Program $program;

    protected function setUp(): void
    {
        // The one question the rule asks of the database - « does this person teach a class of one
        // of these students » - answered from the class built below.
        $programs = $this->createStub(ProgramRepository::class);
        $programs->method('teachesAnyOf')->willReturnCallback(
            fn (User $teacher, array $students): bool => $this->program->getTeachers()->contains($teacher)
                && [] !== array_filter($students, fn (User $student): bool => $this->program->getStudents()->contains($student)),
        );
        $this->access = new WallAccess(new WallSupervisors($programs), new WallReach(new ProgramSubsetMembers($this->createStub(ProgramStudentOptionRepository::class))), new WallWindow());
        $this->teacher = $this->user(['ROLE_TEACHER'], 'teacher');
        $this->colleague = $this->user(['ROLE_TEACHER'], 'colleague');
        $this->student = $this->user(['ROLE_STUDENT'], 'student');
        $this->classmate = $this->user(['ROLE_STUDENT'], 'classmate');

        $cohort = new Cohort('Classe', new Track('Filière', new Section('Section')));
        $today = new \DateTimeImmutable('today');
        $this->program = new Program('Formation', 'F-1', $cohort, new SchoolYear($today->modify('-1 month'), $today->modify('+6 months')));
        $this->program->addStudent($this->student);
        $this->program->addStudent($this->classmate);
        $this->program->addTeacher($this->teacher);
    }

    public function testTheOwnerDoesEverything(): void
    {
        $wall = $this->wall($this->teacher);
        $list = $this->firstList($wall)->setLocked(true);

        self::assertSame(WallRole::Owner, $this->access->roleOf($wall, $this->teacher));
        self::assertTrue($this->access->mayEditWall($wall, $this->teacher));
        self::assertTrue($this->access->mayOwn($wall, $this->teacher));
        self::assertTrue($this->access->mayAddList($wall, $this->teacher));
        self::assertTrue($this->access->mayAddCard($list, $this->teacher));
    }

    public function testNobodyOutsideAWallOpensItNotEvenAnAdministrator(): void
    {
        $wall = $this->wall($this->teacher);
        $card = $this->card($wall, $this->teacher);

        foreach ([$this->colleague, $this->student, $this->user(['ROLE_ADMIN'], 'admin'), $this->user(['ROLE_STAFF'], 'staff')] as $outsider) {
            self::assertNull($this->access->roleOf($wall, $outsider));
            self::assertFalse($this->access->mayView($wall, $outsider));
            self::assertFalse($this->access->maySeeCard($card, $outsider));
            self::assertFalse($this->access->mayEditCard($card, $outsider));
        }
    }

    public function testAWallIsBornReadOnlyForEverybodyButItsCreator(): void
    {
        $wall = $this->wall($this->teacher)->addMember($this->colleague)->addProgram($this->program);
        $card = $this->card($wall, $this->teacher);

        foreach ([$this->colleague, $this->student] as $reader) {
            self::assertTrue($this->access->mayView($wall, $reader));
            self::assertFalse($this->access->mayEditWall($wall, $reader));
            self::assertFalse($this->access->mayAddList($wall, $reader));
            self::assertFalse($this->access->mayAddCard($this->firstList($wall), $reader));
            self::assertFalse($this->access->mayEditCard($card, $reader));
            self::assertFalse($this->access->mayComment($card, $reader));
        }
    }

    public function testAColleagueIsATeacherAndAClassMakesItsStudentsStudents(): void
    {
        $wall = $this->wall($this->teacher)->addMember($this->colleague)->addProgram($this->program);

        self::assertSame(WallRole::Teacher, $this->access->roleOf($wall, $this->colleague));
        self::assertSame(WallRole::Student, $this->access->roleOf($wall, $this->student));
        self::assertFalse($this->access->mayOwn($wall, $this->colleague));

        // The grid is read row by row.
        $wall->setRights(WallRights::fromArray(['teacher' => ['wall_edit', 'list_create'], 'student' => ['card_create']]));
        self::assertTrue($this->access->mayEditWall($wall, $this->colleague));
        self::assertTrue($this->access->mayAddList($wall, $this->colleague));
        self::assertFalse($this->access->mayAddCard($this->firstList($wall), $this->colleague));
        self::assertTrue($this->access->mayAddCard($this->firstList($wall), $this->student));
        self::assertFalse($this->access->mayEditWall($wall, $this->student));
        self::assertFalse($this->access->mayOwn($wall, $this->colleague));
    }

    public function testAClassSharedWithReachesItsStudentsNotItsOtherTeachers(): void
    {
        $other = $this->user(['ROLE_TEACHER'], 'other');
        $this->program->addTeacher($other);
        $wall = $this->wall($this->teacher)->addProgram($this->program);

        self::assertNull($this->access->roleOf($wall, $other));
    }

    public function testOnAStudentsWallAnInvitedTeacherIsATeacherAndAClassmateAStudent(): void
    {
        $wall = $this->wall($this->student)->addMember($this->classmate)->addMember($this->teacher);

        self::assertSame(WallRole::Teacher, $this->access->roleOf($wall, $this->teacher));
        self::assertSame(WallRole::Student, $this->access->roleOf($wall, $this->classmate));
        self::assertTrue($this->access->mayOwn($wall, $this->student));
    }

    public function testTheTeachersOfAStudentsClassReadTheirWallAndWriteNothing(): void
    {
        $wall = $this->wall($this->student);
        $wall->setRights(WallRights::collaboration())->setModerated(true);
        $pending = $this->card($wall, $this->student)->setStatus(WallCardStatus::Pending);

        self::assertSame(WallRole::Supervisor, $this->access->roleOf($wall, $this->teacher));
        self::assertTrue($this->access->mayView($wall, $this->teacher));
        self::assertTrue($this->access->maySeeCard($pending, $this->teacher));
        self::assertFalse($this->access->mayEditWall($wall, $this->teacher));
        self::assertFalse($this->access->mayOwn($wall, $this->teacher));
        self::assertFalse($this->access->mayAddCard($this->firstList($wall), $this->teacher));
        self::assertFalse($this->access->mayEditCard($pending, $this->teacher));
        self::assertFalse($this->access->mayComment($pending, $this->teacher));

        foreach ([$this->colleague, $this->user(['ROLE_ADMIN'], 'admin'), $this->user(['ROLE_STAFF'], 'staff'), $this->classmate] as $outsider) {
            self::assertNull($this->access->roleOf($wall, $outsider));
        }
    }

    public function testAGroupsWallIsReadByTheTeachersOfAnyStudentOnIt(): void
    {
        $elsewhere = $this->user(['ROLE_STUDENT'], 'elsewhere');
        $wall = $this->wall($elsewhere)->addMember($this->student);

        self::assertSame(WallRole::Supervisor, $this->access->roleOf($wall, $this->teacher));
    }

    public function testATutorNamedOnAWallHasNoWall(): void
    {
        $tutor = $this->user(['ROLE_TUTOR'], 'tutor');
        $wall = $this->wall($this->teacher)->addMember($tutor);

        self::assertNull($this->access->roleOf($wall, $tutor));
    }

    public function testAPublicWallIsAVisitorsWithoutAnAccountAndItsRolesRowWithOne(): void
    {
        $wall = $this->wall($this->teacher)->makePublic('ABC123');
        $guest = WallActor::guest(hash('sha256', 'token'), 'Zébulon');
        $tutor = $this->user(['ROLE_TUTOR'], 'tutor');

        self::assertSame(WallRole::Visitor, $this->access->roleOf($wall, $guest));
        self::assertSame(WallRole::Visitor, $this->access->roleOf($wall, $tutor));
        self::assertSame(WallRole::Student, $this->access->roleOf($wall, $this->student));
        self::assertSame(WallRole::Teacher, $this->access->roleOf($wall, $this->colleague));

        $wall->setRights(WallRights::fromArray(['visitor' => ['card_create']]));
        self::assertTrue($this->access->mayAddCard($this->firstList($wall), $guest));
        self::assertFalse($this->access->mayAddCard($this->firstList($wall), $this->student));

        $wall->makePrivate();
        self::assertNull($this->access->roleOf($wall, $guest));
    }

    public function testAStudentsWallIsNeverPublic(): void
    {
        $wall = $this->wall($this->student)->makePublic('ABC123');
        $wall->setRights(WallRights::fromArray(['visitor' => ['card_create']]));

        self::assertNull($this->access->roleOf($wall, WallActor::guest(hash('sha256', 'token'))));
    }

    public function testAVisitorsRowIsIgnoredOnAWallThatIsNotPublic(): void
    {
        $wall = $this->wall($this->teacher)->addMember($this->user(['ROLE_TUTOR'], 'tutor'));
        $wall->setRights(WallRights::fromArray(['visitor' => ['card_create']]));

        self::assertFalse($this->access->mayAddCard($this->firstList($wall), WallActor::guest('x')));
    }

    public function testOnesOwnCardFollowsTheRightToCreateAndTheOthersFollowTheGrid(): void
    {
        $wall = $this->wall($this->teacher)->addProgram($this->program);
        $wall->setRights(WallRights::fromArray(['student' => ['card_create']]));
        $own = $this->card($wall, $this->student);
        $others = $this->card($wall, $this->classmate);

        self::assertTrue($this->access->mayEditCard($own, $this->student));
        self::assertTrue($this->access->mayDeleteCard($own, $this->student));
        self::assertFalse($this->access->mayEditCard($others, $this->student));

        $wall->setRights(WallRights::fromArray(['student' => ['card_create', 'card_edit']]));
        self::assertTrue($this->access->mayEditCard($others, $this->student));
        self::assertFalse($this->access->mayDeleteCard($others, $this->student));
    }

    public function testALockedListIsTheCreatorsAlone(): void
    {
        $wall = $this->wall($this->teacher)->addProgram($this->program);
        $wall->setRights(WallRights::collaboration());
        $own = $this->card($wall, $this->student);
        $list = $this->firstList($wall)->setLocked(true);

        self::assertFalse($this->access->mayAddCard($list, $this->student));
        self::assertFalse($this->access->mayEditCard($own, $this->student));
        self::assertFalse($this->access->mayEditList($list, $this->student));
        self::assertFalse($this->access->mayReceiveCard($list, $this->student));
        self::assertTrue($this->access->mayComment($own, $this->student));
        self::assertTrue($this->access->mayReceiveCard($list, $this->teacher));
    }

    public function testOnesOwnListIsDeletedAloneOnlyWhenEveryCardOnItIsOnesOwn(): void
    {
        $wall = $this->wall($this->teacher)->addProgram($this->program);
        $wall->setRights(WallRights::fromArray(['student' => ['list_create', 'card_create']]));
        $list = (new WallList($wall, 'La mienne'))->setWrittenBy(WallActor::account($this->student));
        new WallCard($list, 'Ma carte', $this->student);

        self::assertTrue($this->access->mayEditList($list, $this->student));
        self::assertTrue($this->access->mayDeleteList($list, $this->student));

        new WallCard($list, 'La sienne', $this->classmate);
        self::assertFalse($this->access->mayDeleteList($list, $this->student));
        self::assertFalse($this->access->mayEditList($list, $this->classmate));
    }

    public function testModerationHoldsACardOfWhoeverDoesNotRunTheWall(): void
    {
        $wall = $this->wall($this->teacher)->addProgram($this->program)->addMember($this->colleague);
        $wall->setRights(WallRights::fromArray(['teacher' => ['wall_edit']]));
        self::assertSame(WallCardStatus::Published, $this->access->statusOfNewCard($wall, $this->student));

        $wall->setModerated(true);
        self::assertSame(WallCardStatus::Pending, $this->access->statusOfNewCard($wall, $this->student));
        self::assertSame(WallCardStatus::Published, $this->access->statusOfNewCard($wall, $this->teacher));
        self::assertSame(WallCardStatus::Published, $this->access->statusOfNewCard($wall, $this->colleague));
    }

    public function testACardAwaitingValidationIsReadByItsAuthorAndItsModeratorsOnly(): void
    {
        $wall = $this->wall($this->teacher)->addProgram($this->program)->addMember($this->colleague);
        $wall->setRights(WallRights::fromArray(['teacher' => ['wall_edit'], 'student' => ['card_create', 'card_edit']]));
        $card = $this->card($wall, $this->student)->setStatus(WallCardStatus::Pending);

        self::assertTrue($this->access->maySeeCard($card, $this->student));
        self::assertTrue($this->access->maySeeCard($card, $this->teacher));
        self::assertTrue($this->access->maySeeCard($card, $this->colleague));
        self::assertFalse($this->access->maySeeCard($card, $this->classmate));
        self::assertFalse($this->access->mayEditCard($card, $this->classmate));
        self::assertTrue($this->access->mayEditCard($card, $this->student));
    }

    public function testCommentsFollowTheGrid(): void
    {
        $wall = $this->wall($this->teacher)->addProgram($this->program)->addMember($this->colleague);
        $card = $this->card($wall, $this->teacher);
        self::assertFalse($this->access->mayComment($card, $this->student));

        $wall->setRights(WallRights::fromArray(['student' => ['comment'], 'teacher' => ['wall_edit']]));
        self::assertTrue($this->access->mayComment($card, $this->student));
        self::assertFalse($this->access->mayComment($card, $this->colleague));

        $comment = new WallComment($card, $this->student, 'Bonjour');
        self::assertTrue($this->access->mayDeleteComment($comment, $this->student));
        self::assertTrue($this->access->mayDeleteComment($comment, $this->colleague));
        self::assertTrue($this->access->mayDeleteComment($comment, $this->teacher));
        self::assertFalse($this->access->mayDeleteComment($comment, $this->classmate));

        $wall->setRights(WallRights::fromArray([]));
        self::assertFalse($this->access->mayDeleteComment($comment, $this->student));
    }

    public function testBeforeItOpensAWallIsReadByItsCreatorAndItsSupervisorsOnly(): void
    {
        $wall = $this->wall($this->student)->addMember($this->classmate);
        $wall->setWindow(new \DateTimeImmutable('+1 day'), null, WallAfterClose::ReadOnly);

        self::assertTrue($this->access->mayView($wall, $this->student));
        self::assertTrue($this->access->mayView($wall, $this->teacher));
        self::assertFalse($this->access->mayView($wall, $this->classmate));
        // The wall still reaches them: the screen says when it opens rather than 404.
        self::assertSame(WallRole::Student, $this->access->roleOf($wall, $this->classmate));
    }

    public function testATeacherAStudentInvitedStillSupervisesTheWallOnceItHasClosed(): void
    {
        $wall = new Wall($this->student, 'Mur', WallFormat::Columns);
        $wall->addMember($this->teacher);
        self::assertSame(WallRole::Teacher, $this->access->roleOf($wall, $this->teacher));

        $wall->setWindow(null, new \DateTimeImmutable('-1 hour'), WallAfterClose::Closed);
        self::assertSame(WallRole::Supervisor, $this->access->roleOf($wall, $this->teacher));
        self::assertTrue($this->access->mayView($wall, $this->teacher));
        self::assertFalse($this->access->isOutOfDates($wall, $this->teacher));
    }

    public function testAfterItClosesAWallIsReadOnlyOrClosedAsItsCreatorChose(): void
    {
        $wall = $this->wall($this->teacher)->addProgram($this->program);
        $wall->setRights(WallRights::collaboration());
        $wall->setWindow(null, new \DateTimeImmutable('-1 hour'), WallAfterClose::ReadOnly);

        self::assertTrue($this->access->mayView($wall, $this->student));
        self::assertFalse($this->access->mayAddCard($this->firstList($wall), $this->student));
        self::assertTrue($this->access->mayAddCard($this->firstList($wall), $this->teacher));

        $wall->setWindow(null, new \DateTimeImmutable('-1 hour'), WallAfterClose::Closed);
        self::assertFalse($this->access->mayView($wall, $this->student));
        self::assertTrue($this->access->mayView($wall, $this->teacher));
    }

    /** @param list<string> $roles */
    private function user(array $roles, string $username): User
    {
        $user = new User($username);
        $user->setRoles($roles);

        return $user;
    }

    private function wall(User $owner): Wall
    {
        $wall = new Wall($owner, 'Mur de test', WallFormat::Columns);
        new WallList($wall, 'À faire');

        return $wall;
    }

    private function firstList(Wall $wall): WallList
    {
        $list = $wall->getLists()->first();
        \assert($list instanceof WallList);

        return $list;
    }

    private function card(Wall $wall, User $author): WallCard
    {
        return new WallCard($this->firstList($wall), 'Carte', $author);
    }
}
