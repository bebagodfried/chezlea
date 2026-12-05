<?php

declare(strict_types=1);

use App\Models\EvenementAudit;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->admin = User::factory()->create(['username' => 'audit-admin']);
    $this->admin->assignRole('admin');
    Sanctum::actingAs($this->admin, ['api:access']);
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-05 12:00:00'));
});

function auditEvent(?int $actor, string $action = 'article.modifie', string $at = '2026-12-05 10:00:00', ?string $objectUuid = null): EvenementAudit
{
    return EvenementAudit::query()->create(['user_id' => $actor, 'action' => $action, 'objet_type' => 'article', 'objet_uuid' => $objectUuid ?? (string) Str::uuid(), 'avant' => ['price' => 500], 'apres' => ['price' => 750], 'motif' => 'Correction du tarif', 'survenu_le' => $at]);
}

it('exposes dated immutable business events and safe actor identities', function (): void {
    $event    = auditEvent($this->admin->id);
    $response = $this->getJson('/api/v1/audit')->assertOk()->assertJsonPath('events.total', 1)->assertJsonPath('events.data.0.uuid', $event->uuid)
        ->assertJsonPath('events.data.0.actor', 'audit-admin')->assertJsonPath('events.data.0.before.price', 500)->assertJsonPath('events.data.0.after.price', 750)
        ->assertJsonPath('events.data.0.reason', 'Correction du tarif')->assertJsonPath('filters.start_date', '2026-11-06')->assertJsonPath('filters.end_date', '2026-12-05');
    expect(json_encode($response->json(), JSON_THROW_ON_ERROR))->not->toContain($this->admin->email, 'password', 'remember_token');
    $this->assertDatabaseCount('evenements_audit', 1);
    $this->putJson('/api/v1/audit/' . $event->id, ['motif' => 'Modifié'])->assertNotFound();
    $this->deleteJson('/api/v1/audit/' . $event->id)->assertNotFound();
    expect($event->fresh()->motif)->toBe('Correction du tarif');
});

it('combines author action object and inclusive date filters', function (): void {
    $other = User::factory()->create();
    $uuid  = (string) Str::uuid();
    auditEvent($this->admin->id, 'article.modifie', '2026-12-01 00:00:00', $uuid);
    auditEvent($this->admin->id, 'article.modifie', '2026-12-02 23:59:59', $uuid);
    auditEvent($this->admin->id, 'article.modifie', '2026-12-03 00:00:00', $uuid);
    auditEvent($other->id, 'article.modifie', '2026-12-01 12:00:00', $uuid);
    auditEvent($this->admin->id, 'stock.ajuste', '2026-12-01 12:00:00', $uuid);
    auditEvent($this->admin->id, 'article.modifie', '2026-12-01 12:00:00');
    $this->getJson('/api/v1/audit?' . http_build_query(['start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'actor_id' => $this->admin->id, 'action' => 'article.modifie', 'object_uuid' => $uuid]))->assertOk()->assertJsonPath('events.total', 2)->assertJsonCount(2, 'events.data');
    $this->getJson('/api/v1/audit?action=unknown')->assertOk()->assertJsonPath('events.total', 0);
});

it('paginates with stable ordering and retains authors after soft deletion', function (): void {
    $old   = User::factory()->create(['username' => 'ancien-serveur']);
    $first = auditEvent($old->id);
    $old->delete();
    for ($i = 0; $i < 26; $i++) {
        $last = auditEvent($this->admin->id);
    }
    $this->getJson('/api/v1/audit')->assertOk()->assertJsonPath('events.total', 27)->assertJsonPath('events.last_page', 2)->assertJsonCount(25, 'events.data')->assertJsonPath('events.data.0.uuid', $last->uuid);
    $this->getJson('/api/v1/audit?page=2')->assertOk()->assertJsonCount(2, 'events.data')->assertJsonPath('events.data.1.uuid', $first->uuid)->assertJsonPath('events.data.1.actor', 'ancien-serveur');
    $this->getJson('/api/v1/audit?actor_id=' . $old->id)->assertOk()->assertJsonPath('events.total', 1);
});

it('validates audit filters', function (string $query): void {
    $this->getJson('/api/v1/audit?' . $query)->assertUnprocessable();
})->with(['start_date=invalid', 'start_date=2026-12-01', 'start_date=2026-12-05&end_date=2026-12-01', 'start_date=2025-01-01&end_date=2026-12-05', 'actor_id=999999', 'page=0', 'object_uuid=123', 'action[]=invalid']);

it('restricts audit access to administrators', function (string $role): void {
    Spatie\Permission\Models\Role::findOrCreate($role, 'web');
    $user = User::factory()->create();
    $user->assignRole($role);
    if ($role === 'caissier') {
        app(App\Services\CaisseService::class)->ouvrir($user->id, '0.00', now()->toDateString());
    }
    Sanctum::actingAs($user, ['api:access']);
    $this->getJson('/api/v1/audit')->assertForbidden();
})->with(['user', 'serveur', 'caissier', 'cuisine', 'superviseur']);

it('rejects unauthenticated and refresh-only access', function (): void {
    Sanctum::actingAs($this->admin, ['api:refresh']);
    $this->getJson('/api/v1/audit')->assertForbidden();
    Illuminate\Support\Facades\Auth::forgetGuards();
    $this->getJson('/api/v1/audit')->assertUnauthorized();
});
