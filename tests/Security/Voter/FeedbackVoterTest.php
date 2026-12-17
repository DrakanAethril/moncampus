<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Feedback;
use App\Security\Voter\FeedbackVoter;

/** A feedback is its author's; the colleagues it is shared with work on it; nobody else finds it. */
class FeedbackVoterTest extends VoterTestCase
{
    public function testTheAuthorReadsAndRunsIt(): void
    {
        $author = $this->user(['ROLE_TEACHER'], 'author');
        $feedback = new Feedback($author, 'ABC234');

        $this->assertGranted(new FeedbackVoter(), $author, $feedback, FeedbackVoter::VIEW);
        $this->assertGranted(new FeedbackVoter(), $author, $feedback, FeedbackVoter::EDIT);
        $this->assertGranted(new FeedbackVoter(), $author, $feedback, FeedbackVoter::MANAGE);
    }

    public function testAColleagueWorksOnItAndNoMore(): void
    {
        $colleague = $this->user(['ROLE_TEACHER'], 'colleague');
        $feedback = new Feedback($this->user(['ROLE_TEACHER'], 'author'), 'ABC234');
        $feedback->shareWith([$colleague]);

        $this->assertGranted(new FeedbackVoter(), $colleague, $feedback, FeedbackVoter::VIEW);
        $this->assertGranted(new FeedbackVoter(), $colleague, $feedback, FeedbackVoter::EDIT);
        $this->assertDenied(new FeedbackVoter(), $colleague, $feedback, FeedbackVoter::MANAGE);
    }

    public function testNobodyElseNotEvenAnAdministrator(): void
    {
        $feedback = new Feedback($this->user(['ROLE_TEACHER'], 'author'), 'ABC234');

        foreach ([$this->user(['ROLE_TEACHER'], 'other'), $this->user(['ROLE_ADMIN'], 'admin'), $this->user(['ROLE_STAFF'], 'staff'), null] as $user) {
            $this->assertDenied(new FeedbackVoter(), $user, $feedback, FeedbackVoter::VIEW);
            $this->assertDenied(new FeedbackVoter(), $user, $feedback, FeedbackVoter::EDIT);
            $this->assertDenied(new FeedbackVoter(), $user, $feedback, FeedbackVoter::MANAGE);
        }
    }

    public function testItStaysOutOfOtherSubjects(): void
    {
        $this->assertAbstains(new FeedbackVoter(), $this->user(['ROLE_TEACHER']), new \stdClass(), FeedbackVoter::VIEW);
    }
}
