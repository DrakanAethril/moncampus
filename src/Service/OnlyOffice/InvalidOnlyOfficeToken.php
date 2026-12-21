<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

/** A token OnlyOffice sent, or that claims to come from it, that does not verify. */
final class InvalidOnlyOfficeToken extends \RuntimeException
{
}
