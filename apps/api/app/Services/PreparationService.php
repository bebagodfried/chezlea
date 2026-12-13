<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PreparationStatus;
use App\Models\BonPreparation;
use App\Models\EvenementAudit;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

class PreparationService
{
    public function serveOrder(Order $order, User $actor): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('orders.serve', $locked);
            if (in_array($locked->status, ['cancelled', 'canceled'], true) || $locked->date_validation === null) {
                throw ValidationException::withMessages(['order' => 'Seule une commande validée et non annulée peut être remise.']);
            }
            $batches = $locked->preparations()->whereHas('items', fn ($items) => $items->whereNotIn('status', ['cancelled', 'canceled']))->orderBy('id')->lockForUpdate()->get();
            if ($batches->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'Cette commande ne contient aucun article à remettre.']);
            }
            foreach ($batches as $batch) {
                $this->transition($batch, $actor, 'served', $batch->status);
            }

            return $locked;
        }, attempts: 3);
    }

    public function transition(BonPreparation $batch, User $actor, string $target, string $expected): BonPreparation
    {
        return DB::transaction(function () use ($batch, $actor, $target, $expected): BonPreparation {
            $order  = Order::query()->whereKey($batch->order_id)->lockForUpdate()->firstOrFail();
            $locked = BonPreparation::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('preparations.update', [$locked, $target]);
            if ($locked->items()->whereNotIn('status', ['cancelled', 'canceled'])->doesntExist() || $locked->emise_le === null || in_array($order->status, ['cancelled', 'canceled'], true)) {
                throw ValidationException::withMessages(['status' => 'La commande doit être validée et ne doit pas être annulée.']);
            }
            $current = PreparationStatus::from($locked->status);
            $next    = PreparationStatus::from($target);
            if ($current === $next) {
                return $locked;
            }
            if ($current->value !== $expected || $next !== PreparationStatus::Served) {
                throw ValidationException::withMessages(['status' => 'Le bon a changé ou cette transition est interdite. Actualisez la liste.']);
            }
            $timestamp = match ($next) {
                PreparationStatus::Preparing => 'preparee_le',
                PreparationStatus::Ready     => 'prete_le',
                PreparationStatus::Served    => 'servie_le',
                default                      => throw new LogicException('Transition invalide.'),
            };
            $locked->forceFill(['status' => $next->value, $timestamp => now()])->save();
            EvenementAudit::query()->create([
                'user_id' => $actor->id, 'action' => 'preparation.' . $next->value, 'objet_type' => 'bon_preparation', 'objet_uuid' => $locked->uuid,
                'avant'   => ['status' => $current->value], 'apres' => ['status' => $next->value, 'order_uuid' => $order->uuid], 'survenu_le' => now(),
            ]);
            SyncOutbox::record('preparation.' . $next->value, $locked, [], (int) $actor->id);

            return $locked;
        });
    }
}
