<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Encaissement;
use App\Models\EvenementAudit;
use App\Models\Order;
use App\Models\Paiement;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EncaissementService
{
    public function __construct(private CaisseService $caisse, private OrderSettlementService $settlement) {}

    public function solde(Order $order): int
    {
        return OrderBalance::summary($order, true)['due'];
    }

    /**
     * @param list<int> $orderIds
     */
    public function encaisser(int $userId, int $sessionId, array $orderIds, string $amount, string $remise, string $mode, string $key, ?string $received = null): Encaissement
    {
        $actor = \App\Models\User::query()->findOrFail($userId);
        throw_unless($actor->canOperateCash(), \Illuminate\Auth\Access\AuthorizationException::class);
        sort($orderIds);
        $remiseCentimes = Montant::centimes($remise);
        $amountCentimes = Montant::centimes($amount);
        $received       = $mode === 'especes' ? Montant::decimal(Montant::centimes($received ?? $amount)) : null;
        $change         = $received === null ? null : Montant::decimal(Montant::centimes($received) - $amountCentimes);
        if ($received !== null && Montant::centimes($received) < $amountCentimes) {
            throw ValidationException::withMessages(['montant_recu' => 'Le montant reçu est inférieur au montant à régler.']);
        }
        if ($remiseCentimes < 0) {
            throw ValidationException::withMessages(['remise' => 'La remise est invalide.']);
        }

        /** @var Encaissement $result */
        $result = DB::transaction(function () use ($userId, $sessionId, $orderIds, $amount, $amountCentimes, $remise, $remiseCentimes, $mode, $key, $received, $change): Encaissement {
            \App\Models\User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $existing = Encaissement::query()->where('cle_idempotence', $key)->first();
            if ($existing instanceof Encaissement) {
                if ((int) $existing->getAttribute('session_caisse_id') !== $sessionId || (int) $existing->getAttribute('user_id') !== $userId) {
                    throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé d’idempotence a déjà été utilisée.']);
                }

                if ($existing->order_ids !== $orderIds || (string) $existing->montant !== $amount || (string) $existing->remise !== $remise || $existing->mode !== $mode || ($existing->montant_recu ?? ($mode === 'especes' ? (string) $existing->montant : null)) !== $received) {
                    throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé a déjà été utilisée pour un autre paiement.']);
                }

                return $existing;
            }

            if (! in_array($mode, CashPolicyService::enabledModes(), true)) {
                throw ValidationException::withMessages(['mode' => 'Ce mode de règlement est désactivé.']);
            }
            if ($remiseCentimes > 0 && ! config('cash.discounts', true)) {
                throw ValidationException::withMessages(['remise' => 'Les remises sont désactivées.']);
            }
            $session = $this->caisse->verrouiller($sessionId, $userId);
            $orders  = Order::query()->with(['orderItems.article', 'table', 'server'])->whereIn('id', $orderIds)->lockForUpdate()->get()->keyBy('id');
            if ($orders->count() !== count($orderIds)) {
                throw ValidationException::withMessages(['order_ids' => 'Certaines commandes sont introuvables.']);
            }

            $soldes   = [];
            $totalDue = 0;
            foreach ($orderIds as $orderId) {
                $order = $orders->get($orderId);
                if (! $order instanceof Order) {
                    continue;
                }
                if (in_array($order->status, ['cancelled', 'canceled'], true) || $order->orderItems()->whereIn('status', ['cancelled', 'canceled'])->whereNull('annulation_id')->lockForUpdate()->get()->isNotEmpty()) {
                    throw ValidationException::withMessages(['order_ids' => 'Une commande annulée ne peut pas être encaissée.']);
                }
                $solde = $this->solde($order);
                if ($solde <= 0) {
                    throw ValidationException::withMessages(['order_ids' => 'Une commande sélectionnée est déjà soldée.']);
                }
                $soldes[$orderId] = $solde;
                $totalDue += $solde;
            }

            if ($remiseCentimes > $totalDue) {
                throw ValidationException::withMessages(['remise' => 'La remise dépasse le montant dû.']);
            }

            // Répartit la remise proportionnellement au solde (reste sur la dernière ligne).
            $remiseRestante   = $remiseCentimes;
            $allocatedRemises = [];
            $ids              = array_values($orderIds);
            foreach ($ids as $index => $orderId) {
                $solde = $soldes[$orderId];
                if ($index === count($ids) - 1) {
                    $allocated = $remiseRestante;
                } else {
                    $allocated = (int) floor($remiseCentimes * ($solde / max(1, $totalDue)));
                    $allocated = min($allocated, $remiseRestante, $solde);
                }
                $allocatedRemises[$orderId] = $allocated;
                $remiseRestante -= $allocated;
            }

            $netDue = $totalDue - $remiseCentimes;
            if ($amountCentimes < $netDue && ! config('cash.partial_payments', true)) {
                throw ValidationException::withMessages(['montant' => 'Le règlement intégral est obligatoire. Les paiements partiels sont désactivés.']);
            }
            if ($amountCentimes > $netDue) {
                throw ValidationException::withMessages(['montant' => 'Le montant dépasse le solde des commandes sélectionnées (après remise).']);
            }
            if ($amountCentimes <= 0 && $netDue > 0) {
                throw ValidationException::withMessages(['montant' => 'Le montant doit être supérieur à zéro.']);
            }

            $details   = [];
            $remaining = $amountCentimes;
            foreach ($orderIds as $orderId) {
                $order = $orders->get($orderId);
                if (! $order instanceof Order) {
                    continue;
                }
                $total              = Montant::centimes((string) $order->getAttribute('total'));
                $oldRemise          = Montant::centimes((string) ($order->getAttribute('remise') ?? '0'));
                $allocated          = $allocatedRemises[$orderId] ?? 0;
                $newRemise          = $oldRemise + $allocated;
                $due                = max(0, OrderBalance::net($order) - $allocated);
                $soldeBefore        = $soldes[$orderId];
                $soldeAfterDiscount = max(0, $soldeBefore - $allocated);
                $applied            = min($soldeAfterDiscount, $remaining);

                if ($allocated > 0) {
                    $order->forceFill(['remise' => Montant::decimal($newRemise)])->save();
                }

                $details[] = [
                    'order_id'   => $order->getKey(),
                    'order_uuid' => $order->getAttribute('uuid'),
                    'total'      => Montant::decimal($total),
                    'remise'     => Montant::decimal($allocated),
                    'du'         => Montant::decimal($due),
                    'annule'     => Montant::decimal(max(0, $total - $newRemise - $due)),
                    'montant'    => Montant::decimal($applied),
                    'solde'      => Montant::decimal($soldeAfterDiscount - $applied),
                ] + OrderTicketDetails::snapshot($order);
                $remaining -= $applied;
            }

            $event = Encaissement::query()->create([
                'cle_idempotence'   => $key,
                'session_caisse_id' => $session->getKey(),
                'user_id'           => $userId,
                'montant'           => $amount,
                'montant_recu'      => $received,
                'monnaie_rendue'    => $change,
                'remise'            => $remise,
                'mode'              => $mode,
                'order_ids'         => $orderIds,
                'details'           => $details,
                'encaisse_le'       => now(),
            ]);

            foreach ($details as $line) {
                $lineAmount = Montant::centimes((string) $line['montant']);
                if ($lineAmount <= 0) {
                    continue;
                }
                Paiement::query()->create([
                    'order_id'          => $line['order_id'],
                    'session_caisse_id' => $session->getKey(),
                    'encaissement_id'   => $event->getKey(),
                    'user_id'           => $userId,
                    'montant'           => $line['montant'],
                    'mode'              => $mode,
                    'nature'            => 'encaissement',
                    'encaisse_le'       => now(),
                ]);
            }

            foreach ($orders as $order) {
                if ($this->solde($order) === 0) {
                    $this->settlement->settle($order, $userId);
                }
            }

            EvenementAudit::query()->create([
                'user_id'    => $userId,
                'action'     => 'paiement.encaisse',
                'objet_type' => 'encaissement',
                'objet_uuid' => $event->getAttribute('uuid'),
                'apres'      => ['montant' => $amount, 'remise' => $remise, 'mode' => $mode, 'order_ids' => $orderIds, 'montant_recu' => $received, 'monnaie_rendue' => $change],
                'survenu_le' => now(),
            ]);
            SyncOutbox::record('encaissement.created', $event, ['order_ids' => $orderIds, 'montant' => $amount, 'remise' => $remise, 'mode' => $mode, 'montant_recu' => $received, 'monnaie_rendue' => $change]);

            return $event;
        });

        return $result;
    }
}
