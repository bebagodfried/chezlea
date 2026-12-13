<?php

declare(strict_types=1);

use App\Models\Setting;
use App\Models\User;
use App\Services\CashPolicyService;
use App\Support\PaymentMode;
use Laravel\Sanctum\Sanctum;

it('exposes four distinct settlement modes and saves their individual policy', function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Sanctum::actingAs($admin, ['api:access']);
    expect(CashPolicyService::enabledModes())->toBe(['especes', 'tmoney', 'flooz', 'carte']);
    $policy = ['modes' => ['especes' => true, 'tmoney' => false, 'flooz' => true, 'carte' => false], 'partial_payments' => true, 'discounts' => true];
    $this->postJson('/api/v1/caisse/policy', $policy)->assertOk()->assertJsonPath('modes.tmoney', false)->assertJsonPath('modes.flooz', true);
    expect(Setting::query()->where('key', 'cash_mode_tmoney')->value('value'))->toBe('false');
    expect(PaymentMode::label('mobile_money'))->toBe('Mobile Money (ancien)');
    expect(PaymentMode::label('autre'))->toBe('Autre (ancien)');
    $this->postJson('/api/v1/caisse/policy', [...$policy, 'modes' => [...$policy['modes'], 'autre' => true]])->assertUnprocessable();
});

it('inherits the disabled legacy mobile policy without overwriting new mode choices', function (): void {
    Illuminate\Support\Facades\DB::table('settings')->where('key', 'cash_mode_mobile_money')->update(['value' => 'false']);
    Illuminate\Support\Facades\DB::table('settings')->whereIn('key', ['cash_mode_tmoney', 'cash_mode_flooz'])->delete();
    $migration = require database_path('migrations/2026_12_10_132116_add_togolese_payment_modes_to_cash_settings.php');
    $migration->up();
    expect(Setting::query()->where('key', 'cash_mode_tmoney')->value('value'))->toBe('false');
    Illuminate\Support\Facades\DB::table('settings')->where('key', 'cash_mode_flooz')->update(['value' => 'true']);
    $migration->up();
    expect(Setting::query()->where('key', 'cash_mode_flooz')->value('value'))->toBe('true');
});
