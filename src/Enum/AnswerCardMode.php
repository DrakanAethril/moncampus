<?php

declare(strict_types=1);

namespace App\Enum;

/** What an answer-card session asks: questions put aloud one after the other, or a library quiz. */
enum AnswerCardMode: string
{
    case Flash = 'flash';
    case Quiz = 'quiz';
}
