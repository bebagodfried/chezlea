<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Familly;
use App\Models\Order;
use App\Models\Table;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
});

it('lists catalog data for authenticated users', function (): void {
    $user = User::factory()->create();
    $user->assignRole('user');

    $family = Familly::query()->create(['name' => 'pizza', 'description' => 'pizza']);
    Article::query()->create(['name' => 'MARGUERITA', 'price' => 2000, 'familly_id' => $family->id]);
    Table::query()->create(['label' => 'Table N01', 'description' => '']);

    Sanctum::actingAs($user, ['api:access']);

    $this->getJson('/api/v1/families')->assertOk()->assertJsonFragment(['name' => 'pizza']);
    $this->getJson('/api/v1/tables')->assertOk()->assertJsonFragment(['label' => 'Table N01']);
    $this->getJson('/api/v1/articles')->assertOk()->assertJsonFragment(['name' => 'MARGUERITA']);
});

it('creates an order from cart items', function (): void {
    $user = User::factory()->create(['firstname' => 'Awa', 'lastname' => 'Diallo', 'username' => 'awa.serveur']);
    Spatie\Permission\Models\Role::findOrCreate('serveur', 'web');
    $user->assignRole('serveur');

    $family  = Familly::query()->create(['name' => 'pizza', 'description' => 'pizza']);
    $article = Article::query()->create(['name' => 'MARGUERITA', 'price' => 2000, 'familly_id' => $family->id]);
    $table   = Table::query()->create(['label' => 'Table N01', 'description' => '']);

    Sanctum::actingAs($user, ['api:access']);

    $response = $this->postJson('/api/v1/orders', [
        'type'        => 'sur_place',
        'table_id'    => $table->id,
        'commentaire' => 'Sans oignon',
        'items'       => [
            ['article_id' => $article->id, 'quantity' => 2],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('type', 'sur_place')
        ->assertJsonPath('table_id', $table->id)
        ->assertJsonPath('total', 4000)
        ->assertJsonPath('server.id', $user->id)
        ->assertJsonPath('server.name', 'Awa Diallo')
        ->assertJsonPath('server.username', 'awa.serveur')
        ->assertJsonPath('items.0.name', 'MARGUERITA')
        ->assertJsonPath('items.0.quantity', 2);

    $order = Order::query()->firstOrFail();
    $this->getJson('/api/v1/orders')->assertOk()->assertJsonPath('0.server.name', 'Awa Diallo');
    $this->getJson('/api/v1/orders/' . $order->id)->assertOk()->assertJsonPath('server.id', $user->id)->assertJsonMissingPath('server.email');
    expect($order->server_id)->toBe($user->id);
    expect($order->orderItems)->toHaveCount(1);
});

it('allows administrators to create articles and tables with validated fields', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Sanctum::actingAs($admin, ['api:access']);
    $family = Familly::query()->create(['name' => 'boisson', 'description' => '']);
    $id     = $this->postJson('/api/v1/articles', ['name' => 'Nouveau jus', 'price' => 750, 'familly_id' => $family->id, 'description' => 'Jus frais', 'tag' => 'frais', 'stock' => 999])->assertCreated()
        ->assertJsonPath('name', 'Nouveau jus')->assertJsonPath('family', 'boisson')->assertJsonPath('stock', null)->json('id');
    $this->assertDatabaseHas('articles', ['id' => $id, 'price' => 750, 'stock' => null]);
    $this->postJson('/api/v1/tables', ['label' => 'Terrasse 1', 'description' => 'Extérieur'])->assertCreated()->assertJsonPath('label', 'Terrasse 1');
    $this->getJson('/api/v1/tables')->assertJsonFragment(['label' => 'Terrasse 1']);
    $this->postJson('/api/v1/articles', ['name' => 'Invalide', 'price' => -10, 'familly_id' => 99999])->assertUnprocessable();
    $this->postJson('/api/v1/tables', ['label' => 'Terrasse 1'])->assertUnprocessable();
});
it('rejects article and table creation by ordinary users', function (): void {
    Sanctum::actingAs(User::factory()->create(), ['api:access']);
    $this->postJson('/api/v1/articles', [])->assertForbidden();
    $this->postJson('/api/v1/tables', [])->assertForbidden();
});

describe('initial stock on article creation', function (): void {
    beforeEach(function (): void {
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->orderServer = User::factory()->create();
        $this->orderServer->assignRole('serveur');
        Sanctum::actingAs($this->admin, ['api:access']);
        $family               = Familly::query()->create(['name' => 'canette', 'description' => '']);
        $this->articlePayload = ['name' => 'Nouvelle canette', 'price' => 500, 'familly_id' => $family->id];
    });
    it('initializes tracked articles and immediately applies stock controls on orders', function (int $quantity): void {
        $id = $this->postJson('/api/v1/articles', [...$this->articlePayload, 'destockable' => true, 'stock_initial' => $quantity])->assertCreated()->assertJsonPath('stock', $quantity)->json('id');
        $this->assertDatabaseHas('mouvements_stock', ['article_id' => $id, 'user_id' => $this->admin->id, 'nature' => 'initial', 'quantite' => $quantity, 'stock_avant' => null, 'stock_apres' => $quantity]);
        $this->assertDatabaseHas('evenements_audit', ['action' => 'stock.ajuste', 'motif' => 'Stock initial à la création de l’article']);
        $order = postOrderAsServer('/api/v1/orders', ['type' => 'a_emporter', 'items' => [['article_id' => $id, 'quantity' => 1]]], $this->orderServer);
        if ($quantity === 0) {
            $order->assertUnprocessable();
            expect(Article::query()->findOrFail($id)->stock)->toBe(0);
        } else {
            $order->assertCreated();
            expect(Article::query()->findOrFail($id)->stock)->toBe($quantity - 1);
        }
    })->with([0, 24]);
    it('keeps stock untracked when the checkbox is off even if a quantity is supplied', function (): void {
        $this->postJson('/api/v1/articles', [...$this->articlePayload, 'destockable' => false, 'stock_initial' => 24])->assertCreated()->assertJsonPath('stock', null);
        $this->assertDatabaseCount('mouvements_stock', 0);
    });
    it('requires a valid initial quantity when stock tracking is enabled', function (array $extra): void {
        $this->postJson('/api/v1/articles', [...$this->articlePayload, 'destockable' => true, ...$extra])->assertUnprocessable()->assertJsonValidationErrors('stock_initial');
        $this->assertDatabaseCount('articles', 0);
        $this->assertDatabaseCount('mouvements_stock', 0);
    })->with([[[]], [['stock_initial' => -1]], [['stock_initial' => 1.5]], [['stock_initial' => 1000000001]]]);
    it('rolls article creation back if inventory initialization fails', function (): void {
        $this->mock(App\Services\InventoryService::class)->shouldReceive('adjust')->once()->andThrow(new RuntimeException('Stock unavailable'));
        $this->postJson('/api/v1/articles', [...$this->articlePayload, 'destockable' => true, 'stock_initial' => 24])->assertServerError();
        $this->assertDatabaseCount('articles', 0);
        $this->assertDatabaseCount('mouvements_stock', 0);
    });
});

function articlePhotoUpload(): Illuminate\Http\UploadedFile
{
    return Illuminate\Http\UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a52cAAAAASUVORK5CYII='));
}
describe('optional article photo', function (): void {
    beforeEach(function (): void {
        Illuminate\Support\Facades\Storage::fake('local');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->orderServer = User::factory()->create();
        $this->orderServer->assignRole('serveur');
        Sanctum::actingAs($this->admin, ['api:access']);
        $family        = Familly::query()->create(['name' => 'boisson', 'description' => '']);
        $this->payload = ['name' => 'Jus photo', 'price' => '500', 'familly_id' => (string) $family->id];
    });
    it('stores a validated photo and initial inventory together from multipart data', function (): void {
        $id      = $this->post('/api/v1/articles', [...$this->payload, 'destockable' => '1', 'stock_initial' => '12', 'image' => articlePhotoUpload()], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('stock', 12)->json('id');
        $article = Article::query()->findOrFail($id);
        expect($article->image)->toStartWith('articles/')->not->toContain('photo.png');
        Illuminate\Support\Facades\Storage::disk('local')->assertExists($article->image);
        $this->get('/api/v1/articles/' . $id . '/photo')->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    });
    it('does not require a photo for article creation', function (): void {
        $id = $this->postJson('/api/v1/articles', $this->payload)->assertCreated()->assertJsonPath('image', null)->json('id');
        $this->get('/api/v1/articles/' . $id . '/photo')->assertNotFound();
    });
    it('rejects invalid files and oversized photos without creating an article', function (): void {
        foreach ([Illuminate\Http\UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'), Illuminate\Http\UploadedFile::fake()->create('image.png', 2049, 'image/png'), Illuminate\Http\UploadedFile::fake()->createWithContent('image.jpg', 'not an image')] as $image) {
            $this->post('/api/v1/articles', [...$this->payload, 'image' => $image], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        $this->assertDatabaseCount('articles', 0);
        expect(Illuminate\Support\Facades\Storage::disk('local')->allFiles('articles'))->toBe([]);
    });
    it('removes the uploaded file if inventory initialization fails', function (): void {
        $this->mock(App\Services\InventoryService::class)->shouldReceive('adjust')->once()->andThrow(new RuntimeException('Inventory unavailable'));
        $this->post('/api/v1/articles', [...$this->payload, 'image' => articlePhotoUpload(), 'destockable' => '1', 'stock_initial' => '12'], ['Accept' => 'application/json'])->assertServerError();
        $this->assertDatabaseCount('articles', 0);
        expect(Illuminate\Support\Facades\Storage::disk('local')->allFiles('articles'))->toBe([]);
    });
    it('requires authentication to read a photo', function (): void {
        $id = $this->post('/api/v1/articles', [...$this->payload, 'image' => articlePhotoUpload()], ['Accept' => 'application/json'])->assertCreated()->json('id');
        auth()->forgetGuards();
        $this->getJson('/api/v1/articles/' . $id . '/photo')->assertUnauthorized();
    });
});
