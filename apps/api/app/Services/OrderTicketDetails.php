<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Encaissement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Montant;
use Carbon\CarbonInterface;

class OrderTicketDetails
{
    /** @return array<string, mixed> */
    public static function snapshot(Order $order, ?CarbonInterface $at = null): array
    {
        $order->loadMissing(['orderItems.article', 'table', 'server']);

        return [
            'type'        => $order->type,
            'created_at'  => $order->created_at?->format('d/m/Y H:i'),
            'table'       => $order->table?->label,
            'server_id'   => $order->server_id,
            'server_name' => trim(($order->server?->firstname ?? '') . ' ' . ($order->server?->lastname ?? '')) ?: ($order->server?->username ?? '-'),
            'commentaire' => $order->commentaire,
            'items'       => $order->orderItems->filter(fn (OrderItem $item): bool => ! in_array($item->status, ['cancelled', 'canceled'], true)
                || ($at !== null && $item->annule_le !== null && $item->annule_le->greaterThan($at)))
                ->map(fn (OrderItem $item): array => [
                    'order_item_id' => $item->id,
                    'article_id'    => $item->article_id,
                    'designation'   => $item->designation ?? $item->article?->name ?? 'Article',
                    'quantity'      => $item->quantity,
                    'price'         => Montant::decimal(Montant::centimes((string) $item->price)),
                    'total'         => Montant::decimal(Montant::centimes((string) $item->price) * $item->quantity),
                    'description'   => $item->article?->description,
                    'unit'          => $item->article?->unit,
                    'commentaire'   => $item->commentaire,
                    'destockable'   => $item->article?->hasStock() ?? false,
                ])->values()->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function forReceipt(Encaissement $payment): array
    {
        $details = $payment->details ?? [];
        $missing = collect($details)->filter(fn (array $line): bool => ! isset($line['created_at']));
        $orders  = $missing->isEmpty() ? collect() : Order::query()
            ->with(['orderItems.article', 'table', 'server'])->whereIn('id', $missing->pluck('order_id'))->get()->keyBy('id');

        return array_map(function (array $line) use ($orders, $payment): array {
            if (array_key_exists('items', $line)) {
                $order = $orders->get($line['order_id'] ?? null);

                return $line + ['created_at' => $order?->created_at?->format('d/m/Y H:i')];
            }
            $order = $orders->get($line['order_id'] ?? null);

            return $line + ($order instanceof Order ? self::snapshot($order, $payment->encaisse_le) : ['items' => []]);
        }, $details);
    }
}
