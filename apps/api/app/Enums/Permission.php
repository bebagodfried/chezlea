<?php

declare(strict_types=1);

namespace App\Enums;

enum Permission: string
{
    case SettingsRead  = 'settings:read';
    case SettingsWrite = 'settings:write';
}
