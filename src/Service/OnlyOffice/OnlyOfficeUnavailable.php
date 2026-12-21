<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

/** OnlyOffice did not answer, or answered something Formatool cannot use. */
final class OnlyOfficeUnavailable extends \RuntimeException
{
}
