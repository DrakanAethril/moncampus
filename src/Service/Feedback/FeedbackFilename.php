<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\Feedback;
use Symfony\Component\String\Slugger\AsciiSlugger;

/** The name of a downloaded file: the feedback's own, transliterated, so that its files sort together. */
final class FeedbackFilename
{
    public static function of(Feedback $feedback, string $suffix, string $extension): string
    {
        $slug = (new AsciiSlugger())->slug($feedback->getName())->lower()->truncate(80)->trimEnd('-')->toString();

        return ('' !== $slug ? $slug : 'feedback').('' !== $suffix ? '-'.$suffix : '').'.'.$extension;
    }
}
