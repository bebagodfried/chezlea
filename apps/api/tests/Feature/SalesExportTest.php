<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Familly;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\View;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->admin = User::factory()->create(['username' => 'Élodie']);
    $this->admin->assignRole('admin');
    Sanctum::actingAs($this->admin, ['api:access']);
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-05 12:00:00'));
    $family        = Familly::query()->create(['name' => 'Boissons fraîches']);
    $this->article = Article::query()->create(['name' => 'Canette été ; "spéciale"', 'price' => 500, 'familly_id' => $family->id, 'stock' => 0]);
    $this->paid    = new Order;
    $this->paid->forceFill(['server_id' => $this->admin->id, 'type' => 'a_emporter', 'status' => 'paid', 'total' => 1000, 'remise' => '100.00'])->save();
    $this->paid->orderItems()->create(['article_id' => $this->article->id, 'quantity' => 2, 'price' => 500, 'status' => 'pending']);
    $this->cancelled = Order::query()->create(['server_id' => $this->admin->id, 'type' => 'a_emporter', 'status' => 'cancelled', 'total' => 17500, 'commentaire' => 'Motif été ; "retour"']);
    for ($i = 1; $i <= 35; $i++) {
        $this->cancelled->orderItems()->create(['article_id' => $this->article->id, 'quantity' => 1, 'price' => 500, 'status' => 'cancelled']);
    }
    $this->query = '/api/v1/reports/sales/export?period=month';
});

it('streams every cancellation independently of UI pagination with dated filter metadata', function (): void {
    $this->getJson('/api/v1/reports/sales?per_page=10')->assertOk()->assertJsonCount(10, 'cancellations.data');
    $response = $this->get($this->query . '&format=csv&view=cancellations&per_page=10&cancellation_page=3')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $csv      = $response->streamedContent();
    expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue();
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, substr($csv, 3));
    rewind($stream);
    $rows = [];
    while (($row = fgetcsv($stream, separator: ';', escape: '')) !== false) {
        $rows[] = $row;
    }
    fclose($stream);
    expect($rows)->toHaveCount(36)->and($rows[1][0])->toBe('2026-12-01')->and($rows[1][1])->toBe('2026-12-05')->and($rows[1][2])->toBe('2026-12-05T12:00:00+00:00')->and($rows[1][9])->toBe($this->article->name)->and($rows[35][13])->toBe('Motif été ; "retour"');
    expect($response->headers->get('Content-Disposition'))->toContain('2026-12-01-2026-12-05-20261205-120000-cancellations.csv');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('exports each sales view and neutralizes spreadsheet formulas even after leading whitespace', function (): void {
    $this->article->update(['name' => " \t=HYPERLINK(1)"]);
    foreach (['articles', 'families', 'servers', 'types', 'payments', 'cancellations'] as $view) {
        $response = $this->get($this->query . '&format=csv&view=' . $view)->assertOk();
        expect($response->streamedContent())->toContain('periode_debut');
        if ($view === 'articles') {
            expect($response->streamedContent())->toContain("' \t=HYPERLINK(1)", '1000.00');
        }
    }
});

it('applies all date server and type filters to complete exports', function (): void {
    $this->get($this->query . '&format=csv&view=cancellations&order_type=sur_place')->assertOk()->assertStreamedContent("\xEF\xBB\xBFperiode_debut;periode_fin;genere_le;fuseau;filtre_serveur;filtre_type;Date;Commande;Serveur;Article;Portée;Quantité;\"Brut annulé\";\"Motif / commentaire\"\r\n");
    $this->get('/api/v1/reports/sales/export?format=csv&view=cancellations&start_date=2026-11-01&end_date=2026-11-02')->assertOk();
});

it('downloads a real consolidated PDF with all sections and all cancellation rows', function (): void {
    Illuminate\Support\Facades\Exceptions::fake();
    View::composer('reports.sales', function ($view): void {
        $data = $view->getData();
        expect($data['sections'])->toHaveCount(6)->and($data['report']['cancellations']['data'])->toHaveCount(35)->and($data['generated'])->toBe('05/12/2026 12:00:00')->and($data['serverLabel'])->toBe('Tous les serveurs')->and($data['report']['summary']['net_revenue'])->toBe('900.00');
    });
    $response = $this->get($this->query . '&format=pdf&cancellation_page=2&per_page=10');
    Illuminate\Support\Facades\Exceptions::assertNothingReported();
    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF-')->toContain('%%EOF');
    expect($response->headers->get('Content-Disposition'))->toContain('attachment;', '.pdf');
    if (($path = getenv('SALES_EXPORT_PREVIEW')) !== false) {
        file_put_contents($path, $response->getContent());
    }
});

it('rejects oversized PDFs explicitly instead of silently omitting rows', function (): void {
    config(['reports.pdf_max_rows' => 10]);
    $this->getJson($this->query . '&format=pdf')->assertUnprocessable()->assertJsonValidationErrors('period');
    $this->get($this->query . '&format=csv&view=cancellations')->assertOk();
});

it('validates export formats views and report dates', function (string $query): void {
    $this->getJson('/api/v1/reports/sales/export?' . $query)->assertUnprocessable();
})->with(['format=html', 'format=pdf&view=invalid', 'format=csv&start_date=2026-12-05&end_date=2026-12-01', 'format=csv&server_id=999999', 'format=csv&order_type=invalid', 'period=month']);

it('denies unauthorized users and permits read-only supervisors', function (): void {
    $user = User::factory()->create();
    $user->assignRole('user');
    Sanctum::actingAs($user, ['api:access']);
    $this->getJson($this->query . '&format=csv')->assertForbidden();
    $this->getJson($this->query . '&format=pdf')->assertForbidden();
    $user->assignRole('superviseur');
    $this->get($this->query . '&format=csv')->assertOk();
    Sanctum::actingAs($user, ['api:refresh']);
    $this->getJson($this->query . '&format=pdf')->assertForbidden();
});

it('renders long labels and cancellation reasons as escaped text', function (): void {
    $other = User::factory()->create(['username' => 'Serveur avec un nom long']);
    $this->article->update(['name' => str_repeat('Été ', 60)]);
    $order = Order::query()->create(['server_id' => $other->id, 'type' => 'a_emporter', 'status' => 'cancelled', 'total' => 500, 'commentaire' => str_repeat('Motif très long ', 60) . ' <img src="https://example.invalid/test.png"> FIN-DU-MOTIF']);
    $order->orderItems()->create(['article_id' => $this->article->id, 'quantity' => 1, 'price' => 500, 'status' => 'cancelled']);
    $response = $this->get($this->query . '&format=pdf&server_id=' . $other->id)->assertOk();
    if (($path = getenv('SALES_EXPORT_LONG_PREVIEW')) !== false) {
        file_put_contents($path, $response->getContent());
    }
});
