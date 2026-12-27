<?php

declare(strict_types=1);

namespace App\Enum;

/** Where the question in play stands: put to the class, its cards being read, or read. */
enum AnswerCardPhase: string
{
    case Ask = 'ask';
    case Scan = 'scan';
    case Done = 'done';
}
