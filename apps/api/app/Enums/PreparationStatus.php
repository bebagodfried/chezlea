<?php

declare(strict_types=1);

namespace App\Enums;

enum PreparationStatus: string
{
    case Pending   = 'pending';
    case Preparing = 'preparing';
    case Ready     = 'ready';
    case Served    = 'served';

    public function next(): ?self
    {
        return match ($this) {
            self::Pending   => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready     => self::Served,
            self::Served    => null,
        };
    }
}
