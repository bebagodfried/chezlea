<?php

declare(strict_types=1);
use App\Models\Article;
use App\Models\Familly;
use App\Models\Order;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    Role::findOrCreate('serveur', 'web');
    Role::findOrCreate('caissier', 'web');
    $this->server = User::factory()->create();
    $this->server->assignRole('serveur');
    $this->other = User::factory()->create();
    $this->other->assignRole('serveur');
    $this->own     = Order::query()->create(['server_id' => $this->server->id, 'type' => 'a_emporter', 'status' => 'pending', 'total' => 500]);
    $this->foreign = Order::query()->create(['server_id' => $this->other->id, 'type' => 'a_emporter', 'status' => 'pending', 'total' => 500]);
    $family        = Familly::query()->create(['name' => 'boisson', 'description' => '']);
    $this->article = Article::query()->create(['name' => 'Canette', 'price' => 500, 'familly_id' => $family->id, 'stock' => 10]);
    $this->payload = ['type' => 'a_emporter', 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]];
});
it('keeps server list and direct access scoped to their own orders', function (): void {
    Sanctum::actingAs($this->server, ['api:access']);
    $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $this->own->id);
    $this->getJson('/api/v1/orders/' . $this->own->id)->assertOk();
    $this->getJson('/api/v1/orders/' . $this->foreign->id)->assertForbidden();
    $this->getJson('/api/v1/orders?order=' . $this->foreign->id)->assertOk()->assertJsonCount(0);
});
it('allows operational reads while restricting creation by role', function (string $role, bool $read, bool $write): void {
    $user = User::factory()->create();
    $user->assignRole($role);
    if ($role === 'caissier') {
        app(App\Services\CaisseService::class)->ouvrir($user->id, '0.00', now()->toDateString());
    }
    Sanctum::actingAs($user, ['api:access']);
    $index = $this->getJson('/api/v1/orders');
    $show  = $this->getJson('/api/v1/orders/' . $this->foreign->id);
    if ($read) {
        $index->assertOk();
        $show->assertOk();
    } else {
        $index->assertForbidden();
        $show->assertForbidden();
    }
    $created = $this->postJson('/api/v1/orders', $this->payload);
    if ($write) {
        $created->assertCreated();
    } else {
        $created->assertForbidden();
        expect($this->article->fresh()->stock)->toBe(10);
        $this->assertDatabaseCount('orders', 2);
    }
})->with([['admin', true, false], ['caissier', true, false], ['superviseur', true, false], ['user', false, false]]);
it('does not send a queued order under another users identity', function (): void {
    Sanctum::actingAs($this->server, ['api:access']);
    $this->postJson('/api/v1/orders', [...$this->payload, 'owner_id' => $this->other->id])->assertUnprocessable()->assertJsonValidationErrors('owner_id');
    expect($this->article->fresh()->stock)->toBe(10);
    $this->assertDatabaseCount('orders', 2);
    $this->postJson('/api/v1/orders', [...$this->payload, 'owner_id' => $this->server->id])->assertCreated()->assertJsonPath('server_id', $this->server->id);
});
it('requires authentication for all order operations', function (): void {
    $this->getJson('/api/v1/orders')->assertUnauthorized();
    $this->getJson('/api/v1/orders/' . $this->foreign->id)->assertUnauthorized();
    $this->postJson('/api/v1/orders', $this->payload)->assertUnauthorized();
});
