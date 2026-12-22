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
                $orderDate = $batch->order->created_at?->format('d/m/Y H:i') ?? '-';
                $layout    = new ThermalTicketLayout($kitchen ? 'BON CUISINE' : 'TICKET DE CAISSE — À RÉGLER');
                if ($copy->impression_origine_id) {
                    $layout->text('DUPLICATA', 'heading', true, 'center');
                }
                $layout->text('Commande #' . $batch->order_id, 'large', true, 'center')
                    ->text($batch->order->type === 'a_emporter' ? 'À EMPORTER' : ($batch->order->table?->label ?? 'Sur place'), 'heading', true, 'center')
                    ->text('BON N° ' . $batch->numero, 'heading', true, 'center')
                    ->text('Serveur : ' . ($batch->order->server?->username ?? '-'), 'small', false, 'center')
                    ->text('Commande du ' . $orderDate, 'normal', true, 'center')
                    ->text($batch->order->commentaire ? 'Consigne : ' . $batch->order->commentaire : null, 'normal', true);
                if ($batch->commentaire !== $batch->order->commentaire) {
                    $layout->text($batch->commentaire ? 'Complément : ' . $batch->commentaire : null, 'normal', true);
                }
                $layout->rule()->columns('Qté / Article', $kitchen ? '' : 'Montant', false, 'small');
                foreach ($items as $item) {
                    $layout->item((int) $item->quantity, $item->designation ?? $item->article?->name ?? 'Article', $kitchen ? null : ThermalTicketLayout::money($item->price * $item->quantity), comment: $item->commentaire);
                }
                if (! $kitchen) {
                    $layout->rule()->columns('TOTAL DU BON', ThermalTicketLayout::money($items->sum(fn ($item) => $item->price * $item->quantity)), true)
                        ->text('À régler — ne vaut pas reçu de paiement', 'small', false, 'center');
                }
                $result[] = ['key' => 'preparation:' . $batch->id . ':' . $data['key'] . ':' . $copy->type, 'type' => $copy->type, 'destination' => $kitchen ? 'cuisine' : 'caisse', 'content' => ThermalTicketLayout::plainText($layout->snapshot()), 'layout' => $layout->snapshot(), 'guard' => ['orders' => [$batch->order_id], 'items' => $items->pluck('id')->all()]];
            }

            return $result;
        }
        if ($data['type'] === 'receipt') {
            $payment = Encaissement::findOrFail($data['id']);
            abort_unless($actor->canOperateCash() && (int) $payment->user_id === (int) $actor->id, 403);
            $branding = \App\Support\ReceiptBranding::details();
            $layout   = new ThermalTicketLayout('TICKET CLIENT', $branding);
            $layout->text('Règlement #' . $payment->id, 'normal', true)
                ->text($payment->encaisse_le->format('d/m/Y H:i'), 'small')
                ->text('Caissier : ' . $actor->username, 'small');
            foreach (OrderTicketDetails::forReceipt($payment) as $order) {
                $layout->rule()->text('Commande #' . $order['order_id'], 'normal', true, 'center')
                    ->text('Commande du ' . ($order['created_at'] ?? '-'), 'small')
                    ->text(($order['type'] ?? '') === 'a_emporter' ? 'À EMPORTER' : ($order['table'] ?? 'Sur place'), 'normal', true)
                    ->text('Serveur : ' . ($order['server_name'] ?? '-'), 'small')
                    ->text(! empty($order['commentaire']) ? 'Consigne : ' . $order['commentaire'] : null, 'normal', true)
                    ->tableRow(['Réf.', 'Désignation', 'P.U.', 'P.T.'], true);
                foreach ($order['items'] ?? [] as $item) {
                    $reference = (string) ($item['article_id'] ?? (isset($item['order_item_id']) ? 'L' . $item['order_item_id'] : '—'));
                    $layout->tableRow([$reference, $item['quantity'] . ' × ' . $item['designation'], ThermalTicketLayout::money($item['price']), ThermalTicketLayout::money($item['total'])]);
                    $layout->text(! empty($item['commentaire']) ? 'Consigne : ' . $item['commentaire'] : null, 'small');
                }
                foreach (['annule' => 'Annulé', 'remise' => 'Remise', 'solde' => 'Solde restant'] as $field => $label) {
                    $layout->columns($label, ThermalTicketLayout::money($order[$field] ?? '0'), false, 'small');
                }
            }
            $layout->rule()->columns('Mode :', \App\Support\PaymentMode::label($payment->mode), false, 'small')
                ->columns('TOTAL ENCAISSÉ', ThermalTicketLayout::money($payment->montant), true);
            if ($payment->montant_recu !== null) {
                $layout->columns('Espèces reçues', ThermalTicketLayout::money($payment->montant_recu))
                    ->columns('Monnaie rendue', ThermalTicketLayout::money($payment->monnaie_rendue), true);
            }
            $layout->rule()->text('Merci de votre visite', 'small', false, 'center')->text($payment->uuid, 'small', false, 'center');

            return [['key' => 'receipt:' . $payment->id, 'type' => 'reglement_client', 'destination' => 'caisse', 'content' => ThermalTicketLayout::plainText($layout->snapshot()), 'layout' => $layout->snapshot(), 'guard' => []]];
        }
        if ($data['type'] === 'cash_report') {
            $session = \App\Models\SessionCaisse::findOrFail($data['id']);
            abort_unless($actor->hasRole('admin') || $actor->hasRole('superviseur') || ((int) $session->user_id === (int) $actor->id && $actor->canOperateCash()), 403);
            $cashier        = User::find($session->user_id);
            $motif          = \App\Models\EvenementAudit::query()->where('action', 'caisse.cloturee')->where('objet_type', 'session_caisse')->where('objet_uuid', $session->uuid)->latest('id')->value('motif');
            $encaissements  = Encaissement::query()->where('session_caisse_id', $session->id)->orderBy('encaisse_le')->orderBy('id')->get();
            $decaissements  = \App\Models\Decaissement::query()->where('session_caisse_id', $session->id)->orderBy('survenu_le')->orderBy('id')->get();
            $remboursements = \App\Models\Remboursement::query()->where('session_caisse_id', $session->id)->orderBy('encaisse_le')->orderBy('id')->get();
            $bilan          = $session->bilan_cloture ?: app(CaisseService::class)->bilan($session);
            $layout         = new ThermalTicketLayout('RAPPORT DE CAISSE');
            $layout->text('Session #' . $session->id, 'normal', true)
                ->text('Caissier : ' . ($cashier?->username ?? '-'), 'small')
                ->text('Date op. : ' . ($session->date_operationnelle?->format('d/m/Y') ?? '-'), 'small')
                ->text('Ouverture : ' . ($session->ouverte_le?->format('d/m/Y H:i') ?? '-'), 'small')
                ->text('Clôture : ' . ($session->cloturee_le?->format('d/m/Y H:i') ?? 'EN COURS'), 'small')
                ->rule()->columns('Fond initial', ThermalTicketLayout::money((string) $session->fond_initial), false, 'small');
            $layout->text('ENCAISSEMENTS', 'heading', true, 'left')->rule();
            foreach ($encaissements as $e) {
                $layout->text(($e->encaisse_le?->format('H:i') ?? '') . ' #' . $e->id . ' ' . \App\Support\PaymentMode::label((string) $e->mode), 'small')
                    ->columns('Montant', ThermalTicketLayout::money((string) $e->montant), false, 'small');
            }
            if ($encaissements->isEmpty()) {
                $layout->text('Aucun encaissement', 'small');
            }
            $layout->rule()->text('DÉCAISSEMENTS', 'heading', true, 'left')->rule();
            foreach ($decaissements as $d) {
                $layout->text(($d->survenu_le?->format('H:i') ?? '') . ' ' . ($d->motif ?? '-'), 'small')
                    ->columns('Montant', ThermalTicketLayout::money((string) $d->montant), false, 'small');
            }
            if ($decaissements->isEmpty()) {
                $layout->text('Aucun décaissement', 'small');
            }
            $layout->rule()->text('REMBOURSEMENTS', 'heading', true, 'left')->rule();
            foreach ($remboursements as $r) {
                $layout->text(($r->encaisse_le?->format('H:i') ?? '') . ' ' . ($r->motif ?? '-'), 'small')
                    ->columns('Montant', ThermalTicketLayout::money((string) $r->montant), false, 'small');
            }
            if ($remboursements->isEmpty()) {
                $layout->text('Aucun remboursement', 'small');
            }
            $layout->rule()->text('BILAN', 'heading', true, 'left');
            foreach (['encaissements_especes' => 'Encaissements espèces', 'remboursements_especes' => 'Remboursements espèces', 'decaissements' => 'Décaissements', 'attendu' => 'Espèces attendues'] as $key => $label) {
                $value = (string) ($bilan[$key] ?? '0.00');
                $layout->columns($label, ThermalTicketLayout::money($value), $key === 'attendu', 'small');
            }
            $layout->columns('Montant compté', ThermalTicketLayout::money((string) ($session->montant_compte ?? '0.00')), false, 'small')
                ->columns('Écart', ThermalTicketLayout::money((string) ($session->ecart ?? '0.00')), true, 'small');
            if ($motif) {
                $layout->text('Motif écart : ' . $motif, 'small');
            }
            $layout->rule()->text('Fin de rapport', 'small', false, 'center');

            return [['key' => 'cash-report:' . $session->id, 'type' => 'rapport_caisse', 'destination' => 'caisse', 'content' => ThermalTicketLayout::plainText($layout->snapshot()), 'layout' => $layout->snapshot(), 'guard' => []]];
        }
        abort_unless($actor->canTakeOrders(), 403);
        $orders = Order::with(['orderItems.article', 'table', 'server', 'preparations'])->whereIn('id', $data['order_ids'])->orderBy('id')->get();
        abort_unless($orders->count() === count($data['order_ids']), 404);
        $layout = new ThermalTicketLayout('TICKET DE TABLE');
        $total  = 0;
        foreach ($orders as $order) {
            abort_unless((int) $order->server_id === (int) $actor->id, 403);
            abort_if(in_array($order->status, ['cancelled', 'canceled'], true), 422, 'Commande annulée.');
            $snapshot          = OrderTicketDetails::snapshot($order);
            $preparationNumber = $order->preparations->max('numero');
            $layout->text('Commande #' . $order->id, 'large', true, 'center')
                ->text($order->type === 'a_emporter' ? 'À EMPORTER' : ($snapshot['table'] ?? 'Sur place'), 'heading', true, 'center')
                ->text($preparationNumber === null ? 'BON NON ÉMIS' : 'BON N° ' . $preparationNumber, 'heading', true, 'center')
                ->text('Serveur : ' . $snapshot['server_name'], 'small', false, 'center')
                ->text('Commande du ' . ($snapshot['created_at'] ?? '-'), 'normal', true, 'center')
                ->text(! empty($snapshot['commentaire']) ? 'Consigne : ' . $snapshot['commentaire'] : null, 'normal', true)
                ->rule()->columns('Qté / Article', 'Montant', false, 'small');
            foreach ($snapshot['items'] as $item) {
                $layout->item((int) $item['quantity'], $item['designation'], ThermalTicketLayout::money($item['total']), comment: $item['commentaire'] ?? null);
            }
            $total += app(EncaissementService::class)->solde($order);
        }
        $layout->rule()->columns('RESTE À PAYER', ThermalTicketLayout::money(\App\Support\Montant::decimal($total)), true)
            ->text('Ne vaut pas reçu de paiement', 'small', false, 'center');
        $content = ThermalTicketLayout::plainText($layout->snapshot());

        return [['key' => 'table:' . hash('sha256', $content), 'type' => 'ticket_table', 'destination' => 'caisse', 'content' => $content, 'layout' => $layout->snapshot(), 'guard' => ['orders' => $orders->pluck('id')->all(), 'items' => $orders->flatMap(fn ($order) => $order->orderItems->reject(fn ($item) => in_array($item->status, ['cancelled', 'canceled'], true))->pluck('id'))->all()]]];
    }
}
