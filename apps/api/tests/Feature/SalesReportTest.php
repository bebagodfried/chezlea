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
    $order = Order::query()->create(['server_id' => $server->id, 'type' => 'a_emporter', 'status' => $status, 'total' => $quantity * $price, 'created_at' => $date, 'updated_at' => $date]);
    $order->forceFill(['remise' => $discount, 'created_at' => $date, 'updated_at' => $date])->save();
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
    $this->getJson('/api/v1/caisse')->assertForbidden();
    $this->getJson('/api/v1/inventory')->assertForbidden();
    $this->postJson('/api/v1/articles', [])->assertForbidden();
    $this->postJson('/api/v1/tables', [])->assertForbidden();
});
