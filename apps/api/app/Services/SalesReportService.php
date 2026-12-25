<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SalesReportService
{
    private const CANCELLED = ['cancelled', 'canceled'];

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function report(array $filters): array
    {
        $today = CarbonImmutable::today();
        $start = isset($filters['start_date']) ? CarbonImmutable::parse($filters['start_date'])->startOfDay() : match ($filters['period'] ?? 'month') {
            'today' => $today,
            'week'  => $today->subDays(6),
            default => $today->startOfMonth(),
        };
        $end       = isset($filters['end_date']) ? CarbonImmutable::parse($filters['end_date'])->startOfDay() : $today;
        $serverId  = isset($filters['server_id']) ? (int) $filters['server_id'] : null;
        $cashierId = isset($filters['cashier_id']) ? (int) $filters['cashier_id'] : null;
        $orderType = $filters['order_type'] ?? null;
        $sales     = $this->range(DB::table('orders')->where('orders.status', 'paid'), 'orders.created_at', $start, $end);
        if ($serverId !== null) {
            $sales->where('orders.server_id', $serverId);
        }
        if ($cashierId !== null) {
            $sales->where(function (Builder $query) use ($cashierId): void {
                $query->where('orders.server_id', $cashierId)
                    ->orWhereExists(function (Builder $payments) use ($cashierId): void {
                        $payments->selectRaw('1')->from('paiements')
                            ->whereColumn('paiements.order_id', 'orders.id')
                            ->where('paiements.user_id', $cashierId);
                    });
            });
        }

        if ($orderType !== null) {
            $sales->where('orders.type', $orderType);
        }

        $items = DB::table('order_items')->joinSub((clone $sales)->select('orders.id'), 'sales', 'sales.id', '=', 'order_items.order_id')
            ->join('articles', 'articles.id', '=', 'order_items.article_id')
            ->leftJoin('famillies', 'famillies.id', '=', 'articles.familly_id')
            ->whereNotIn('order_items.status', self::CANCELLED);
        $articles = (clone $items)->select('articles.id', 'articles.name', 'articles.stock', 'famillies.name as family_name')
            ->selectRaw('SUM(order_items.quantity) as quantity, COUNT(DISTINCT order_items.order_id) as orders_count, SUM(order_items.quantity * order_items.price * 100) as gross')
            ->groupBy('articles.id', 'articles.name', 'articles.stock', 'famillies.name')->orderBy('articles.name')->get()
            ->map(fn (object $row): array => ['article_id' => (int) $row->id, 'article_name' => $row->name, 'family_name' => $row->family_name ?? 'Sans famille', 'stock' => $row->stock === null ? null : (int) $row->stock, 'quantity' => (int) $row->quantity, 'orders_count' => (int) $row->orders_count, 'gross_revenue' => Montant::decimal((int) $row->gross)])->all();
        $families = (clone $items)->select('famillies.id', 'famillies.name')->selectRaw('SUM(order_items.quantity) as quantity, COUNT(DISTINCT order_items.order_id) as orders_count, SUM(order_items.quantity * order_items.price * 100) as gross')
            ->groupBy('famillies.id', 'famillies.name')->orderBy('famillies.name')->get()
            ->map(fn (object $row): array => ['family_id' => $row->id === null ? null : (int) $row->id, 'family_name' => $row->name ?? 'Sans famille', 'quantity' => (int) $row->quantity, 'orders_count' => (int) $row->orders_count, 'gross_revenue' => Montant::decimal((int) $row->gross)])->all();

        $lineTotals        = DB::table('order_items')->whereNotIn('status', self::CANCELLED)->select('order_id')->selectRaw('SUM(quantity) as quantity, SUM(quantity * price * 100) as gross')->groupBy('order_id');
        $cancelDiscounts   = DB::table('annulations')->select('order_id')->selectRaw('SUM(ROUND(remise * 100)) as amount')->groupBy('order_id');
        $remainingDiscount = 'ROUND(orders.remise * 100) - COALESCE(cancel_discounts.amount, 0)';
        $discount          = 'CASE WHEN (' . $remainingDiscount . ') < 0 THEN 0 WHEN (' . $remainingDiscount . ') > COALESCE(line_totals.gross, 0) THEN COALESCE(line_totals.gross, 0) ELSE (' . $remainingDiscount . ') END';
        $servers           = (clone $sales)->leftJoinSub($lineTotals, 'line_totals', 'line_totals.order_id', '=', 'orders.id')->leftJoinSub($cancelDiscounts, 'cancel_discounts', 'cancel_discounts.order_id', '=', 'orders.id')->join('users', 'users.id', '=', 'orders.server_id')
            ->select('users.id', 'users.username')->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(line_totals.quantity), 0) as quantity, COALESCE(SUM(line_totals.gross), 0) as gross')
            ->selectRaw('SUM(' . $discount . ') as discounts')->groupBy('users.id', 'users.username')->orderBy('users.username')->get()
            ->map(fn (object $row): array => ['server_id' => (int) $row->id, 'server_name' => $row->username, 'orders_count' => (int) $row->orders_count, 'quantity' => (int) $row->quantity, 'gross_revenue' => Montant::decimal((int) $row->gross), 'discounts' => Montant::decimal((int) $row->discounts), 'net_revenue' => Montant::decimal((int) $row->gross - (int) $row->discounts)])->all();

        $types = (clone $sales)->leftJoinSub($lineTotals, 'line_totals', 'line_totals.order_id', '=', 'orders.id')->leftJoinSub($cancelDiscounts, 'cancel_discounts', 'cancel_discounts.order_id', '=', 'orders.id')
            ->select('orders.type')->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(line_totals.quantity), 0) as quantity, COALESCE(SUM(line_totals.gross), 0) as gross')
            ->selectRaw('SUM(' . $discount . ') as discounts')->groupBy('orders.type')->orderBy('orders.type')->get()
            ->map(fn (object $row): array => ['type' => $row->type, 'orders_count' => (int) $row->orders_count, 'quantity' => (int) $row->quantity, 'gross_revenue' => Montant::decimal((int) $row->gross), 'discounts' => Montant::decimal((int) $row->discounts), 'net_revenue' => Montant::decimal((int) $row->gross - (int) $row->discounts), 'average_ticket' => $this->average((int) $row->gross - (int) $row->discounts, (int) $row->orders_count)])->all();

        $paymentsQuery = $this->range(DB::table('paiements')->join('orders', 'orders.id', '=', 'paiements.order_id')->whereIn('paiements.nature', ['encaissement', 'remboursement']), 'paiements.encaisse_le', $start, $end);
        if ($serverId !== null) {
            $paymentsQuery->where('orders.server_id', $serverId);
        }
        if ($cashierId !== null) {
            $paymentsQuery->where('paiements.user_id', $cashierId);
        }
        if ($orderType !== null) {
            $paymentsQuery->where('orders.type', $orderType);
        }
        $payments = $paymentsQuery->select('paiements.mode')->selectRaw("COUNT(*) as count, SUM(CASE WHEN paiements.nature = 'encaissement' THEN ROUND(paiements.montant * 100) ELSE 0 END) as collected, SUM(CASE WHEN paiements.nature = 'remboursement' THEN ROUND(paiements.montant * 100) ELSE 0 END) as refunded")
            ->groupBy('paiements.mode')->orderBy('paiements.mode')->get()->map(fn (object $row): array => ['mode' => $row->mode, 'count' => (int) $row->count, 'collected' => Montant::decimal((int) $row->collected), 'refunded' => Montant::decimal((int) $row->refunded), 'net_collected' => Montant::decimal((int) $row->collected - (int) $row->refunded)])->all();

        $cancellationsQuery = $this->cancellationQuery($filters, $start, $end);
        $cancelDate         = $this->cancellationDate();
        $cancelTotals       = (clone $cancellationsQuery)->selectRaw('COUNT(*) as line_count, COUNT(DISTINCT orders.id) as orders_count, COALESCE(SUM(order_items.quantity), 0) as quantity, COALESCE(SUM(order_items.quantity * order_items.price * 100), 0) as amount')->first();
        $perPage            = (int) ($filters['per_page'] ?? 25);
        $lastPage           = max(1, (int) ceil((int) $cancelTotals->line_count / $perPage));
        $page               = min((int) ($filters['cancellation_page'] ?? 1), $lastPage);
        $cancellations      = $cancellationsQuery->select('order_items.id', 'orders.id as order_id', 'users.username as server_name', 'articles.name as article_name', 'order_items.quantity', 'order_items.price', 'orders.commentaire', 'annulations.motif as cancellation_reason')
            ->selectRaw($cancelDate . ' as updated_at')->selectRaw("CASE WHEN orders.status IN ('cancelled', 'canceled') THEN 'commande' ELSE 'article' END as scope")
            ->orderByDesc('updated_at')->orderByDesc('order_items.id')->forPage($page, $perPage)->get()->map(fn (object $row): array => ['id' => (int) $row->id, 'order_id' => (int) $row->order_id, 'server_name' => $row->server_name, 'article_name' => $row->article_name, 'quantity' => (int) $row->quantity, 'amount' => Montant::decimal((int) $row->quantity * (int) $row->price * 100), 'updated_at' => CarbonImmutable::parse($row->updated_at)->toIso8601String(), 'scope' => $row->scope, 'comment' => $row->cancellation_reason ?? $row->commentaire])->all();
        $sumMoney = static fn (array $rows, string $key): int => array_sum(array_map(static fn (array $row): int => Montant::centimes($row[$key]), $rows));

        return [
            'filters'        => ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'server_id' => $serverId, 'cashier_id' => $cashierId, 'order_type' => $orderType, 'scoped_to_user' => (bool) ($filters['scoped_to_user'] ?? false)],
            'timezone'       => config('app.timezone'),
            'summary'        => ['average_ticket' => $this->average($sumMoney($servers, 'net_revenue'), array_sum(array_column($servers, 'orders_count'))), 'orders_count' => array_sum(array_column($servers, 'orders_count')), 'quantity' => array_sum(array_column($servers, 'quantity')), 'gross_revenue' => Montant::decimal($sumMoney($servers, 'gross_revenue')), 'discounts' => Montant::decimal($sumMoney($servers, 'discounts')), 'net_revenue' => Montant::decimal($sumMoney($servers, 'net_revenue')), 'collected' => Montant::decimal($sumMoney($payments, 'collected')), 'refunded' => Montant::decimal($sumMoney($payments, 'refunded')), 'net_collected' => Montant::decimal($sumMoney($payments, 'net_collected')), 'cancelled_orders' => (int) $cancelTotals->orders_count, 'cancelled_quantity' => (int) $cancelTotals->quantity, 'cancelled_amount' => Montant::decimal((int) $cancelTotals->amount)],
            'types'          => $types,
            'outstanding'    => $this->outstanding($serverId, $orderType, $cashierId),
            'articles'       => $articles, 'families' => $families, 'servers' => $servers, 'payments' => $payments,
            'cancellations'  => ['data' => $cancellations, 'current_page' => $page, 'per_page' => $perPage, 'total' => (int) $cancelTotals->line_count, 'last_page' => $lastPage],
            'server_options' => DB::table('users')->whereIn('id', DB::table('orders')->select('server_id'))->orderBy('username')->get(['id', 'username'])->map(fn (object $row): array => ['id' => (int) $row->id, 'name' => $row->username])->all(),
            'cashier_options' => DB::table('users')->whereIn('id', DB::table('paiements')->select('user_id'))->orderBy('username')->get(['id', 'username'])->map(fn (object $row): array => ['id' => (int) $row->id, 'name' => $row->username])->all(),
        ];
    }

    private function cancellationDate(): string
    {
        return "COALESCE(order_items.annule_le, CASE WHEN orders.status IN ('cancelled', 'canceled') THEN orders.updated_at ELSE order_items.updated_at END)";
    }

    /** @param array<string, mixed> $filters */
    private function cancellationQuery(array $filters, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        $serverId           = isset($filters['server_id']) ? (int) $filters['server_id'] : null;
        $cashierId          = isset($filters['cashier_id']) ? (int) $filters['cashier_id'] : null;
        $orderType          = $filters['order_type'] ?? null;
        $cancelDate         = $this->cancellationDate();
        $cancellationsQuery = $this->range(DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->join('users', 'users.id', '=', 'orders.server_id')->join('articles', 'articles.id', '=', 'order_items.article_id')->leftJoin('annulations', 'annulations.id', '=', 'order_items.annulation_id')
            ->where(function (Builder $query): void {
                $query->whereIn('orders.status', self::CANCELLED)->orWhereIn('order_items.status', self::CANCELLED);
            }), $cancelDate, $start, $end);
        if ($serverId !== null) {
            $cancellationsQuery->where('orders.server_id', $serverId);
        }
        if ($cashierId !== null) {
            $cancellationsQuery->where(function (Builder $query) use ($cashierId): void {
                $query->where('orders.server_id', $cashierId)
                    ->orWhereExists(function (Builder $payments) use ($cashierId): void {
                        $payments->selectRaw('1')->from('paiements')
                            ->whereColumn('paiements.order_id', 'orders.id')
                            ->where('paiements.user_id', $cashierId);
                    });
            });
        }
        if ($orderType !== null) {
            $cancellationsQuery->where('orders.type', $orderType);
        }

        return $cancellationsQuery;
    }

    /** @param array<string, mixed> $filters
     * @return \Illuminate\Support\LazyCollection<int, array<string, mixed>>
     */
    public function allCancellations(array $filters): \Illuminate\Support\LazyCollection
    {
        return $this->cancellationQuery($filters, CarbonImmutable::parse($filters['start_date'])->startOfDay(), CarbonImmutable::parse($filters['end_date'])->startOfDay())
            ->select('order_items.id', 'orders.id as order_id', 'users.username as server_name', 'articles.name as article_name', 'order_items.quantity', 'order_items.price', 'orders.commentaire', 'annulations.motif as cancellation_reason')
            ->selectRaw($this->cancellationDate() . ' as updated_at')->selectRaw("CASE WHEN orders.status IN ('cancelled', 'canceled') THEN 'commande' ELSE 'article' END as scope")
            ->orderByDesc('updated_at')->orderByDesc('order_items.id')->cursor()
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'order_id' => (int) $row->order_id, 'server_name' => $row->server_name, 'article_name' => $row->article_name, 'quantity' => (int) $row->quantity, 'amount' => Montant::decimal((int) $row->quantity * (int) $row->price * 100), 'updated_at' => CarbonImmutable::parse($row->updated_at)->toIso8601String(), 'scope' => $row->scope, 'comment' => $row->cancellation_reason ?? $row->commentaire]);
    }

    private function average(int $net, int $count): string
    {
        return Montant::decimal($count > 0 ? intdiv($net + intdiv($count, 2), $count) : 0);
    }

    /** @return array{as_of: string, orders_count: int, amount: string} */
    private function outstanding(?int $serverId, ?string $orderType, ?int $cashierId = null): array
    {
        $paid = DB::table('paiements')->whereIn('nature', ['encaissement', 'remboursement'])->select('order_id')
            ->selectRaw("SUM(CASE WHEN nature = 'remboursement' THEN -ROUND(montant * 100) ELSE ROUND(montant * 100) END) as amount")->groupBy('order_id');
        $cancelled = DB::table('annulations')->select('order_id')->selectRaw('SUM(ROUND(montant * 100)) as amount')->groupBy('order_id');
        $open      = DB::table('orders')->where('orders.status', 'pending')
            ->leftJoinSub($paid, 'paid', 'paid.order_id', '=', 'orders.id')
            ->leftJoinSub($cancelled, 'cancelled', 'cancelled.order_id', '=', 'orders.id')
            ->when($serverId !== null, fn (Builder $query) => $query->where('orders.server_id', $serverId))
            ->when($cashierId !== null, fn (Builder $query) => $query->where(function (Builder $q) use ($cashierId): void {
                $q->where('orders.server_id', $cashierId)
                    ->orWhereExists(function (Builder $payments) use ($cashierId): void {
                        $payments->selectRaw('1')->from('paiements')
                            ->whereColumn('paiements.order_id', 'orders.id')
                            ->where('paiements.user_id', $cashierId);
                    });
            }))
            ->when($orderType !== null, fn (Builder $query) => $query->where('orders.type', $orderType))
            ->selectRaw('ROUND(orders.total * 100) - ROUND(COALESCE(orders.remise, 0) * 100) - COALESCE(cancelled.amount, 0) - COALESCE(paid.amount, 0) as due');
        $totals = DB::query()->fromSub($open, 'balances')->where('due', '>', 0)->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(due), 0) as amount')->first();

        return ['as_of' => CarbonImmutable::now()->toIso8601String(), 'orders_count' => (int) $totals->orders_count, 'amount' => Montant::decimal((int) $totals->amount)];
    }

    private function range(Builder $query, string $column, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $query->where(DB::raw($column), '>=', $start)->where(DB::raw($column), '<', $end->addDay());
    }
}
