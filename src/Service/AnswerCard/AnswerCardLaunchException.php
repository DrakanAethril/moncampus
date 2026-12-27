<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

/** A session that cannot start; the message is the translation key of what to tell the teacher. */
final class AnswerCardLaunchException extends \RuntimeException
{
}
