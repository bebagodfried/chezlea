<?php

declare(strict_types=1);

namespace App\Enums;

enum Role: string
{
    case Server     = 'serveur';
    case Kitchen    = 'cuisine';
    case Admin      = 'admin';
    case User       = 'user';
    case Cashier    = 'caissier';
    case Supervisor = 'superviseur';
}
