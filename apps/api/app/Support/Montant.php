<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class Montant
{
    public const REGLE = 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D';

    public static function centimes(string $value): int
    {
        if (! preg_match('/^-?\d{1,12}(?:\.\d{1,2})?$/D', $value)) {
            throw new InvalidArgumentException('Montant monétaire invalide.');
        }
        $negative = str_starts_with($value, '-');
        $parts    = explode('.', ltrim($value, '-'));
        $amount   = ((int) $parts[0] * 100) + (int) str_pad($parts[1] ?? '', 2, '0');

        return $negative ? -$amount : $amount;
    }

    public static function decimal(int $centimes): string
    {
        $absolute = abs($centimes);

        return ($centimes < 0 ? '-' : '') . intdiv($absolute, 100) . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
