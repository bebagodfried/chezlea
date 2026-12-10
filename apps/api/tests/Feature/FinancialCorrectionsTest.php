<?php

declare(strict_types=1);

use App\Models\Annulation;
use App\Models\Article;
use App\Models\Decaissement;
use App\Models\EvenementAudit;
use App\Models\Familly;
use App\Models\Order;
use App\Models\Paiement;
use App\Models\Remboursement;
use App\Models\User;
use App\Services\CaisseService;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    Spatie\Permission\Models\Role::findOrCreate('serveur', 'web');
    Spatie\Permission\Models\Role::findOrCreate('caissier', 'web');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->orderServer = User::factory()->create();
    $this->orderServer->assignRole('serveur');
    Sanctum::actingAs($this->admin, ['api:access']);
    $family        = Familly::query()->create(['name' => 'boisson']);
    $this->a       = Article::query()->create(['name' => 'A', 'price' => 1000, 'familly_id' => $family->id, 'stock' => 10]);
    $this->b       = Article::query()->create(['name' => 'B', 'price' => 500, 'familly_id' => $family->id, 'stock' => 10]);
    $id            = postOrderAsServer('/api/v1/orders', ['type' => 'a_emporter', 'items' => [['article_id' => $this->a->id, 'quantity' => 1], ['article_id' => $this->b->id, 'quantity' => 1]]], $this->orderServer)->assertCreated()->json('id');
    $this->order   = Order::query()->findOrFail($id);
    $this->lines   = $this->order->orderItems()->orderBy('id')->get();
    $this->cashier = User::factory()->create();
    $this->cashier->assignRole('caissier');
    Sanctum::actingAs($this->cashier, ['api:access']);
    $this->session = app(CaisseService::class)->ouvrir($this->cashier->id, '1000.00', '2026-12-05');
});

function correctionPayment(string $amount = '1500.00', string $discount = '0', string $mode = 'especes'): array
{
    return ['session_caisse_id' => test()->session->id, 'order_ids' => [test()->order->id], 'montant' => $amount, 'remise' => $discount, 'mode' => $mode, 'cle_idempotence' => (string) Str::uuid()];
}
function correctionCancellation(?array $ids = null, bool $restore = false): array
{
    return ['order_item_ids' => $ids ?? test()->lines->pluck('id')->all(), 'restituer_stock' => $restore, 'motif' => 'Retour client confirmé', 'cle_idempotence' => (string) Str::uuid()];
}
function correctionRefund(string $amount): array
{
    return ['session_caisse_id' => test()->session->id, 'montant' => $amount, 'motif' => 'Remboursement après annulation', 'cle_idempotence' => (string) Str::uuid()];
}

it('cancels an unpaid line once with an explicit recoverable stock decision', function (bool $restore): void {
    $payload = correctionCancellation([$this->lines[0]->id], $restore);
    $url     = '/api/v1/orders/' . $this->order->id . '/cancellations';
    $id      = postAsUser($url, $payload, $this->admin)->assertCreated()->assertJsonPath('montant', '1000.00')->json('id');
    postAsUser($url, $payload, $this->admin)->assertCreated()->assertJsonPath('id', $id);
    expect($this->a->fresh()->stock)->toBe($restore ? 10 : 9)->and($this->b->fresh()->stock)->toBe(9)->and($this->order->fresh()->total)->toBe(1500)->and(Annulation::query()->count())->toBe(1);
    $this->getJson('/api/v1/orders/' . $this->order->id)->assertJsonPath('solde', '500.00')->assertJsonPath('montant_annule', '1000.00')->assertJsonPath('a_rembourser', '0.00');
    postAsUser($url, [...$payload, 'restituer_stock' => ! $restore], $this->admin)->assertUnprocessable();
    postAsUser($url, [...$payload, 'cle_idempotence' => (string) Str::uuid()], $this->admin)->assertUnprocessable();
    expect(EvenementAudit::query()->where('action', 'commande.annulee')->count())->toBe(1);
})->with([false, true]);

it('collects only the retained lines after a partial cancellation and reports its reason', function (): void {
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation([$this->lines[0]->id]), $this->admin)->assertCreated();
    $this->postJson('/api/v1/encaissements', correctionPayment('500.00'))->assertCreated();
    expect($this->order->fresh()->status)->toBe('paid');
    $this->getJson('/api/v1/reports/sales?period=today')->assertOk()->assertJsonPath('summary.net_revenue', '500.00')->assertJsonPath('cancellations.data.0.comment', 'Retour client confirmé');
});

it('allocates discounts exactly and refunds only the cancellation credit on the original payment', function (): void {
    $this->postJson('/api/v1/encaissements', correctionPayment('1350.00', '150'))->assertCreated();
    $source = Paiement::query()->where('nature', 'encaissement')->firstOrFail();
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation([$this->lines[0]->id]), $this->admin)->assertCreated()->assertJsonPath('montant', '900.00');
    $url = '/api/v1/paiements/' . $source->id . '/remboursements';
    $this->postJson($url, correctionRefund('900.01'))->assertUnprocessable();
    $payload = correctionRefund('899.99');
    $id      = $this->postJson($url, $payload)->assertCreated()->json('id');
    $this->postJson($url, $payload)->assertCreated()->assertJsonPath('id', $id);
    $this->postJson($url, correctionRefund('0.01'))->assertCreated();
    $this->postJson($url, correctionRefund('0.01'))->assertUnprocessable();
    expect($this->order->fresh()->total)->toBe(1500)->and($this->order->fresh()->remise)->toBe('150.00')->and($this->order->fresh()->status)->toBe('paid');
    $this->getJson('/api/v1/orders/' . $this->order->id)->assertJsonPath('solde', '0.00')->assertJsonPath('a_rembourser', '0.00');
    $this->getJson('/api/v1/corrections?order=' . $this->order->id)->assertOk()->assertJsonPath('data.0.payments.0.disponible', '450.00')->assertJsonCount(2, 'data.0.refunds');
    $this->getJson('/api/v1/reports/sales?period=today')->assertJsonPath('summary.gross_revenue', '500.00')->assertJsonPath('summary.discounts', '50.00')->assertJsonPath('summary.net_revenue', '450.00')->assertJsonPath('summary.refunded', '900.00');
});

it('cancels a paid order without erasing its sale and original settlement records', function (): void {
    $this->postJson('/api/v1/encaissements', correctionPayment())->assertCreated();
    $source = Paiement::query()->firstOrFail();
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation(), $this->admin)->assertCreated();
    $this->getJson('/api/v1/orders/' . $this->order->id)->assertJsonPath('status', 'cancelled')->assertJsonPath('solde', '0.00')->assertJsonPath('a_rembourser', '1500.00');
    $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', correctionRefund('1500.00'))->assertCreated()->assertJsonPath('mode', 'especes');
    $this->getJson('/api/v1/caisse')->assertJsonPath('current.attendu', '1000.00');
    expect($source->fresh()->montant)->toBe('1500.00')->and($source->fresh()->nature)->toBe('encaissement')->and($this->order->orderItems()->count())->toBe(2);
    $this->assertDatabaseCount('paiements', 2);
    expect(fn () => $source->update(['montant' => '0.00']))->toThrow(LogicException::class);
    expect(fn () => Remboursement::query()->firstOrFail()->delete())->toThrow(LogicException::class);
});

it('preserves the original payment mode and requires enough cash only for cash refunds', function (string $mode): void {
    $this->postJson('/api/v1/encaissements', correctionPayment(mode: $mode))->assertCreated();
    $source = Paiement::query()->firstOrFail();
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation(), $this->admin)->assertCreated();
    $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', [...correctionRefund('1500.00'), 'mode' => 'especes'])->assertCreated()->assertJsonPath('mode', $mode);
    $this->getJson('/api/v1/caisse')->assertJsonPath('current.attendu', '1000.00');
})->with(['especes', 'tmoney', 'carte', 'flooz']);

it('does not refund an uncorrected sale or a refund used as its own origin', function (): void {
    $this->postJson('/api/v1/encaissements', correctionPayment())->assertCreated();
    $source = Paiement::query()->firstOrFail();
    $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', correctionRefund('1.00'))->assertUnprocessable();
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation(), $this->admin)->assertCreated();
    $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', correctionRefund('1000.00'))->assertCreated();
    $refund = Paiement::query()->where('nature', 'remboursement')->firstOrFail();
    $this->postJson('/api/v1/paiements/' . $refund->id . '/remboursements', correctionRefund('1.00'))->assertUnprocessable();
});

it('records refunds in the current cash session without changing an already closed reconciliation', function (): void {
    $this->postJson('/api/v1/encaissements', correctionPayment())->assertCreated();
    $source = Paiement::query()->firstOrFail();
    app(CaisseService::class)->cloturer($this->session->id, $this->cashier->id, '2500.00', null);
    $old           = $this->session->fresh();
    $this->session = app(CaisseService::class)->ouvrir($this->cashier->id, '1500.00', '2026-12-05');
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation(), $this->admin)->assertCreated();
    $payload = correctionRefund('1500.00');
    $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', $payload)->assertCreated();
    app(CaisseService::class)->cloturer($this->session->id, $this->cashier->id, '0.00', null);
    app(CaisseService::class)->ouvrir($this->cashier->id, '0.00', '2026-12-05');
    $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', $payload)->assertCreated();
    expect($old->fresh()->montant_attendu)->toBe('2500.00')->and($old->fresh()->bilan_cloture)->toBe($old->bilan_cloture)->and($old->fresh()->ecart)->toBe('0.00');
    expect($this->session->fresh()->bilan_cloture['remboursements_especes'])->toBe('1500.00')->and($this->session->fresh()->ecart)->toBe('0.00');
});

it('records reasoned cash outflows once and incorporates them into reconciliation', function (string $category): void {
    $payload = ['session_caisse_id' => $this->session->id, 'montant' => '200.25', 'motif' => $category === 'transport' ? 'Transport de marchandises' : 'Achat de fournitures', 'categorie' => $category, 'reference' => 'FACT-1', 'cle_idempotence' => (string) Str::uuid()];
    $id      = $this->postJson('/api/v1/decaissements', $payload)->assertCreated()->json('id');
    $this->postJson('/api/v1/decaissements', $payload)->assertCreated()->assertJsonPath('id', $id);
    $this->postJson('/api/v1/decaissements', [...$payload, 'montant' => '100.00'])->assertUnprocessable();
    $this->postJson('/api/v1/decaissements', [...$payload, 'montant' => '800.00', 'cle_idempotence' => (string) Str::uuid()])->assertUnprocessable();
    $this->getJson('/api/v1/caisse')->assertJsonPath('current.attendu', '799.75')->assertJsonPath('current.bilan.decaissements', '200.25');
    app(CaisseService::class)->cloturer($this->session->id, $this->cashier->id, '799.75', null);
    expect($this->session->fresh()->montant_attendu)->toBe('799.75')->and($this->session->fresh()->ecart)->toBe('0.00')->and(Decaissement::query()->count())->toBe(1);
    app(CaisseService::class)->ouvrir($this->cashier->id, '799.75', '2026-12-05');
    $this->postJson('/api/v1/decaissements', $payload)->assertCreated();
})->with(['achat', 'transport']);

it('allows only administrators to configure modes partial payments and discounts without changing past payments', function (): void {
    $policy = ['modes' => ['especes' => true, 'tmoney' => false, 'carte' => false, 'flooz' => false], 'partial_payments' => false, 'discounts' => false];
    postAsUser('/api/v1/caisse/policy', $policy, $this->admin)->assertOk()->assertJsonPath('partial_payments', false);
    $this->postJson('/api/v1/encaissements', correctionPayment('500.00'))->assertUnprocessable();
    $this->postJson('/api/v1/encaissements', correctionPayment('1400.00', '100'))->assertUnprocessable();
    $this->postJson('/api/v1/encaissements', correctionPayment(mode: 'carte'))->assertUnprocessable();
    $payment = correctionPayment();
    $this->postJson('/api/v1/encaissements', $payment)->assertCreated();
    $policy['modes'] = ['especes' => false, 'tmoney' => false, 'carte' => true, 'flooz' => false];
    postAsUser('/api/v1/caisse/policy', $policy, $this->admin)->assertOk();
    $this->postJson('/api/v1/encaissements', $payment)->assertCreated();
    $this->assertDatabaseCount('paiements', 1);
    $policy['modes']['carte'] = false;
    postAsUser('/api/v1/caisse/policy', $policy, $this->admin)->assertUnprocessable();
});

it('keeps cent precision through repeated fractional refunds', function (): void {
    $article     = Article::query()->create(['name' => 'Petit prix', 'price' => 1, 'familly_id' => $this->a->familly_id]);
    $id          = postOrderAsServer('/api/v1/orders', ['type' => 'a_emporter', 'items' => [['article_id' => $article->id, 'quantity' => 1]]], $this->orderServer)->assertCreated()->json('id');
    $this->order = Order::query()->findOrFail($id);
    $this->lines = $this->order->orderItems()->get();
    $this->postJson('/api/v1/encaissements', correctionPayment('0.30', '0.70'))->assertCreated();
    $source = Paiement::query()->where('order_id', $id)->firstOrFail();
    postAsUser('/api/v1/orders/' . $id . '/cancellations', correctionCancellation(), $this->admin)->assertCreated()->assertJsonPath('montant', '0.30');
    foreach (range(1, 3) as $index) {
        $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', correctionRefund('0.10'))->assertCreated();
    }
    $this->getJson('/api/v1/corrections?order=' . $id)->assertJsonPath('data.0.a_rembourser', '0.00')->assertJsonPath('data.0.payments.0.disponible', '0.00');
});

it('rejects correction and cash operations from accounts without operational rights', function (string $role): void {
    $user = User::factory()->create();
    $user->assignRole($role);
    Sanctum::actingAs($user, ['api:access']);
    $response = $this->getJson('/api/v1/corrections');
    $role === 'superviseur' ? $response->assertOk() : $response->assertForbidden();
    $this->postJson('/api/v1/orders/' . $this->order->id . '/cancellations', [])->assertForbidden();
    $this->postJson('/api/v1/decaissements', [])->assertForbidden();
    $this->postJson('/api/v1/caisse/policy', [])->assertForbidden();
})->with(['serveur', 'cuisine', 'superviseur', 'user']);

it('rolls back cancellation stock compensation and ledger records together when traceability fails', function (): void {
    Illuminate\Support\Facades\DB::table('settings')->where('key', 'sync_source_uuid')->update(['value' => 'invalid-source']);
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation(restore: true), $this->admin)->assertStatus(500);
    expect($this->a->fresh()->stock)->toBe(9)->and($this->b->fresh()->stock)->toBe(9)->and($this->lines[0]->fresh()->status)->toBe('pending')->and($this->order->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('annulations', 0);
});

it('rejects foreign order lines and foreign cash sessions without altering their records', function (): void {
    $id   = postOrderAsServer('/api/v1/orders', ['type' => 'a_emporter', 'items' => [['article_id' => $this->a->id, 'quantity' => 1]]], $this->orderServer)->assertCreated()->json('id');
    $line = Order::query()->findOrFail($id)->orderItems()->firstOrFail();
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation([$this->lines[0]->id, $line->id], true), $this->admin)->assertUnprocessable();
    $this->postJson('/api/v1/encaissements', correctionPayment())->assertCreated();
    $source = Paiement::query()->where('order_id', $this->order->id)->firstOrFail();
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation(), $this->admin)->assertCreated();
    $other = User::factory()->create();
    $other->assignRole('caissier');
    $session = app(CaisseService::class)->ouvrir($other->id, '1000.00', '2026-12-05');
    $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', [...correctionRefund('100.00'), 'session_caisse_id' => $session->id])->assertUnprocessable();
    $this->assertDatabaseCount('remboursements', 0);
});

it('preserves retained lines after cancellation while the kitchen profile stays disabled', function (): void {
    $batch = $this->order->preparations()->firstOrFail();
    $this->postJson('/api/v1/preparations/' . $batch->id . '/issue', ['cle_idempotence' => (string) Str::uuid()])->assertOk();
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation([$this->lines[0]->id]), $this->admin)->assertCreated();
    Sanctum::actingAs($this->admin, ['api:access']);
    $this->getJson('/api/v1/kitchen')->assertForbidden();
    expect($this->lines[0]->fresh()->status)->toBe('cancelled');
    expect($this->lines[1]->fresh()->status)->not->toBe('cancelled');
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation([$this->lines[1]->id]), $this->admin)->assertCreated();
    Sanctum::actingAs($this->admin, ['api:access']);
    $this->getJson('/api/v1/kitchen')->assertForbidden();
    expect($this->order->fresh()->status)->toBe('cancelled');
});

it('settles a retained balance covered by an earlier partial payment without recording another payment', function (): void {
    $this->postJson('/api/v1/encaissements', correctionPayment('500.00'))->assertCreated();
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation([$this->lines[0]->id]), $this->admin)->assertCreated();
    expect($this->order->fresh()->status)->toBe('paid');
    $this->getJson('/api/v1/orders/' . $this->order->id)->assertJsonPath('solde', '0.00')->assertJsonPath('a_rembourser', '0.00');
    $this->assertDatabaseCount('paiements', 1);
});

it('keeps cancelled credit fixed when a later complement and discount are added to the open order', function (): void {
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation([$this->lines[0]->id]), $this->admin)->assertCreated();
    postOrderAsServer('/api/v1/orders/' . $this->order->id . '/complements', ['cle_idempotence' => (string) Str::uuid(), 'items' => [['article_id' => $this->b->id, 'quantity' => 1]]], $this->orderServer)->assertCreated();
    $this->getJson('/api/v1/orders/' . $this->order->id)->assertJsonPath('total', 2000)->assertJsonPath('montant_annule', '1000.00')->assertJsonPath('solde', '1000.00');
    $this->postJson('/api/v1/encaissements', correctionPayment('990.00', '10'))->assertCreated()->assertJsonPath('details.0.annule', '1000.00');
    $this->getJson('/api/v1/reports/sales?period=today')->assertJsonPath('summary.net_revenue', '990.00');
});

it('keeps cash configuration after rerunning its data migration and forbids cashier changes', function (): void {
    $policy = ['modes' => ['especes' => true, 'tmoney' => false, 'carte' => false, 'flooz' => false], 'partial_payments' => false, 'discounts' => false];
    postAsUser('/api/v1/caisse/policy', $policy, $this->admin)->assertOk();
    (require database_path('migrations/2026_12_05_163636_seed_cash_policy_settings.php'))->up();
    expect(App\Models\Setting::query()->where('key', 'cash_partial_payments')->value('value'))->toBe('false');
    $cashier = User::factory()->create();
    $cashier->assignRole('caissier');
    app(CaisseService::class)->ouvrir($cashier->id, '0.00', '2026-12-05');
    Sanctum::actingAs($cashier, ['api:access']);
    $this->postJson('/api/v1/caisse/policy', $policy)->assertForbidden();
    $this->getJson('/api/v1/corrections')->assertOk();
});

it('forbids cashiers from cancelling open or paid orders through the API and the service', function (bool $paid): void {
    if ($paid) {
        $this->postJson('/api/v1/encaissements', correctionPayment())->assertCreated();
    }
    $cashier = User::factory()->create();
    $cashier->assignRole('caissier');
    app(CaisseService::class)->ouvrir($cashier->id, '1500.00', '2026-12-05');
    Sanctum::actingAs($cashier, ['api:access']);
    $payload = correctionCancellation(restore: true);
    $this->postJson('/api/v1/orders/' . $this->order->id . '/cancellations', $payload)->assertForbidden();
    expect(fn () => app(App\Services\CorrectionService::class)->cancel($this->order, $cashier, $payload['order_item_ids'], $payload['motif'], true, $payload['cle_idempotence']))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    expect($this->order->fresh()->status)->toBe($paid ? 'paid' : 'pending')->and($this->a->fresh()->stock)->toBe(9)->and(Annulation::query()->count())->toBe(0);
    $this->getJson('/api/v1/corrections')->assertOk();
})->with([false, true]);

it('lets a cashier refund a payment after an administrator has cancelled the order', function (): void {
    $this->postJson('/api/v1/encaissements', correctionPayment())->assertCreated();
    $source = Paiement::query()->where('nature', 'encaissement')->firstOrFail();
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation(), $this->admin)->assertCreated();
    $cashier = User::factory()->create();
    $cashier->assignRole('caissier');
    $this->session = app(CaisseService::class)->ouvrir($cashier->id, '1500.00', '2026-12-05');
    Sanctum::actingAs($cashier, ['api:access']);
    $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', correctionRefund('1500.00'))->assertCreated();
});

it('refunds historical mobile money and other payments using their original mode', function (string $legacyMode): void {
    $this->postJson('/api/v1/encaissements', correctionPayment(mode: 'carte'))->assertCreated();
    $source = Paiement::query()->where('nature', 'encaissement')->firstOrFail();
    // Arrange a pre-migration ledger; production records remain immutable.
    Illuminate\Support\Facades\DB::table('paiements')->where('id', $source->id)->update(['mode' => $legacyMode]);
    postAsUser('/api/v1/orders/' . $this->order->id . '/cancellations', correctionCancellation(), $this->admin)->assertCreated();
    $this->postJson('/api/v1/paiements/' . $source->id . '/remboursements', correctionRefund('1500.00'))->assertCreated()->assertJsonPath('mode', $legacyMode);
})->with(['mobile_money', 'autre']);
