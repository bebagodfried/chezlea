<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Article;
use App\Models\BonPreparation;
use App\Models\EvenementAudit;
use App\Models\Familly;
use App\Models\MouvementStock;
use App\Models\Order;
use App\Models\Table;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private PreparationPrintService $prints) {}

    /**
     * @param array<string, mixed> $data
     *
     * @return array{Order, bool}
     */
    public function create(array $data, User $server): array
    {
        throw_unless($server->canTakeOrders(), \Illuminate\Auth\Access\AuthorizationException::class);
        Gate::forUser($server)->authorize('orders.create');
        $items = $this->canonicalItems($data['items']);
        usort($items, fn (array $a, array $b): int => $a['article_id'] <=> $b['article_id']);
        $type        = $data['type'];
        $tableId     = $type === 'a_emporter' ? null : (int) $data['table_id'];
        $comment     = $data['commentaire'] ?? null;
        $key         = $data['cle_idempotence'] ?? null;
        $fingerprint = hash('sha256', json_encode([$type, $tableId, $comment, $items], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($server, $items, $type, $tableId, $comment, $key, $fingerprint): array {
                User::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
                if ($key !== null) {
                    $existing = Order::query()->where('cle_idempotence', $key)->first();
                    if ($existing instanceof Order) {
                        $matches = (int) $existing->server_id === (int) $server->id;
                        if ($existing->empreinte_requete !== null) {
                            $matches = $matches && hash_equals($existing->empreinte_requete, $fingerprint);
                        } else {
                            $oldItems = $existing->orderItems()->where(fn ($query) => $query->whereNull('bon_preparation_id')->orWhereIn('bon_preparation_id', BonPreparation::query()->select('id')->where('order_id', $existing->id)->where('numero', 1)))->orderBy('article_id')->get()->map(fn ($line): array => ['article_id' => (int) $line->article_id, 'quantity' => (int) $line->quantity, ...($line->commentaire !== null ? ['commentaire' => $line->commentaire] : [])])->all();
                            $matches  = $matches && $existing->type === $type && ($existing->table_id === null ? null : (int) $existing->table_id) === $tableId && $existing->commentaire === $comment && $oldItems === $items;
                        }
                        if (! $matches) {
                            throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé a déjà été utilisée pour une autre commande.']);
                        }

                        return [$existing, false];
                    }
                }
                if ($tableId !== null) {
                    $table = Table::query()->whereKey($tableId)->lockForUpdate()->firstOrFail();
                    if (! $table->active) {
                        throw ValidationException::withMessages(['table_id' => 'Cette table est désactivée. Sélectionnez une table active.']);
                    }
                    if ($table->openOrders()->exists()) {
                        throw ValidationException::withMessages(['table_id' => 'Cette table est déjà occupée. Sélectionnez une autre table.']);
                    }
                }
                $order = Order::query()->create([
                    'server_id'   => $server->id, 'cle_idempotence' => $key, 'empreinte_requete' => $fingerprint,
                    'table_id'    => $tableId, 'type' => $type, 'status' => OrderStatus::Pending->value,
                    'commentaire' => $comment, 'date_validation' => now(), 'total' => 0,
                ]);
                $batch = BonPreparation::query()->create(['order_id' => $order->id, 'user_id' => $server->id, 'numero' => 1, 'status' => 'pending', 'commentaire' => $comment]);
                $total = $this->appendLines($order, $batch, $items, $server);
                $order->update(['total' => $total]);
                $snapshot = SyncSnapshot::capture($order);
                EvenementAudit::query()->create([
                    'user_id'    => $server->id, 'action' => 'commande.validee', 'objet_type' => 'order',
                    'objet_uuid' => $order->uuid, 'apres' => $snapshot, 'survenu_le' => now(),
                ]);
                SyncOutbox::record('order.validated', $order, ['order_id' => $order->id, 'total' => $total], (int) $server->id);
                $this->prints->generate($batch, $server, (string) Str::uuid(), true);

                return [$order, true];
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($key !== null && Order::query()->where('cle_idempotence', $key)->exists()) {
                throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé a déjà été utilisée pour une autre commande.']);
            }
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data
     * @return array{BonPreparation, bool}
     */
    public function complement(Order $order, array $data, User $server): array
    {
        throw_unless($server->canTakeOrders(), \Illuminate\Auth\Access\AuthorizationException::class);
        Gate::forUser($server)->authorize('orders.complement', $order);
        $items       = $this->canonicalItems($data['items']);
        $comment     = $data['commentaire'] ?? null;
        $key         = $data['cle_idempotence'];
        $fingerprint = hash('sha256', json_encode([(int) $order->id, $comment, $items], JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($order, $server, $items, $comment, $key, $fingerprint): array {
                User::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($server)->authorize('orders.complement', $locked);
                $existing = BonPreparation::query()->where('cle_idempotence', $key)->first();
                if ($existing instanceof BonPreparation) {
                    if ((int) $existing->user_id !== (int) $server->id || (int) $existing->order_id !== (int) $locked->id || ! hash_equals((string) $existing->empreinte_requete, $fingerprint)) {
                        throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé a déjà été utilisée pour un autre complément.']);
                    }

                    return [$existing, false];
                }
                if ($locked->status !== OrderStatus::Pending->value) {
                    throw ValidationException::withMessages(['order' => 'Seule une commande ouverte peut recevoir un complément.']);
                }
                $batch = BonPreparation::query()->create([
                    'order_id'        => $locked->id, 'user_id' => $server->id, 'numero' => ((int) $locked->preparations()->max('numero')) + 1,
                    'cle_idempotence' => $key, 'empreinte_requete' => $fingerprint, 'status' => 'pending', 'commentaire' => $comment,
                ]);
                $before = $locked->total;
                $added  = $this->appendLines($locked, $batch, $items, $server);
                $locked->update(['total' => $before + $added]);
                EvenementAudit::query()->create([
                    'user_id' => $server->id, 'action' => 'commande.completee', 'objet_type' => 'order', 'objet_uuid' => $locked->uuid,
                    'avant'   => ['total' => $before], 'apres' => ['total' => $locked->total, 'bon_uuid' => $batch->uuid, 'numero' => $batch->numero, 'items' => SyncSnapshot::capture($batch)['items']], 'survenu_le' => now(),
                ]);
                SyncOutbox::record('order.complemented', $locked, ['bon_uuid' => $batch->uuid, 'montant_ajoute' => $added], (int) $server->id);
                $this->prints->generate($batch, $server, (string) Str::uuid(), true);

                return [$batch, true];
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (BonPreparation::query()->where('cle_idempotence', $key)->exists()) {
                throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé a déjà été utilisée pour un autre complément.']);
            }
            throw $exception;
        }
    }

    /** @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    private function canonicalItems(array $items): array
    {
        $items = array_map(fn (array $line): array => ['article_id' => (int) $line['article_id'], 'quantity' => (int) $line['quantity'], ...(($line['commentaire'] ?? '') !== '' && $line['commentaire'] !== null ? ['commentaire' => $line['commentaire']] : [])], $items);
        usort($items, fn (array $a, array $b): int => $a['article_id'] <=> $b['article_id']);

        return $items;
    }

    /** @param list<array<string, mixed>> $items */
    private function appendLines(Order $order, BonPreparation $batch, array $items, User $server): int
    {
        $total = 0;
        foreach ($items as $item) {
            $article = Article::query()->whereKey($item['article_id'])->lockForUpdate()->first();
            if (! $article instanceof Article) {
                throw ValidationException::withMessages(['items' => 'Un article du panier n’existe plus.']);
            }
            if (! $article->active) {
                throw ValidationException::withMessages(['items' => "L’article {$article->name} est désactivé. Retirez-le du panier."]);
            }
            $family = Familly::query()->whereKey($article->familly_id)->lockForUpdate()->firstOrFail();
            if (! $family->active) {
                throw ValidationException::withMessages(['items' => "La famille de {$article->name} est désactivée. Retirez-le du panier."]);
            }
            $quantity = $item['quantity'];
            $stock    = $article->stock;
            if ($article->hasStock()) {
                if ($stock < $quantity) {
                    throw ValidationException::withMessages(['items' => "Stock insuffisant pour {$article->name}."]);
                }
                $article->update(['stock' => $stock - $quantity]);
            }
            $line = $order->orderItems()->create(['article_id' => $article->id, 'quantity' => $quantity, 'price' => $article->price, 'status' => OrderStatus::Pending->value, 'bon_preparation_id' => $batch->id, 'designation' => $article->name, 'commentaire' => $item['commentaire'] ?? null]);
            if ($article->hasStock()) {
                MouvementStock::query()->create([
                    'article_id' => $article->id, 'user_id' => $server->id, 'order_item_id' => $line->id,
                    'nature'     => 'vente', 'quantite' => $quantity, 'stock_avant' => $stock, 'stock_apres' => $stock - $quantity,
                    'motif'      => 'Validation commande ' . $order->uuid, 'survenu_le' => now(),
                ]);
            }
            $total += $line->price * $quantity;
        }

        return $total;
    }
}
