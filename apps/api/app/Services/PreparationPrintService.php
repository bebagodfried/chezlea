<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BonPreparation;
use App\Models\EvenementAudit;
use App\Models\Impression;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PreparationPrintService
{
    public function generate(BonPreparation $batch, User $actor, string $key, bool $issue): string
    {
        throw_unless($actor->canOperateCash() || ($actor->canTakeOrders() && (int) $batch->order?->server_id === (int) $actor->id), \Illuminate\Auth\Access\AuthorizationException::class);
        Gate::forUser($actor)->authorize('preparations.print', $batch);
        try {
            return DB::transaction(function () use ($batch, $actor, $key, $issue): string {
                $order  = Order::query()->whereKey($batch->order_id)->lockForUpdate()->firstOrFail();
                $locked = BonPreparation::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
                if (in_array($order->status, ['cancelled', 'canceled'], true)) {
                    throw ValidationException::withMessages(['preparation' => 'Les bons d’une commande annulée ne peuvent pas être émis.']);
                }
                $existing = Impression::query()->where('cle_idempotence', $key)->first();
                if ($existing instanceof Impression) {
                    if ((int) $existing->bon_preparation_id !== (int) $locked->id || (int) $existing->user_id !== (int) $actor->id) {
                        throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé désigne déjà une autre impression.']);
                    }

                    return $key;
                }
                if ($issue && $locked->emise_le !== null) {
                    return (string) Impression::query()->where('bon_preparation_id', $locked->id)->where('type', 'bon_cuisine')->oldest('id')->value('cle_idempotence');
                }
                if (! $issue && $locked->emise_le === null) {
                    throw ValidationException::withMessages(['preparation' => 'Confirmez d’abord l’émission de ce bon.']);
                }
                if ($locked->items()->whereNotIn('status', ['cancelled', 'canceled'])->doesntExist()) {
                    throw ValidationException::withMessages(['preparation' => 'Ce bon ne contient aucun article.']);
                }
                if ($issue) {
                    $locked->forceFill(['emise_le' => now()])->save();
                }
                foreach (['bon_cuisine', 'ticket_client'] as $type) {
                    $previous = Impression::query()->where('bon_preparation_id', $locked->id)->where('type', $type)->latest('id')->first();
                    $print    = Impression::query()->create([
                        'bon_preparation_id' => $locked->id, 'order_id' => $order->id, 'user_id' => $actor->id,
                        'type'               => $type, 'cle_idempotence' => $key, 'impression_origine_id' => $previous?->id,
                        'statut'             => 'document_genere', 'tentatives' => 1,
                    ]);
                    SyncOutbox::record('impression.created', $print, [], (int) $actor->id);
                }
                EvenementAudit::query()->create([
                    'user_id' => $actor->id, 'action' => $issue ? 'bon.emis' : 'bon.reimprime', 'objet_type' => 'bon_preparation', 'objet_uuid' => $locked->uuid,
                    'apres'   => ['cle_impression' => $key, 'order_uuid' => $order->uuid, 'numero' => $locked->numero], 'survenu_le' => now(),
                ]);
                if ($issue) {
                    SyncOutbox::record('preparation.issued', $locked, [], (int) $actor->id);
                }

                return $key;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé désigne déjà une autre impression.']);
        }
    }
}
