<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Encaissement;
use App\Models\Familly;
use App\Models\Order;
use App\Models\User;
use App\Services\CaisseService;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->cashier = User::factory()->create();
    $this->cashier->assignRole('caissier');
    $this->server = User::factory()->create(['firstname' => 'Alice', 'lastname' => 'Service']);
    $this->server->assignRole('serveur');
    $this->session = app(CaisseService::class)->ouvrir($this->cashier->id, '0.00', now()->toDateString());
    $family        = Familly::query()->create(['name' => 'Repas']);
    $this->meal    = Article::query()->create(['name' => 'Plat maison', 'price' => 1000, 'familly_id' => $family->id, 'stock' => null, 'description' => 'Riz et légumes']);
    $this->drink   = Article::query()->create(['name' => 'Canette BEKERS', 'price' => 500, 'familly_id' => $family->id, 'stock' => 5]);
    Sanctum::actingAs($this->cashier, ['api:access']);
    $id = postOrderAsServer('/api/v1/orders', [
        'type'  => 'a_emporter', 'cle_idempotence' => (string) Str::uuid(), 'commentaire' => 'Allergie arachide',
        'items' => [
            ['article_id' => $this->meal->id, 'quantity' => 2, 'commentaire' => 'Sans piment'],
            ['article_id' => $this->drink->id, 'quantity' => 1],
        ],
    ], $this->server)->assertCreated()->json('id');
    $this->order   = Order::query()->findOrFail($id);
    $this->payload = ['cle_idempotence' => (string) Str::uuid(), 'session_caisse_id' => $this->session->id, 'order_ids' => [$id], 'montant' => '2500', 'mode' => 'especes', 'montant_recu' => '5000'];
});

/** @return array<string, string> */
function receiptSections(string $html): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
    $sections = [];
    foreach ((new DOMXPath($document))->query('//article') as $node) {
        $sections[$node->getAttribute('data-ticket-type')] = $node->textContent;
    }

    return $sections;
}

it('prints only the itemized client ticket with stable historical details and no duplicate payment', function (): void {
    $response = $this->postJson('/api/v1/encaissements', $this->payload)->assertCreated()
        ->assertJsonPath('monnaie_rendue', '2500.00')->assertJsonCount(2, 'details.0.items');
    $id = $response->json('id');
    $this->meal->update(['name' => 'Renommé', 'description' => 'Description remplacée', 'price' => 9000, 'stock' => 2]);
    $this->drink->update(['stock' => null]);
    $this->postJson('/api/v1/encaissements', $this->payload)->assertCreated()->assertJsonPath('id', $id);
    $html     = $this->get('/api/v1/encaissements/' . $id . '/recu')->assertOk()->assertDontSee('EXEMPLAIRE')->assertDontSee('BON CUISINE')->getContent();
    $sections = receiptSections($html);
    expect(array_keys($sections))->toBe(['client']);
    expect($sections['client'])->toContain('Canette BEKERS', 'Plat maison', '2500.00', '5000.00', 'FCFA', 'Alice Service', 'Sans piment');
    expect($sections['client'])->toContain('Riz et légumes', 'Allergie arachide')->not->toContain('Renommé', 'Description remplacée');
    $this->assertDatabaseCount('impressions', 3);
    expect(App\Models\Impression::query()->whereNotNull('encaissement_id')->count())->toBe(1);
    $this->assertDatabaseCount('encaissements', 1);
    $this->assertDatabaseCount('paiements', 1);
});

it('enriches legacy receipts without rewriting the immutable payment', function (): void {
    $details = [['order_id' => $this->order->id, 'total' => '2500.00', 'montant' => '2500.00', 'solde' => '0.00']];
    $payment = Encaissement::query()->create([
        'session_caisse_id' => $this->session->id, 'user_id' => $this->cashier->id,
        'cle_idempotence'   => (string) Str::uuid(), 'order_ids' => [$this->order->id],
        'montant'           => '2500.00', 'remise' => '0.00', 'mode' => 'carte', 'encaisse_le' => now()->subMinute(), 'details' => $details,
    ]);
    $sections = receiptSections($this->get('/api/v1/encaissements/' . $payment->id . '/recu')->assertOk()->getContent());
    expect($sections['client'])->toContain('Plat maison', 'Canette BEKERS');
    expect(array_keys($sections))->toBe(['client']);
    expect($payment->fresh()->details)->toBe($details);
});

it('filters stock tracked articles only from the kitchen preparation document', function (): void {
    $batch    = $this->order->preparations()->firstOrFail();
    $key      = $this->postJson('/api/v1/preparations/' . $batch->id . '/issue', ['cle_idempotence' => (string) Str::uuid()])->assertOk()->json('print_key');
    $sections = receiptSections($this->get('/api/v1/preparations/' . $batch->id . '/prints/' . $key)->assertOk()->getContent());
    expect($sections['bon_cuisine'])->toContain('Plat maison', 'Riz et légumes', 'Sans piment')->not->toContain('Canette BEKERS', 'XOF', 'FCFA');
    expect($sections['ticket_client'])->toContain('Canette BEKERS', 'Plat maison', '2500', 'XOF');
    $this->assertDatabaseCount('encaissements', 0);
});

it('keeps previously paid items on a legacy receipt after a later cancellation', function (): void {
    $paidAt = now()->subMinutes(5);
    $item   = $this->order->orderItems()->where('article_id', $this->meal->id)->firstOrFail();
    $item->forceFill(['status' => 'cancelled', 'annule_le' => now()])->save();
    $snapshot = App\Services\OrderTicketDetails::snapshot($this->order->fresh(), $paidAt);
    expect(array_column($snapshot['items'], 'designation'))->toContain('Plat maison');
    $snapshot = App\Services\OrderTicketDetails::snapshot($this->order->fresh());
    expect(array_column($snapshot['items'], 'designation'))->not->toContain('Plat maison');
});

it('prints only the client ticket including all stock tracked articles', function (): void {
    $this->meal->update(['stock' => 4]);
    $id       = $this->postJson('/api/v1/encaissements', $this->payload)->assertCreated()->json('id');
    $sections = receiptSections($this->get('/api/v1/encaissements/' . $id . '/recu')->assertOk()->getContent());
    expect(array_keys($sections))->toBe(['client']);
    expect($sections['client'])->toContain('Plat maison', 'Canette BEKERS');
});

it('prints the fiscal header and four column client table on browser and thermal receipts', function (int $width): void {
    $id      = $this->postJson('/api/v1/encaissements', $this->payload)->assertCreated()->json('id');
    $payment = Encaissement::findOrFail($id);
    $html    = $this->get('/api/v1/encaissements/' . $id . '/recu')->assertOk()->getContent();
    $dom     = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//header//img[@alt="Chez Léa"]')->length)->toBe(1);
    expect($xpath->query('//table/thead/tr/th')->length)->toBe(4);
    expect($xpath->query('//table/tbody/tr[1]/td')->length)->toBe(4);
    expect($html)->toContain('1000008523', '(+228) 90 11 12 47 / 96 60 59 48', 'Quartier Attikoumé, à 15 m du Supermarché la Concorde', 'Désignation', 'P.T.', 'Mode : Espèce');
    expect($payment->details[0]['items'][0]['article_id'])->toBe($this->meal->id);
    $document = app(App\Services\NetworkPrintDocument::class)->resolve($this->cashier, ['type' => 'receipt', 'id' => $id])[0];
    expect($document['layout']['blocks'][0]['type'])->toBe('brand_header');
    $rows = collect($document['layout']['blocks'])->where('type', 'table_row')->values();
    expect($rows)->toHaveCount(3);
    expect($rows[1]['cells'][0])->toBe((string) $this->meal->id);
    $renderer = app(App\Services\EscPosRenderer::class);
    $plan     = $renderer->layout($document['layout'], $width);
    foreach ($plan['commands'] as $command) {
        if ($command['type'] === 'text') {
            expect($command['x'])->toBeGreaterThanOrEqual(16);
            expect($command['x'] + $command['width'])->toBeLessThanOrEqual($width - 16);
        }
    }
    $image = $renderer->preview($document['layout'], $width);
    expect($renderer->render($document['layout'], $width, true))->toStartWith("\x1b\x40");
    if ($directory = getenv('THERMAL_PREVIEW_DIR')) {
        imagepng($image, $directory . '/client-new-' . $width . '.png');
        file_put_contents($directory . '/client-new.html', $html);
    }
})->with([416, 576]);

it('collects Tmoney and Flooz separately and refuses obsolete modes for new payments', function (string $mode): void {
    $payload = [...$this->payload, 'mode' => $mode];
    unset($payload['montant_recu']);
    $id = $this->postJson('/api/v1/encaissements', $payload)->assertCreated()->assertJsonPath('monnaie_rendue', null)->json('id');
    expect(Encaissement::findOrFail($id)->mode)->toBe($mode);
    $this->getJson('/api/v1/reports/sales?period=today')->assertOk()->assertJsonPath('payments.0.mode', $mode);
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('current.attendu', '0.00')->assertJsonPath('current.bilan.modes.' . $mode . '.encaissements', '2500.00');
})->with(['tmoney', 'flooz']);

it('rejects legacy modes for a new settlement', function (string $mode): void {
    $payload = [...$this->payload, 'mode' => $mode];
    unset($payload['montant_recu']);
    $this->postJson('/api/v1/encaissements', $payload)->assertUnprocessable()->assertJsonValidationErrors('mode');
    $this->assertDatabaseCount('encaissements', 0);
})->with(['mobile_money', 'autre']);
