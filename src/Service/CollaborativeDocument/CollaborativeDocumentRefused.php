<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

/** A gesture refused, carrying the translation key of the reason the screen shows. */
final class CollaborativeDocumentRefused extends \RuntimeException
{
    public function __construct(public readonly string $reasonKey)
    {
        parent::__construct($reasonKey);
    }
}
