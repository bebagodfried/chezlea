<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Familly;
use App\Models\Order;
use App\Models\Paiement;
use App\Models\SessionCaisse;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-05 12:00:00', 'UTC'));
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->server  = User::factory()->create(['username' => 'serveur-test']);
    $this->family  = Familly::query()->create(['name' => 'pizza']);
    $this->article = Article::query()->create(['name' => 'PIZZA', 'price' => 9999, 'familly_id' => $this->family->id, 'stock' => 0]);
    Sanctum::actingAs($this->admin, ['api:access']);
});

function reportOrder(User $server, Article $article, string $status = 'paid', int $quantity = 2, int $price = 1000, string $date = '2026-12-02 12:00:00', string $discount = '0.00'): Order
{
    $order = new Order;
    $order->forceFill(['server_id' => $server->id, 'type' => 'a_emporter', 'status' => $status, 'total' => $quantity * $price, 'remise' => $discount, 'created_at' => $date, 'updated_at' => $date])->save();
    $order->orderItems()->create(['article_id' => $article->id, 'quantity' => $quantity, 'price' => $price, 'status' => 'pending', 'created_at' => $date, 'updated_at' => $date]);

    return $order;
}

it('aggregates historical prices and discounts once per paid order and excludes cancelled lines', function (): void {
    $order = reportOrder($this->server, $this->article, quantity: 3, discount: '300.00');
    $order->orderItems()->create(['article_id' => $this->article->id, 'quantity' => 1, 'price' => 500, 'status' => 'cancelled', 'updated_at' => '2026-12-03 12:00:00']);
    reportOrder($this->admin, $this->article, quantity: 2, price: 2000);
    reportOrder($this->server, $this->article, status: 'pending', quantity: 100);
    $cancelled = reportOrder($this->server, $this->article, status: 'cancelled', price: 700);
    $cancelled->orderItems()->first()->update(['status' => 'cancelled', 'updated_at' => '2026-12-02 12:00:00']);
    reportOrder($this->server, $this->article, date: '2026-11-30 23:59:59');
    $response = $this->getJson('/api/v1/reports/sales?period=custom&start_date=2026-12-01&end_date=2026-12-05');
    $response->assertOk()->assertJsonPath('summary.orders_count', 2)->assertJsonPath('summary.quantity', 5)
        ->assertJsonPath('summary.gross_revenue', '7000.00')->assertJsonPath('summary.discounts', '300.00')->assertJsonPath('summary.net_revenue', '6700.00')
        ->assertJsonPath('articles.0.gross_revenue', '7000.00')->assertJsonPath('articles.0.stock', 0)
        ->assertJsonPath('families.0.orders_count', 2)->assertJsonPath('summary.cancelled_orders', 2)->assertJsonPath('summary.cancelled_quantity', 3)->assertJsonPath('summary.cancelled_amount', '1900.00');
    $this->getJson('/api/v1/reports/sales?start_date=2026-12-01&end_date=2026-12-05&server_id=' . $this->server->id)
        ->assertOk()->assertJsonCount(1, 'servers')->assertJsonPath('summary.gross_revenue', '3000.00')->assertJsonPath('summary.net_revenue', '2700.00');
});

it('reports payments and refunds by payment date without duplicating order totals', function (): void {
    $order   = reportOrder($this->server, $this->article);
    $session = SessionCaisse::query()->create(['user_id' => $this->admin->id, 'date_operationnelle' => '2026-12-02', 'ouverte_le' => '2026-12-02 08:00:00', 'fond_initial' => '0.00']);
    foreach ([['1000.10', 'encaissement', '2026-12-02'], ['999.90', 'encaissement', '2026-12-03'], ['25.25', 'remboursement', '2026-12-04'], ['999.00', 'encaissement', '2026-11-30']] as [$amount, $nature, $date]) {
        Paiement::query()->create(['order_id' => $order->id, 'session_caisse_id' => $session->id, 'user_id' => $this->admin->id, 'montant' => $amount, 'mode' => 'especes', 'nature' => $nature, 'encaisse_le' => $date . ' 12:00:00']);
    }
    $this->getJson('/api/v1/reports/sales?start_date=2026-12-01&end_date=2026-12-05')->assertOk()
        ->assertJsonPath('summary.gross_revenue', '2000.00')->assertJsonPath('summary.orders_count', 1)
        ->assertJsonPath('summary.collected', '2000.00')->assertJsonPath('summary.refunded', '25.25')->assertJsonPath('summary.net_collected', '1974.75')
        ->assertJsonPath('payments.0.count', 3)->assertJsonPath('payments.0.net_collected', '1974.75');
});

it('filters cancellations by their last update and paginates without truncating totals', function (): void {
    $order = reportOrder($this->server, $this->article, status: 'canceled', date: '2026-10-01 12:00:00');
    $order->forceFill(['updated_at' => '2026-12-02 12:00:00'])->save();
    $order->orderItems()->create(['article_id' => $this->article->id, 'quantity' => 3, 'price' => 1000, 'status' => 'cancelled']);
    $this->getJson('/api/v1/reports/sales?start_date=2026-12-01&end_date=2026-12-05&per_page=1&cancellation_page=2')->assertOk()
        ->assertJsonPath('cancellations.total', 2)->assertJsonPath('cancellations.last_page', 2)->assertJsonCount(1, 'cancellations.data')
        ->assertJsonPath('cancellations.current_page', 2)->assertJsonPath('summary.cancelled_quantity', 5)->assertJsonPath('summary.cancelled_amount', '5000.00');
});

it('uses an inclusive end date and caps discounts at the retained line total', function (): void {
    reportOrder($this->server, $this->article, date: '2026-12-05 23:59:59', discount: '3000.00');
    reportOrder($this->server, $this->article, date: '2026-12-06 00:00:00');
    $this->getJson('/api/v1/reports/sales?start_date=2026-12-05&end_date=2026-12-05')->assertOk()->assertJsonPath('summary.orders_count', 1)->assertJsonPath('summary.discounts', '2000.00')->assertJsonPath('summary.net_revenue', '0.00');
});

it('validates report filters', function (string $query): void {
    $this->getJson('/api/v1/reports/sales?' . $query)->assertUnprocessable();
})->with(['period=custom', 'start_date=not-a-date&end_date=2026-12-05', 'start_date=2026-12-06&end_date=2026-12-05', 'start_date=2024-01-01&end_date=2026-12-05', 'per_page=1000', 'server_id=999999', 'cancellation_page=0']);

it('returns zero totals for an empty range', function (): void {
    $this->getJson('/api/v1/reports/sales?period=today')->assertOk()->assertJsonPath('summary.net_revenue', '0.00')->assertJsonPath('summary.orders_count', 0)->assertJsonCount(0, 'articles')->assertJsonPath('cancellations.total', 0);
});

it('denies ordinary users and allows cashiers', function (): void {
    $this->server->assignRole('user');
    Sanctum::actingAs($this->server, ['api:access']);
    $this->getJson('/api/v1/reports/sales')->assertForbidden();
    Role::findOrCreate('caissier', 'web');
    $this->server->assignRole('caissier');
    app(App\Services\CaisseService::class)->ouvrir($this->server->id, '0.00', now()->toDateString());
    $this->getJson('/api/v1/reports/sales')->assertOk();
});

it('scopes cashiers to their own operations and lets admins view each cashier', function (): void {
    Role::findOrCreate('caissier', 'web');
    $cashier = User::factory()->create(['username' => 'cashier-a']);
    $cashier->assignRole('caissier');
    $otherCashier = User::factory()->create(['username' => 'cashier-b']);
    $otherCashier->assignRole('caissier');
    app(App\Services\CaisseService::class)->ouvrir($cashier->id, '0.00', now()->toDateString());
    app(App\Services\CaisseService::class)->ouvrir($otherCashier->id, '0.00', now()->toDateString());

    $orderByCashier = reportOrder($this->server, $this->article, quantity: 1, price: 1000, date: '2026-12-02 12:00:00');
    $orderByOther   = reportOrder($this->server, $this->article, quantity: 1, price: 2000, date: '2026-12-02 12:00:00');
    $sessionA = SessionCaisse::query()->where('user_id', $cashier->id)->whereNull('cloturee_le')->latest('id')->firstOrFail();
    $sessionB = SessionCaisse::query()->where('user_id', $otherCashier->id)->whereNull('cloturee_le')->latest('id')->firstOrFail();
    Paiement::query()->create(['order_id' => $orderByCashier->id, 'session_caisse_id' => $sessionA->id, 'user_id' => $cashier->id, 'montant' => '1000.00', 'mode' => 'especes', 'nature' => 'encaissement', 'encaisse_le' => '2026-12-02 12:00:00']);
    Paiement::query()->create(['order_id' => $orderByOther->id, 'session_caisse_id' => $sessionB->id, 'user_id' => $otherCashier->id, 'montant' => '2000.00', 'mode' => 'especes', 'nature' => 'encaissement', 'encaisse_le' => '2026-12-02 12:00:00']);

    Sanctum::actingAs($cashier, ['api:access']);
    $this->getJson('/api/v1/reports/sales?start_date=2026-12-01&end_date=2026-12-05')
        ->assertOk()
        ->assertJsonPath('filters.cashier_id', $cashier->id)
        ->assertJsonPath('filters.server_id', null)
        ->assertJsonPath('summary.collected', '1000.00')
        ->assertJsonPath('summary.net_collected', '1000.00');

    $this->getJson('/api/v1/reports/sales?start_date=2026-12-01&end_date=2026-12-05&cashier_id=' . $otherCashier->id)
        ->assertOk()
        ->assertJsonPath('filters.cashier_id', $cashier->id)
        ->assertJsonPath('summary.collected', '1000.00');

    Sanctum::actingAs($this->admin, ['api:access']);
    $this->getJson('/api/v1/reports/sales?start_date=2026-12-01&end_date=2026-12-05&cashier_id=' . $cashier->id)
        ->assertOk()
        ->assertJsonPath('filters.cashier_id', $cashier->id)
        ->assertJsonPath('summary.collected', '1000.00');
    $this->getJson('/api/v1/reports/sales?start_date=2026-12-01&end_date=2026-12-05&cashier_id=' . $otherCashier->id)
        ->assertOk()
        ->assertJsonPath('filters.cashier_id', $otherCashier->id)
        ->assertJsonPath('summary.collected', '2000.00');
});

it('requires an authenticated access token', function (): void {
    Sanctum::actingAs($this->admin, ['api:refresh']);
    $this->getJson('/api/v1/reports/sales')->assertForbidden();
});

it('applies today, rolling week and current month presets', function (): void {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-05 12:00:00'));
    foreach (['2026-11-30 12:00:00', '2026-12-01 12:00:00', '2026-12-05 12:00:00', '2026-12-06 12:00:00'] as $date) {
        reportOrder($this->server, $this->article, date: $date);
    }
    $this->getJson('/api/v1/reports/sales?period=today')->assertOk()->assertJsonPath('summary.orders_count', 1)->assertJsonPath('filters.start_date', '2026-12-05');
    $this->getJson('/api/v1/reports/sales?period=week')->assertOk()->assertJsonPath('summary.orders_count', 3)->assertJsonPath('filters.start_date', '2026-11-29');
    $this->getJson('/api/v1/reports/sales')->assertOk()->assertJsonPath('summary.orders_count', 2)->assertJsonPath('filters.start_date', '2026-12-01');
});

it('rejects unauthenticated report requests', function (): void {
    Illuminate\Support\Facades\Auth::forgetGuards();
    $this->getJson('/api/v1/reports/sales')->assertUnauthorized();
});

it('allows supervisors to read reports without granting cash or catalog management', function (): void {
    $user = User::factory()->create();
    $user->assignRole('superviseur');
    Sanctum::actingAs($user, ['api:access']);
    $this->getJson('/api/v1/reports/sales?period=month')->assertOk()->assertJsonStructure(['summary', 'articles', 'payments']);
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('can_manage', false);
    $this->getJson('/api/v1/inventory')->assertOk()->assertJsonPath('can_manage', false);
    $this->postJson('/api/v1/articles', [])->assertForbidden();
    $this->postJson('/api/v1/tables', [])->assertForbidden();
});

it('groups paid sales by order type and calculates weighted net ticket averages', function (): void {
    reportOrder($this->server, $this->article, quantity: 1, price: 1000, discount: '100.01');
    reportOrder($this->server, $this->article, quantity: 1, price: 500);
    $table  = App\Models\Table::query()->create(['label' => 'Salle']);
    $onSite = Order::query()->create(['server_id' => $this->server->id, 'table_id' => $table->id, 'type' => 'sur_place', 'status' => 'paid', 'total' => 3000, 'created_at' => '2026-12-02 12:00:00']);
    $onSite->orderItems()->create(['article_id' => $this->article->id, 'quantity' => 1, 'price' => 3000, 'status' => 'pending']);
    $response = $this->getJson('/api/v1/reports/sales?start_date=2026-12-01&end_date=2026-12-05')->assertOk()->assertJsonPath('summary.orders_count', 3)->assertJsonPath('summary.net_revenue', '4399.99')->assertJsonPath('summary.average_ticket', '1466.66');
    $types    = collect($response->json('types'))->keyBy('type');
    expect($types['a_emporter']['orders_count'])->toBe(2)->and($types['a_emporter']['average_ticket'])->toBe('700.00')->and($types['sur_place']['average_ticket'])->toBe('3000.00');
    $this->getJson('/api/v1/reports/sales?order_type=sur_place&start_date=2026-12-01&end_date=2026-12-05')->assertOk()->assertJsonPath('summary.orders_count', 1)->assertJsonPath('summary.average_ticket', '3000.00')->assertJsonCount(1, 'types')->assertJsonPath('filters.order_type', 'sur_place');
    $this->getJson('/api/v1/reports/sales?order_type=invalid')->assertUnprocessable();
});

it('reports current outstanding balances across all dates with partial payments and cancellation credits', function (): void {
    $pending = reportOrder($this->server, $this->article, status: 'pending', quantity: 1, price: 1000, date: '2026-10-01 12:00:00', discount: '100.00');
    $session = SessionCaisse::query()->create(['user_id' => $this->admin->id, 'date_operationnelle' => '2026-12-05', 'fond_initial' => '0', 'status' => 'ouverte', 'ouverte_le' => now()]);
    Paiement::query()->create(['order_id' => $pending->id, 'session_caisse_id' => $session->id, 'user_id' => $this->admin->id, 'montant' => '200.10', 'mode' => 'especes', 'nature' => 'encaissement', 'encaisse_le' => now()]);
    App\Models\Annulation::query()->create(['order_id' => $pending->id, 'user_id' => $this->admin->id, 'cle_idempotence' => (string) Illuminate\Support\Str::uuid(), 'motif' => 'Annulation partielle', 'restituer_stock' => false, 'brut' => '100', 'remise' => '10', 'montant' => '90', 'details' => [], 'annule_le' => now()]);
    reportOrder($this->admin, $this->article, status: 'pending', quantity: 1, price: 300);
    reportOrder($this->server, $this->article, status: 'cancelled', quantity: 1, price: 5000);
    reportOrder($this->server, $this->article, quantity: 1, price: 7000);
    $this->getJson('/api/v1/reports/sales?start_date=2026-12-04&end_date=2026-12-05')->assertOk()->assertJsonPath('summary.orders_count', 0)->assertJsonPath('summary.average_ticket', '0.00')->assertJsonPath('outstanding.orders_count', 2)->assertJsonPath('outstanding.amount', '909.90');
    $this->getJson('/api/v1/reports/sales?server_id=' . $this->server->id)->assertOk()->assertJsonPath('outstanding.orders_count', 1)->assertJsonPath('outstanding.amount', '609.90');
    $this->getJson('/api/v1/reports/sales?order_type=sur_place')->assertOk()->assertJsonPath('outstanding.orders_count', 0)->assertJsonPath('outstanding.amount', '0.00');
});

it('keeps order type filters consistent across payments cancellations and exact outstanding cents', function (): void {
    $pending = reportOrder($this->server, $this->article, status: 'pending', quantity: 1, price: 1);
    $session = SessionCaisse::query()->create(['user_id' => $this->admin->id, 'date_operationnelle' => '2026-12-05', 'fond_initial' => '0', 'status' => 'ouverte', 'ouverte_le' => now()]);
    foreach (['0.10', '0.10', '0.10'] as $amount) {
        Paiement::query()->create(['order_id' => $pending->id, 'session_caisse_id' => $session->id, 'user_id' => $this->admin->id, 'montant' => $amount, 'mode' => 'carte', 'nature' => 'encaissement', 'encaisse_le' => '2026-12-05 12:00:00']);
    }
    Paiement::query()->create(['order_id' => $pending->id, 'session_caisse_id' => $session->id, 'user_id' => $this->admin->id, 'montant' => '0.10', 'mode' => 'carte', 'nature' => 'remboursement', 'encaisse_le' => '2026-12-05 12:00:00']);
    reportOrder($this->server, $this->article, status: 'cancelled', quantity: 1, price: 400, date: '2026-12-05 12:00:00');
    $this->getJson('/api/v1/reports/sales?order_type=a_emporter&start_date=2026-12-01&end_date=2026-12-05')->assertOk()->assertJsonPath('summary.collected', '0.30')->assertJsonPath('summary.refunded', '0.10')->assertJsonPath('summary.cancelled_amount', '400.00')->assertJsonPath('outstanding.amount', '0.80');
    $this->getJson('/api/v1/reports/sales?order_type=sur_place&start_date=2026-12-01&end_date=2026-12-05')->assertOk()->assertJsonPath('summary.collected', '0.00')->assertJsonPath('summary.refunded', '0.00')->assertJsonPath('summary.cancelled_amount', '0.00')->assertJsonPath('outstanding.amount', '0.00')->assertJsonPath('cancellations.total', 0);
});
