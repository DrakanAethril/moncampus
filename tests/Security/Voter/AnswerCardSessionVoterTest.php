<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\AnswerCardSession;
use App\Entity\Cohort;
use App\Entity\Program;
use App\Entity\SchoolYear;
use App\Entity\Section;
use App\Entity\Track;
use App\Entity\User;
use App\Enum\AnswerCardMode;
use App\Security\Voter\AnswerCardSessionVoter;

/** A session names what each student answered: its teacher's alone, administrators included. */
class AnswerCardSessionVoterTest extends VoterTestCase
{
    public function testItIsItsTeachersAndNobodyElses(): void
    {
        $owner = $this->user(['ROLE_TEACHER'], 'owner');
        $session = $this->session($owner);

        $this->assertGranted(new AnswerCardSessionVoter(), $owner, $session, AnswerCardSessionVoter::OWN);
        foreach ([$this->user(['ROLE_TEACHER'], 'other'), $this->user(['ROLE_ADMIN'], 'admin'), $this->user(['ROLE_STAFF'], 'staff'), null] as $user) {
            $this->assertDenied(new AnswerCardSessionVoter(), $user, $session, AnswerCardSessionVoter::OWN);
        }
    }

    public function testItStaysOutOfOtherSubjects(): void
    {
        $user = $this->user(['ROLE_TEACHER']);

        $this->assertAbstains(new AnswerCardSessionVoter(), $user, new \stdClass(), AnswerCardSessionVoter::OWN);
        $this->assertAbstains(new AnswerCardSessionVoter(), $user, $this->session($user), 'SOMETHING_ELSE');
    }

    private function session(User $owner): AnswerCardSession
    {
        $cohort = new Cohort('Classe', new Track('Filière', new Section('Section')));
        $program = new Program('Formation', 'F-1', $cohort, new SchoolYear(new \DateTimeImmutable('-1 month'), new \DateTimeImmutable('+1 month')));

        return new AnswerCardSession($owner, $program, AnswerCardMode::Flash, '', []);
    }
}
