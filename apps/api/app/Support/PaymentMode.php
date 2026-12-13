<?php

declare(strict_types=1);

namespace App\Support;

final class PaymentMode
{
    public const LABELS = ['especes' => 'Espèce', 'tmoney' => 'Tmoney', 'flooz' => 'Flooz', 'carte' => 'Carte bancaire'];

    public static function label(string $mode): string
    {
        return self::LABELS[$mode] ?? match ($mode) {
            'mobile_money' => 'Mobile Money (ancien)',
            'autre'        => 'Autre (ancien)',
            default        => $mode,
        };
    }
}
