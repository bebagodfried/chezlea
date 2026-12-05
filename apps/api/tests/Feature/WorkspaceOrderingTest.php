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
    $user->assignRole('user');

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
