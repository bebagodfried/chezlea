<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\EvenementAudit;
use App\Models\Order;
use App\Models\User;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderSettlementService
{
    public function settle(Order $order, int $actorId): void
    {
        $actor = User::query()->findOrFail($actorId);
        throw_unless($actor->canOperateCash(), \Illuminate\Auth\Access\AuthorizationException::class);
        Gate::forUser($actor)->authorize('cash.manage');
        $this->settleFromLedger($order, $actorId);
    }

    public function settleAfterCancellation(Order $order, int $actorId): void
    {
        Gate::forUser(User::query()->findOrFail($actorId))->authorize('orders.cancel');
        $this->settleFromLedger($order, $actorId);
    }

    private function settleFromLedger(Order $order, int $actorId): void
    {
        DB::transaction(function () use ($order, $actorId): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $status = OrderStatus::fromStored($locked->status);
            if ($status === OrderStatus::Paid) {
                return;
            }
            if (! $status->canTransitionTo(OrderStatus::Paid)) {
                throw ValidationException::withMessages(['order_ids' => 'Cette commande ne peut pas être soldée.']);
            }
            $paid = 0;
            foreach ($locked->paiements()->lockForUpdate()->get() as $payment) {
                $paid += ($payment->nature === 'remboursement' ? -1 : 1) * Montant::centimes((string) $payment->montant);
            }
            $net = OrderBalance::net($locked);
            if ($paid < $net) {
                throw ValidationException::withMessages(['order_ids' => 'Le solde doit être réglé avant de terminer la commande.']);
            }
            $locked->update(['status' => OrderStatus::Paid->value]);
            EvenementAudit::query()->create([
                'user_id' => $actorId, 'action' => 'commande.soldee', 'objet_type' => 'order', 'objet_uuid' => $locked->uuid,
                'avant'   => ['status' => $status->value], 'apres' => ['status' => OrderStatus::Paid->value, 'montant_paye' => Montant::decimal($paid)], 'survenu_le' => now(),
            ]);
            SyncOutbox::record('order.paid', $locked, [], $actorId);
            $order->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
