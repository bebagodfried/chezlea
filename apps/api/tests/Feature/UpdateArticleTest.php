<?php

declare(strict_types=1);
use App\Models\Article;
use App\Models\Familly;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

function editPhoto(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a52cAAAAASUVORK5CYII='));
}
beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    Storage::fake('local');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->orderServer = User::factory()->create();
    $this->orderServer->assignRole('serveur');
    Sanctum::actingAs($this->admin, ['api:access']);
    $family        = Familly::query()->create(['name' => 'canette', 'description' => '']);
    $this->payload = ['name' => 'Canette', 'price' => 500, 'familly_id' => $family->id, 'description' => 'Avant', 'tag' => 'ancien'];
    $this->article = Article::query()->create($this->payload);
    $this->url     = '/api/v1/articles/' . $this->article->id;
});
it('saves edited fields without changing tracked inventory or historical order prices', function (): void {
    $this->article->update(['stock' => 8]);
    postOrderAsServer('/api/v1/orders', ['type' => 'a_emporter', 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]], $this->orderServer)->assertCreated();
    $family = Familly::query()->create(['name' => 'boisson', 'description' => '']);
    $this->putJson($this->url, [...$this->payload, 'name' => 'Canette modifiée', 'price' => 750, 'familly_id' => $family->id, 'description' => null, 'tag' => 'nouveau', 'stock' => 999])->assertOk()->assertJsonPath('name', 'Canette modifiée')->assertJsonPath('price', 750)->assertJsonPath('family', 'boisson')->assertJsonPath('stock', 7)->assertJsonPath('description', null);
    $this->assertDatabaseHas('order_items', ['article_id' => $this->article->id, 'price' => 500]);
    $this->assertDatabaseCount('mouvements_stock', 1);
    $this->assertDatabaseHas('evenements_audit', ['action' => 'article.modifie', 'user_id' => $this->admin->id]);
    $this->assertDatabaseHas('evenements_synchronisation', ['type' => 'article.updated']);
});
it('preserves replaces and removes photos through multipart method spoofing', function (): void {
    $id      = $this->post('/api/v1/articles', [...$this->payload, 'image' => editPhoto()], ['Accept' => 'application/json'])->assertCreated()->json('id');
    $article = Article::query()->findOrFail($id);
    $old     = $article->image;
    $this->putJson('/api/v1/articles/' . $id, [...$this->payload, 'name' => 'Sans remplacement'])->assertOk()->assertJsonPath('image', $old);
    Storage::disk('local')->assertExists($old);
    $path = $this->post('/api/v1/articles/' . $id, [...$this->payload, '_method' => 'PUT', 'image' => editPhoto()], ['Accept' => 'application/json'])->assertOk()->json('image');
    expect($path)->not->toBe($old);
    Storage::disk('local')->assertMissing($old);
    Storage::disk('local')->assertExists($path);
    $this->putJson('/api/v1/articles/' . $id, [...$this->payload, 'remove_image' => true])->assertOk()->assertJsonPath('image', null);
    Storage::disk('local')->assertMissing($path);
});
it('initializes previously untracked inventory from the edit form', function (int $quantity): void {
    $this->putJson($this->url, [...$this->payload, 'destockable' => true, 'stock_initial' => $quantity])->assertOk()->assertJsonPath('stock', $quantity);
    $this->assertDatabaseHas('mouvements_stock', ['article_id' => $this->article->id, 'nature' => 'initial', 'stock_avant' => null, 'stock_apres' => $quantity]);
})->with([0, 24]);
it('rejects resetting or disabling tracked stock and invalid prices', function (): void {
    $this->article->update(['stock' => 8]);
    $this->putJson($this->url, [...$this->payload, 'destockable' => true, 'stock_initial' => 50])->assertUnprocessable();
    $this->putJson($this->url, [...$this->payload, 'destockable' => false])->assertUnprocessable();
    $this->putJson($this->url, [...$this->payload, 'price' => -1])->assertUnprocessable();
    expect($this->article->fresh()->stock)->toBe(8);
});
it('rolls metadata and photo replacement back if stock initialization fails', function (): void {
    $id  = $this->post('/api/v1/articles', [...$this->payload, 'image' => editPhoto()], ['Accept' => 'application/json'])->assertCreated()->json('id');
    $old = Article::query()->findOrFail($id)->image;
    $this->mock(App\Services\InventoryService::class)->shouldReceive('adjust')->once()->andThrow(new RuntimeException('Inventory unavailable'));
    $this->post('/api/v1/articles/' . $id, [...$this->payload, '_method' => 'PUT', 'name' => 'Erreur', 'image' => editPhoto(), 'destockable' => '1', 'stock_initial' => '24'], ['Accept' => 'application/json'])->assertServerError();
    $this->assertDatabaseHas('articles', ['id' => $id, 'name' => 'Canette', 'image' => $old, 'stock' => null]);
    Storage::disk('local')->assertExists($old);
    expect(Storage::disk('local')->allFiles('articles'))->toHaveCount(1);
});
it('rejects simultaneous replacement and removal of a photo', function (): void {
    $this->post($this->url, [...$this->payload, '_method' => 'PUT', 'image' => editPhoto(), 'remove_image' => '1'], ['Accept' => 'application/json'])->assertUnprocessable();
    expect(Storage::disk('local')->allFiles('articles'))->toBe([]);
});
it('restricts editing to administrators', function (): void {
    Sanctum::actingAs(User::factory()->create(), ['api:access']);
    $this->putJson($this->url, $this->payload)->assertForbidden();
    $this->assertDatabaseHas('articles', ['id' => $this->article->id, 'name' => 'Canette']);
});
