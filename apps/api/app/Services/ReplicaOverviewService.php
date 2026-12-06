<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReplicaOverviewService
{
    /** @var array<string, array<string, array{sequence: int, data: array<string, mixed>}>> */
    private array $objects = [];

    private const NESTED = [
        'orders'           => ['items' => 'order_items', 'payments' => 'paiements', 'annulations' => 'annulations', 'preparations' => 'bons_preparation', 'stock_movements' => 'mouvements_stock'],
        'bons_preparation' => ['items' => 'order_items'],
        'encaissements'    => ['payments' => 'paiements'],
    ];

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function read(array $filters): array
    {
        return DB::transaction(function () use ($filters): array {
            if (DB::connection()->getDriverName() === 'pgsql' && DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }

            return $this->snapshot($filters);
        });
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function snapshot(array $filters): array
    {
        $this->objects = [];
        $sourceUuid    = config('sync.receive_source_uuid');
        $source        = is_string($sourceUuid) ? DB::table('sync_sources')->where('source_uuid', $sourceUuid)->first() : null;
        if ($source !== null) {
            foreach (DB::table('sync_objects')->where('source_uuid', $sourceUuid)->orderBy('sequence')->cursor() as $object) {
                $this->include($object->object_type, json_decode($object->data, true, flags: JSON_THROW_ON_ERROR), (int) $object->sequence);
            }
        }
        $articles  = $this->rows('articles');
        $orders    = $this->rows('orders');
        $paid      = array_filter($orders, fn (array $order): bool => ($order['status'] ?? '') === 'paid');
        $inventory = [];
        $movements = [];
        foreach ($this->rows('mouvements_stock') as $movement) {
            $key = $movement['article_uuid'] ?? '';
            if (! isset($movements[$key]) || [$movement['survenu_le'] ?? '', (int) ($movement['id'] ?? 0)] > [$movements[$key]['survenu_le'] ?? '', (int) ($movements[$key]['id'] ?? 0)]) {
                $movements[$key] = $movement;
            }
        }
        foreach ($articles as $article) {
            $stock    = $article['stock'] ?? null;
            $movement = $movements[$article['uuid']] ?? null;
            if ($stock !== null && $movement !== null && strtotime($movement['survenu_le'] ?? '') >= strtotime($article['updated_at'] ?? '')) {
                $stock = $movement['stock_apres'];
            }
            $inventory[] = [
                'uuid'   => $article['uuid'], 'name' => $article['name'] ?? 'Article', 'family' => $this->name('famillies', $article['familly_uuid'] ?? null, 'name'),
                'price'  => Montant::decimal($this->amount($article['price'] ?? 0)), 'stock' => $stock === null ? null : (float) $stock,
                'active' => (bool) ($article['active'] ?? true), 'unit' => $article['unit'] ?? 'unité',
            ];
        }
        usort($inventory, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        $query            = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $filtered         = array_values(array_filter($inventory, fn (array $row): bool => $query === '' || str_contains(mb_strtolower($row['name'] . ' ' . $row['family']), $query)));
        $lastPage         = max(1, (int) ceil(count($filtered) / 20));
        $page             = min((int) ($filters['page'] ?? 1), $lastPage);
        $sales            = 0;
        $cancelledAmounts = [];
        foreach ($this->rows('annulations') as $event) {
            $key                    = $event['order_uuid'] ?? '';
            $cancelledAmounts[$key] = ($cancelledAmounts[$key] ?? 0) + $this->amount($event['montant'] ?? 0);
        }
        foreach ($paid as $order) {
            $sales += max(0, $this->amount($order['total'] ?? 0) - $this->amount($order['remise'] ?? 0) - ($cancelledAmounts[$order['uuid']] ?? 0));
        }
        usort($orders, fn (array $a, array $b): int => [$b['created_at'] ?? '', $b['id'] ?? 0] <=> [$a['created_at'] ?? '', $a['id'] ?? 0]);
        $sessionReasons = [];
        if ($source !== null) {
            foreach (DB::table('sync_received_events')->where('source_uuid', $sourceUuid)->where('envelope->type', 'caisse.cloturee')->orderBy('sequence')->cursor() as $event) {
                $envelope                                    = json_decode($event->envelope, true, flags: JSON_THROW_ON_ERROR);
                $sessionReasons[$envelope['object']['uuid']] = $envelope['context']['motif_ecart'] ?? null;
            }
        }
        foreach ($this->rows('evenements_audit') as $audit) {
            if (($audit['action'] ?? '') === 'caisse.cloturee') {
                $sessionReasons[$audit['objet_uuid']] ??= $audit['motif'] ?? null;
            }
        }
        $sessions = $this->rows('sessions_caisse');
        usort($sessions, fn (array $a, array $b): int => [$b['ouverte_le'] ?? '', $b['id'] ?? 0] <=> [$a['ouverte_le'] ?? '', $a['id'] ?? 0]);

        $initialization = $this->initialization($sourceUuid);

        return [
            'mode'           => 'replica', 'source_uuid' => $source?->source_uuid, 'last_received_at' => $source?->last_received_at,
            'initialization' => $initialization,
            'summary'        => ['articles' => count($articles), 'tables' => count($this->rows('tables')), 'users' => count(array_filter($this->rows('users'), fn (array $user): bool => empty($user['deleted_at']))), 'orders' => count($orders), 'paid_orders' => count($paid), 'open_orders' => count(array_filter($orders, fn (array $order): bool => ($order['status'] ?? '') === 'pending')), 'paid_sales' => $initialization['complete'] ? Montant::decimal($sales) : null],
            'inventory'      => ['data' => array_slice($filtered, ($page - 1) * 20, 20), 'page' => $page, 'last_page' => $lastPage, 'total' => count($filtered)],
            'orders'         => array_map(fn (array $order): array => ['uuid' => $order['uuid'], 'number' => $order['id'] ?? null, 'server' => $this->name('users', $order['server_uuid'] ?? null, 'username'), 'table' => $this->name('tables', $order['table_uuid'] ?? null, 'label', 'À emporter'), 'status' => $order['status'] ?? 'pending', 'total' => Montant::decimal($this->amount($order['total'] ?? 0)), 'created_at' => $order['created_at'] ?? null], array_slice($orders, 0, 20)),
            'sessions'       => array_map(fn (array $session): array => ['uuid' => $session['uuid'], 'number' => $session['id'] ?? null, 'cashier' => $this->name('users', $session['user_uuid'] ?? null, 'username'), 'date' => $session['date_operationnelle'] ?? null, 'fund' => $session['fond_initial'] ?? '0.00', 'counted' => $session['montant_compte'] ?? null, 'expected' => $session['montant_attendu'] ?? null, 'variance' => $session['ecart'] ?? null, 'reason' => $sessionReasons[$session['uuid']] ?? null, 'closed_at' => $session['cloturee_le'] ?? null], array_slice($sessions, 0, 20)),
        ];
    }

    /** @param array<string, mixed> $data */
    private function include(string $type, array $data, int $sequence): void
    {
        $uuid = $data['uuid'] ?? null;
        if (! is_string($uuid) || ! Str::isUuid($uuid)) {
            return;
        }
        if ($sequence >= ($this->objects[$type][$uuid]['sequence'] ?? 0)) {
            $this->objects[$type][$uuid] = ['sequence' => $sequence, 'data' => $data];
        }
        foreach (self::NESTED[$type] ?? [] as $field => $childType) {
            foreach ($data[$field] ?? [] as $child) {
                if (is_array($child)) {
                    $this->include($childType, $child, $sequence);
                }
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $type): array
    {
        return array_values(array_map(fn (array $record): array => $record['data'], $this->objects[$type] ?? []));
    }

    private function name(string $type, ?string $uuid, string $field, string $default = '—'): string
    {
        return (string) ($this->objects[$type][$uuid]['data'][$field] ?? $default);
    }

    private function amount(string|int|float $amount): int
    {
        return Montant::centimes((string) $amount);
    }

    /** @return array{received: int, total: int|null, complete: bool} */
    private function initialization(?string $source): array
    {
        $event = DB::table('sync_received_events')->where('source_uuid', $source)->where('envelope->type', 'snapshot.initialized')->orderByDesc('sequence')->first();
        if ($event === null) {
            return ['received' => 0, 'total' => null, 'complete' => false];
        }
        $context = json_decode($event->envelope, true, flags: JSON_THROW_ON_ERROR)['context'];
        $total   = $context['initialization_total'] ?? null;
        $uuid    = $context['initialization_uuid'] ?? null;
        $count   = is_string($uuid) ? DB::table('sync_received_events')->where('source_uuid', $source)->where('envelope->context->initialization_uuid', $uuid)->where('envelope->type', 'snapshot.initialized')->count() : 0;

        return ['received' => $count, 'total' => is_int($total) ? $total : null, 'complete' => is_int($total) && $total > 0 && $total === $count];
    }
}
