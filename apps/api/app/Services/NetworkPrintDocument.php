<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BonPreparation;
use App\Models\Encaissement;
use App\Models\Impression;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class NetworkPrintDocument
{
    /** @return list<array{key:string, type:string, destination:string, content:string}> */
    public function resolve(User $actor, array $data): array
    {
        if ($data['type'] === 'preparation') {
            $batch = BonPreparation::with(['items.article', 'order.table', 'order.server'])->findOrFail($data['id']);
            Gate::forUser($actor)->authorize('preparations.print', $batch);
            if ($batch->emise_le === null || in_array($batch->order->status, ['cancelled', 'canceled'], true)) {
                throw ValidationException::withMessages(['document' => 'Bon non émis ou commande annulée.']);
            }
            $copies = Impression::query()->where('bon_preparation_id', $batch->id)->where('cle_idempotence', $data['key'])->get();
            abort_unless($copies->count() === 2, 404);
            $result = [];
            foreach ($copies as $copy) {
                $kitchen = $copy->type === 'bon_cuisine';
                $items   = $batch->items->reject(fn ($item): bool => in_array($item->status, ['cancelled', 'canceled'], true) || ($kitchen && $item->article?->hasStock()));
                if ($items->isEmpty()) {
                    continue;
                }
                $lines = ['CHEZ LÉA', $kitchen ? 'BON CUISINE' : 'TICKET DE CAISSE — À RÉGLER', $copy->impression_origine_id ? 'DUPLICATA' : '', 'Commande #' . $batch->order_id . ' — Bon n° ' . $batch->numero, $batch->created_at->format('d/m/Y H:i'), $batch->order->type === 'a_emporter' ? 'À EMPORTER' : ($batch->order->table?->label ?? 'Sur place'), 'Serveur : ' . ($batch->order->server?->username ?? '-'), $batch->order->commentaire ?? '', $batch->commentaire ?? ''];
                foreach ($items as $item) {
                    $lines[] = $item->quantity . ' × ' . ($item->designation ?? $item->article?->name);
                    $lines[] = $item->article?->description ?? '';
                    $lines[] = $item->commentaire ?? '';
                    if (! $kitchen) {
                        $lines[] = $item->price . ' × ' . $item->quantity . ' = ' . ($item->price * $item->quantity) . ' FCFA';
                    }
                }
                if (! $kitchen) {
                    $lines[] = 'Total de ce bon : ' . $items->sum(fn ($item) => $item->price * $item->quantity) . ' FCFA';
                }
                $result[] = ['key' => 'preparation:' . $batch->id . ':' . $data['key'] . ':' . $copy->type, 'type' => $copy->type, 'destination' => $kitchen ? 'cuisine' : 'caisse', 'content' => $this->content($lines), 'guard' => ['orders' => [$batch->order_id], 'items' => $items->pluck('id')->all()]];
            }

            return $result;
        }
        if ($data['type'] === 'receipt') {
            $payment = Encaissement::findOrFail($data['id']);
            abort_unless($actor->canOperateCash() && (int) $payment->user_id === (int) $actor->id, 403);
            $lines = ['CHEZ LÉA', 'TICKET CLIENT', 'Règlement ' . $payment->uuid, $payment->encaisse_le->format('d/m/Y H:i'), 'Caissier : ' . $actor->username];
            foreach (OrderTicketDetails::forReceipt($payment) as $order) {
                $lines[] = 'Commande #' . $order['order_id'];
                $lines[] = ($order['type'] ?? '') === 'a_emporter' ? 'À EMPORTER' : ($order['table'] ?? 'Sur place');
                $lines[] = 'Serveur : ' . ($order['server_name'] ?? '-');
                $lines[] = $order['commentaire'] ?? '';
                foreach ($order['items'] ?? [] as $item) {
                    $lines[] = $item['quantity'] . ' × ' . $item['designation'] . ' — ' . $item['total'] . ' FCFA';
                    $lines[] = $item['description'] ?? '';
                    $lines[] = $item['commentaire'] ?? '';
                }
                $lines[] = 'Annulé : ' . ($order['annule'] ?? '0') . ' — Remise : ' . ($order['remise'] ?? '0') . ' FCFA';
                $lines[] = 'Solde restant : ' . ($order['solde'] ?? '0') . ' FCFA';
            }
            $lines[] = 'Mode : ' . $payment->mode . ' — Remise : ' . $payment->remise . ' FCFA';
            $lines[] = 'TOTAL ENCAISSÉ : ' . $payment->montant . ' FCFA';
            if ($payment->montant_recu !== null) {
                $lines[] = 'ESPÈCES REÇUES : ' . $payment->montant_recu . ' FCFA';
                $lines[] = 'MONNAIE RENDUE : ' . $payment->monnaie_rendue . ' FCFA';
            }

            return [['key' => 'receipt:' . $payment->id, 'type' => 'reglement_client', 'destination' => 'caisse', 'content' => $this->content($lines), 'guard' => []]];
        }
        abort_unless($actor->canTakeOrders(), 403);
        $orders = Order::with(['orderItems.article', 'table', 'server'])->whereIn('id', $data['order_ids'])->orderBy('id')->get();
        abort_unless($orders->count() === count($data['order_ids']), 404);
        $lines = ['CHEZ LÉA', 'TICKET DE TABLE — NE VAUT PAS REÇU'];
        $total = 0;
        foreach ($orders as $order) {
            abort_unless((int) $order->server_id === (int) $actor->id, 403);
            abort_if(in_array($order->status, ['cancelled', 'canceled'], true), 422, 'Commande annulée.');
            $snapshot = OrderTicketDetails::snapshot($order);
            $lines[]  = 'Commande #' . $order->id . ' — ' . ($order->type === 'a_emporter' ? 'À EMPORTER' : ($snapshot['table'] ?? 'Sur place'));
            $lines[]  = 'Serveur : ' . $snapshot['server_name'];
            foreach ($snapshot['items'] as $item) {
                $lines[] = $item['quantity'] . ' × ' . $item['designation'] . ' — ' . $item['total'] . ' FCFA';
            }
            $total += app(EncaissementService::class)->solde($order);
        }
        $lines[] = 'RESTE À PAYER : ' . \App\Support\Montant::decimal($total) . ' FCFA';
        $content = $this->content($lines);

        return [['key' => 'table:' . hash('sha256', $content), 'type' => 'ticket_table', 'destination' => 'caisse', 'content' => $content, 'guard' => ['orders' => $orders->pluck('id')->all(), 'items' => $orders->flatMap(fn ($order) => $order->orderItems->reject(fn ($item) => in_array($item->status, ['cancelled', 'canceled'], true))->pluck('id'))->all()]]];
    }

    private function content(array $lines): string
    {
        $text = implode("\n", array_filter($lines, fn ($line): bool => $line !== ''));
        if (mb_strlen($text) > 30000) {
            throw ValidationException::withMessages(['document' => 'Ticket trop volumineux.']);
        }

        return $text;
    }
}
