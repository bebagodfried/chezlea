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
    /** @return list<array{key:string, type:string, destination:string, content:string, layout:array, guard:array}> */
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
                $lines  = ['CHEZ LÉA', $kitchen ? 'BON CUISINE' : 'TICKET DE CAISSE — À RÉGLER', $copy->impression_origine_id ? 'DUPLICATA' : '', 'Commande #' . $batch->order_id . ' — Bon n° ' . $batch->numero, $batch->created_at->format('d/m/Y H:i'), $batch->order->type === 'a_emporter' ? 'À EMPORTER' : ($batch->order->table?->label ?? 'Sur place'), 'Serveur : ' . ($batch->order->server?->username ?? '-'), $batch->order->commentaire ?? '', $batch->commentaire ?? ''];
                $layout = new ThermalTicketLayout($kitchen ? 'BON CUISINE' : 'TICKET À RÉGLER');
                if ($copy->impression_origine_id) {
                    $layout->text('DUPLICATA', 'heading', true, 'center');
                }
                $layout->text('Commande #' . $batch->order_id . ' — Bon n° ' . $batch->numero, 'normal', true)
                    ->text($batch->created_at->format('d/m/Y H:i'), 'small')
                    ->text($batch->order->type === 'a_emporter' ? 'À EMPORTER' : ($batch->order->table?->label ?? 'Sur place'), 'heading', true, 'center')
                    ->text('Serveur : ' . ($batch->order->server?->username ?? '-'), 'small')
                    ->text($batch->order->commentaire ? 'Commande : ' . $batch->order->commentaire : null, 'normal', true);
                if ($batch->commentaire !== $batch->order->commentaire) {
                    $layout->text($batch->commentaire ? 'Complément : ' . $batch->commentaire : null, 'normal', true);
                }
                $layout->rule()->columns('Qté / Article', $kitchen ? '' : 'Montant', false, 'small');
                foreach ($items as $item) {
                    $layout->item((int) $item->quantity, $item->designation ?? $item->article?->name ?? 'Article', $kitchen ? null : ThermalTicketLayout::money($item->price * $item->quantity), $item->article?->description, $item->commentaire);
                    $lines[] = $item->quantity . ' × ' . ($item->designation ?? $item->article?->name);
                    $lines[] = $item->article?->description ?? '';
                    $lines[] = $item->commentaire ?? '';
                    if (! $kitchen) {
                        $lines[] = $item->price . ' × ' . $item->quantity . ' = ' . ($item->price * $item->quantity) . ' FCFA';
                    }
                }
                if (! $kitchen) {
                    $lines[] = 'Total de ce bon : ' . $items->sum(fn ($item) => $item->price * $item->quantity) . ' FCFA';
                    $layout->rule()->columns('TOTAL DU BON', ThermalTicketLayout::money($items->sum(fn ($item) => $item->price * $item->quantity)), true)
                        ->text('À régler — ne vaut pas reçu de paiement', 'small', false, 'center');
                }
                $result[] = ['key' => 'preparation:' . $batch->id . ':' . $data['key'] . ':' . $copy->type, 'type' => $copy->type, 'destination' => $kitchen ? 'cuisine' : 'caisse', 'content' => $this->content($lines), 'layout' => $layout->snapshot(), 'guard' => ['orders' => [$batch->order_id], 'items' => $items->pluck('id')->all()]];
            }

            return $result;
        }
        if ($data['type'] === 'receipt') {
            $payment = Encaissement::findOrFail($data['id']);
            abort_unless($actor->canOperateCash() && (int) $payment->user_id === (int) $actor->id, 403);
            $lines    = ['CHEZ LÉA', 'TICKET CLIENT', 'Règlement ' . $payment->uuid, $payment->encaisse_le->format('d/m/Y H:i'), 'Caissier : ' . $actor->username];
            $branding = \App\Support\ReceiptBranding::details();
            $lines    = [...$lines, ...$branding['lines']];
            $layout   = new ThermalTicketLayout('TICKET CLIENT', $branding);
            $layout->text('Règlement #' . $payment->id, 'normal', true)
                ->text($payment->encaisse_le->format('d/m/Y H:i'), 'small')
                ->text('Caissier : ' . $actor->username, 'small');
            foreach (OrderTicketDetails::forReceipt($payment) as $order) {
                $layout->rule()->text('Commande #' . $order['order_id'], 'normal', true)
                    ->text(($order['type'] ?? '') === 'a_emporter' ? 'À EMPORTER' : ($order['table'] ?? 'Sur place'), 'normal', true)
                    ->text('Serveur : ' . ($order['server_name'] ?? '-'), 'small')
                    ->text(! empty($order['commentaire']) ? 'Consigne : ' . $order['commentaire'] : null, 'normal', true)
                    ->tableRow(['Réf.', 'Désignation', 'P.U.', 'P.T.'], true);
                $lines[] = 'Réf. | Désignation | P.U. | P.T.';
                $lines[] = 'Commande #' . $order['order_id'];
                $lines[] = ($order['type'] ?? '') === 'a_emporter' ? 'À EMPORTER' : ($order['table'] ?? 'Sur place');
                $lines[] = 'Serveur : ' . ($order['server_name'] ?? '-');
                $lines[] = $order['commentaire'] ?? '';
                foreach ($order['items'] ?? [] as $item) {
                    $reference = (string) ($item['article_id'] ?? (isset($item['order_item_id']) ? 'L' . $item['order_item_id'] : '—'));
                    $layout->tableRow([$reference, $item['quantity'] . ' × ' . $item['designation'], ThermalTicketLayout::money($item['price']), ThermalTicketLayout::money($item['total'])]);
                    $layout->text($item['description'] ?? null, 'small')->text($item['commentaire'] ?? null, 'small');
                    $lines[] = $item['quantity'] . ' × ' . $item['designation'] . ' — ' . $item['total'] . ' FCFA';
                    $lines[] = $item['description'] ?? '';
                    $lines[] = $item['commentaire'] ?? '';
                }
                $lines[] = 'Annulé : ' . ($order['annule'] ?? '0') . ' — Remise : ' . ($order['remise'] ?? '0') . ' FCFA';
                $lines[] = 'Solde restant : ' . ($order['solde'] ?? '0') . ' FCFA';
                foreach (['annule' => 'Annulé', 'remise' => 'Remise', 'solde' => 'Solde restant'] as $field => $label) {
                    $layout->columns($label, ThermalTicketLayout::money($order[$field] ?? '0'), false, 'small');
                }
            }
            $lines[] = 'Mode : ' . \App\Support\PaymentMode::label($payment->mode) . ' — Remise : ' . $payment->remise . ' FCFA';
            $lines[] = 'TOTAL ENCAISSÉ : ' . $payment->montant . ' FCFA';
            if ($payment->montant_recu !== null) {
                $lines[] = 'ESPÈCES REÇUES : ' . $payment->montant_recu . ' FCFA';
                $lines[] = 'MONNAIE RENDUE : ' . $payment->monnaie_rendue . ' FCFA';
            }
            $layout->rule()->columns('Mode de paiement', \App\Support\PaymentMode::label($payment->mode), false, 'small')
                ->columns('TOTAL ENCAISSÉ', ThermalTicketLayout::money($payment->montant), true);
            if ($payment->montant_recu !== null) {
                $layout->columns('Espèces reçues', ThermalTicketLayout::money($payment->montant_recu))
                    ->columns('Monnaie rendue', ThermalTicketLayout::money($payment->monnaie_rendue), true);
            }
            $layout->rule()->text('Merci de votre visite', 'small', false, 'center')->text($payment->uuid, 'small', false, 'center');

            return [['key' => 'receipt:' . $payment->id, 'type' => 'reglement_client', 'destination' => 'caisse', 'content' => $this->content($lines), 'layout' => $layout->snapshot(), 'guard' => []]];
        }
        abort_unless($actor->canTakeOrders(), 403);
        $orders = Order::with(['orderItems.article', 'table', 'server'])->whereIn('id', $data['order_ids'])->orderBy('id')->get();
        abort_unless($orders->count() === count($data['order_ids']), 404);
        $lines  = ['CHEZ LÉA', 'TICKET DE TABLE — NE VAUT PAS REÇU'];
        $layout = new ThermalTicketLayout('TICKET DE TABLE');
        $total  = 0;
        foreach ($orders as $order) {
            abort_unless((int) $order->server_id === (int) $actor->id, 403);
            abort_if(in_array($order->status, ['cancelled', 'canceled'], true), 422, 'Commande annulée.');
            $snapshot = OrderTicketDetails::snapshot($order);
            $lines[]  = 'Commande #' . $order->id . ' — ' . ($order->type === 'a_emporter' ? 'À EMPORTER' : ($snapshot['table'] ?? 'Sur place'));
            $lines[]  = 'Serveur : ' . $snapshot['server_name'];
            $layout->text('Commande #' . $order->id, 'normal', true)
                ->text($order->type === 'a_emporter' ? 'À EMPORTER' : ($snapshot['table'] ?? 'Sur place'), 'heading', true, 'center')
                ->text('Serveur : ' . $snapshot['server_name'], 'small')
                ->rule()->columns('Qté / Article', 'Montant', false, 'small');
            foreach ($snapshot['items'] as $item) {
                $layout->item((int) $item['quantity'], $item['designation'], ThermalTicketLayout::money($item['total']));
                $lines[] = $item['quantity'] . ' × ' . $item['designation'] . ' — ' . $item['total'] . ' FCFA';
            }
            $total += app(EncaissementService::class)->solde($order);
        }
        $lines[] = 'RESTE À PAYER : ' . \App\Support\Montant::decimal($total) . ' FCFA';
        $content = $this->content($lines);
        $layout->rule()->columns('RESTE À PAYER', ThermalTicketLayout::money(\App\Support\Montant::decimal($total)), true)
            ->text('Ne vaut pas reçu de paiement', 'small', false, 'center');

        return [['key' => 'table:' . hash('sha256', $content), 'type' => 'ticket_table', 'destination' => 'caisse', 'content' => $content, 'layout' => $layout->snapshot(), 'guard' => ['orders' => $orders->pluck('id')->all(), 'items' => $orders->flatMap(fn ($order) => $order->orderItems->reject(fn ($item) => in_array($item->status, ['cancelled', 'canceled'], true))->pluck('id'))->all()]]];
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
