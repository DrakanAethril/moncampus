<?php

declare(strict_types=1);

namespace App\Enum;

/** How somebody opens a file in OnlyOffice: OnlyOffice's own `editorConfig.mode`. */
enum OfficeEditorMode: string
{
    case View = 'view';
    case Edit = 'edit';
}
