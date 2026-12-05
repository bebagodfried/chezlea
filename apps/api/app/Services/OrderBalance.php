<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Support\Montant;

class OrderBalance
{
    public static function net(Order $order): int
    {
        if (in_array($order->status, ['cancelled', 'canceled'], true)) {
            return 0;
        }
        $cancelled = (int) ($order->getAttribute('montant_annule_centimes') ?? $order->annulations()->sum(\Illuminate\Support\Facades\DB::raw('ROUND(montant * 100)')));

        return max(0, Montant::centimes((string) $order->total) - Montant::centimes((string) ($order->remise ?? '0')) - $cancelled);
    }

    public static function paid(Order $order, bool $lock = false): int
    {
        $query = $order->paiements();
        if ($lock) {
            $query->lockForUpdate();
        }
        $paid = 0;
        foreach ($query->get() as $payment) {
            $paid += ($payment->nature === 'remboursement' ? -1 : 1) * Montant::centimes((string) $payment->montant);
        }

        return $paid;
    }

    /** @return array{net: int, paid: int, due: int, refundable: int} */
    public static function summary(Order $order, bool $lock = false): array
    {
        $net  = self::net($order);
        $paid = self::paid($order, $lock);

        return ['net' => $net, 'paid' => $paid, 'due' => max(0, $net - $paid), 'refundable' => max(0, $paid - $net)];
    }
}
