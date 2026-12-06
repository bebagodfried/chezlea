<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Annulation;
use App\Models\Article;
use App\Models\Decaissement;
use App\Models\DurableRecord;
use App\Models\EvenementAudit;
use App\Models\MouvementStock;
use App\Models\Order;
use App\Models\Paiement;
use App\Models\Remboursement;
use App\Models\User;
use App\Support\Montant;
use Brick\Math\BigInteger;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CorrectionService
{
    public function __construct(private CaisseService $cash, private OrderSettlementService $settlement) {}

    /** @param list<int> $itemIds */
    public function cancel(Order $order, User $actor, array $itemIds, string $reason, bool $restore, string $key): Annulation
    {
        Gate::forUser($actor)->authorize('orders.cancel');
        sort($itemIds);

        return $this->execute(Annulation::class, $key, function () use ($order, $actor, $itemIds, $reason, $restore, $key): Annulation {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $locked   = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $existing = Annulation::query()->where('cle_idempotence', $key)->first();
            if ($existing instanceof Annulation) {
                $ids = array_column($existing->details, 'order_item_id');
                sort($ids);
                if ((int) $existing->user_id !== (int) $actor->id || (int) $existing->order_id !== (int) $locked->id || $ids !== $itemIds || $existing->motif !== $reason || $existing->restituer_stock !== $restore) {
                    $this->conflict();
                }

                return $existing;
            }
            if (! in_array($locked->status, ['pending', 'paid'], true) || trim($reason) === '') {
                throw ValidationException::withMessages(['order_item_ids' => 'Cette commande est déjà annulée ou le motif est manquant.']);
            }
            $lines    = $locked->orderItems()->whereNotIn('status', ['cancelled', 'canceled'])->orderBy('id')->lockForUpdate()->get();
            $selected = $lines->whereIn('id', $itemIds);
            if ($selected->count() !== count($itemIds) || $selected->isEmpty()) {
                throw ValidationException::withMessages(['order_item_ids' => 'Une ligne est absente, déjà annulée ou appartient à une autre commande. Actualisez la commande.']);
            }
            $gross             = $lines->sum(fn ($line): int => (int) $line->price * (int) $line->quantity * 100);
            $cancelledDiscount = (int) $locked->annulations()->sum(DB::raw('ROUND(remise * 100)'));
            $discount          = min($gross, max(0, Montant::centimes((string) ($locked->remise ?? '0')) - $cancelledDiscount));
            $remainingDiscount = $discount;
            $discounts         = [];
            foreach ($lines as $index => $line) {
                $lineGross            = (int) $line->price * (int) $line->quantity * 100;
                $part                 = $index === $lines->count() - 1 ? $remainingDiscount : ($gross > 0 ? BigInteger::of($discount)->multipliedBy($lineGross)->quotient($gross)->toInt() : 0);
                $discounts[$line->id] = $part;
                $remainingDiscount -= $part;
            }
            $articles      = Article::query()->whereIn('id', $selected->pluck('article_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $sales         = MouvementStock::query()->whereIn('order_item_id', $itemIds)->where('nature', 'vente')->select('order_item_id')->selectRaw('SUM(quantite) as quantity')->groupBy('order_item_id')->pluck('quantity', 'order_item_id');
            $details       = [];
            $totalGross    = 0;
            $totalDiscount = 0;
            foreach ($selected as $line) {
                $lineGross = (int) $line->price * (int) $line->quantity * 100;
                $part      = $discounts[$line->id];
                $restored  = $restore ? min((int) $line->quantity, (int) ($sales[$line->id] ?? 0)) : 0;
                $details[] = ['order_item_id' => (int) $line->id, 'order_item_uuid' => $line->uuid, 'article_id' => (int) $line->article_id, 'quantity' => (int) $line->quantity, 'brut' => Montant::decimal($lineGross), 'remise' => Montant::decimal($part), 'montant' => Montant::decimal($lineGross - $part), 'stock_restitue' => $restored];
                $totalGross += $lineGross;
                $totalDiscount += $part;
            }
            $event = Annulation::query()->create([
                'cle_idempotence' => $key, 'order_id' => $locked->id, 'user_id' => $actor->id, 'motif' => $reason,
                'restituer_stock' => $restore, 'brut' => Montant::decimal($totalGross), 'remise' => Montant::decimal($totalDiscount), 'montant' => Montant::decimal($totalGross - $totalDiscount), 'details' => $details, 'annule_le' => now(),
            ]);
            foreach ($details as $detail) {
                $line = $selected->firstWhere('id', $detail['order_item_id']);
                $line->forceFill(['status' => 'cancelled', 'annulation_id' => $event->id, 'annule_le' => now()])->save();
                if ($detail['stock_restitue'] > 0) {
                    $article = $articles->get($detail['article_id']);
                    if (! $article instanceof Article || $article->stock === null || $article->stock + $detail['stock_restitue'] > 1000000000) {
                        throw ValidationException::withMessages(['restituer_stock' => 'Le stock de cet article ne permet pas cette reprise. Vérifiez l’inventaire.']);
                    }
                    $before = $article->stock;
                    $article->update(['stock' => $before + $detail['stock_restitue']]);
                    $movement = MouvementStock::query()->create(['article_id' => $article->id, 'user_id' => $actor->id, 'order_item_id' => $line->id, 'nature' => 'annulation', 'quantite' => $detail['stock_restitue'], 'stock_avant' => $before, 'stock_apres' => $article->stock, 'motif' => $reason, 'survenu_le' => now()]);
                    SyncOutbox::record('stock.restitue', $movement, ['annulation_uuid' => $event->uuid], (int) $actor->id);
                }
            }
            $beforeStatus = $locked->status;
            if ($selected->count() === $lines->count()) {
                $locked->update(['status' => 'cancelled']);
            }
            if ($locked->status === 'pending' && OrderBalance::summary($locked)['due'] === 0) {
                $this->settlement->settleAfterCancellation($locked, (int) $actor->id);
            }
            $this->audit('commande.annulee', $event, $actor, $reason, ['status' => $beforeStatus]);
            SyncOutbox::record('order.cancelled', $locked, ['annulation_uuid' => $event->uuid, 'montant' => $event->montant, 'motif' => $reason], (int) $actor->id);

            return $event;
        });
    }

    public function refund(Paiement $source, User $actor, int $sessionId, string $amount, string $reason, string $key): Remboursement
    {
        throw_unless($actor->canOperateCash(), \Illuminate\Auth\Access\AuthorizationException::class);
        Gate::forUser($actor)->authorize('corrections.manage');

        return $this->execute(Remboursement::class, $key, function () use ($source, $actor, $sessionId, $amount, $reason, $key): Remboursement {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $existing = Remboursement::query()->where('cle_idempotence', $key)->first();
            if ($existing instanceof Remboursement) {
                if ((int) $existing->user_id !== (int) $actor->id || (int) $existing->paiement_id !== (int) $source->id || (int) $existing->session_caisse_id !== $sessionId || $existing->montant !== $amount || $existing->motif !== $reason) {
                    $this->conflict();
                }

                return $existing;
            }
            $session   = $this->cash->verrouiller($sessionId, (int) $actor->id);
            $order     = Order::query()->whereKey($source->order_id)->lockForUpdate()->firstOrFail();
            $payment   = Paiement::query()->whereKey($source->id)->lockForUpdate()->firstOrFail();
            $value     = Montant::centimes($amount);
            $remaining = Montant::centimes((string) $payment->montant) - (int) $payment->remboursements()->sum(DB::raw('ROUND(montant * 100)'));
            $balance   = OrderBalance::summary($order, true);
            if ($payment->nature !== 'encaissement' || $value <= 0 || $value > min($remaining, $balance['refundable']) || trim($reason) === '') {
                throw ValidationException::withMessages(['montant' => 'Le remboursement doit correspondre à un trop-perçu après annulation et rester dans le montant disponible sur ce paiement.']);
            }
            if ($payment->mode === 'especes' && $value > $this->cash->attendu($session)) {
                throw ValidationException::withMessages(['montant' => 'Les espèces disponibles dans votre caisse sont insuffisantes.']);
            }
            $event = Remboursement::query()->create([
                'cle_idempotence' => $key, 'paiement_id' => $payment->id, 'order_id' => $order->id, 'user_id' => $actor->id, 'session_caisse_id' => $session->id,
                'montant'         => $amount, 'mode' => $payment->mode, 'motif' => $reason, 'encaisse_le' => now(),
            ]);
            Paiement::query()->create([
                'paiement_origine_id' => $payment->id, 'remboursement_id' => $event->id, 'order_id' => $order->id, 'session_caisse_id' => $session->id, 'encaissement_id' => $payment->encaissement_id,
                'user_id'             => $actor->id, 'nature' => 'remboursement', 'mode' => $payment->mode, 'montant' => $amount, 'encaisse_le' => now(),
            ]);
            $this->audit('paiement.rembourse', $event, $actor, $reason);

            return $event;
        });
    }

    public function outflow(User $actor, int $sessionId, string $amount, string $category, string $reason, ?string $reference, string $key): Decaissement
    {
        throw_unless($actor->canOperateCash(), \Illuminate\Auth\Access\AuthorizationException::class);
        Gate::forUser($actor)->authorize('cash.manage');

        return $this->execute(Decaissement::class, $key, function () use ($actor, $sessionId, $amount, $category, $reason, $reference, $key): Decaissement {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $existing = Decaissement::query()->where('cle_idempotence', $key)->first();
            if ($existing instanceof Decaissement) {
                if ((int) $existing->user_id !== (int) $actor->id || (int) $existing->session_caisse_id !== $sessionId || $existing->montant !== $amount || $existing->categorie !== $category || $existing->motif !== $reason || $existing->reference !== $reference) {
                    $this->conflict();
                }

                return $existing;
            }
            $session = $this->cash->verrouiller($sessionId, (int) $actor->id);
            $value   = Montant::centimes($amount);
            if ($value <= 0 || $value > $this->cash->attendu($session) || trim($reason) === '') {
                throw ValidationException::withMessages(['montant' => 'Le montant doit être positif et ne pas dépasser les espèces disponibles.']);
            }
            $event = Decaissement::query()->create(['cle_idempotence' => $key, 'user_id' => $actor->id, 'session_caisse_id' => $session->id, 'montant' => $amount, 'categorie' => $category, 'motif' => $reason, 'reference' => $reference, 'survenu_le' => now()]);
            $this->audit('caisse.decaissee', $event, $actor, $reason);

            return $event;
        });
    }

    private function audit(string $action, DurableRecord $subject, User $actor, string $reason, ?array $before = null): void
    {
        EvenementAudit::query()->create(['user_id' => $actor->id, 'action' => $action, 'objet_type' => $subject->getTable(), 'objet_uuid' => $subject->uuid, 'avant' => $before, 'apres' => SyncSnapshot::capture($subject), 'motif' => $reason, 'survenu_le' => now()]);
        SyncOutbox::record($action, $subject, [], (int) $actor->id);
    }

    private function conflict(): never
    {
        throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé a déjà été utilisée pour une autre opération.']);
    }

    /** @template T of DurableRecord
     * @param class-string<T> $model
     * @param Closure(): T $operation
     *
     * @return T
     */
    private function execute(string $model, string $key, Closure $operation): DurableRecord
    {
        try {
            return DB::transaction($operation, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($model::query()->where('cle_idempotence', $key)->exists()) {
                $this->conflict();
            }
            throw $exception;
        }
    }
}
