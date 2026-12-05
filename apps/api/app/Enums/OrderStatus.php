<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderStatus: string
{
    case Pending   = 'pending';
    case Paid      = 'paid';
    case Cancelled = 'cancelled';

    public static function fromStored(string $status): self
    {
        return $status === 'canceled' ? self::Cancelled : self::from($status);
    }

    public function canTransitionTo(self $next): bool
    {
        return $this === $next || ($this === self::Paid && $next === self::Cancelled) || ($this === self::Pending && in_array($next, [self::Paid, self::Cancelled], true));
    }
}
