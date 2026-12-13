<?php

declare(strict_types=1);

namespace App\Services;

use App\Interfaces\SettingsServiceInterface;
use App\Models\EvenementAudit;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CashPolicyService
{
    public function __construct(private SettingsServiceInterface $settings) {}

    public static function current(): array
    {
        return ['modes' => config('cash.modes'), 'partial_payments' => (bool) config('cash.partial_payments', true), 'discounts' => (bool) config('cash.discounts', true)];
    }

    /** @return list<string> */
    public static function enabledModes(): array
    {
        return array_keys(array_filter(array_intersect_key(config('cash.modes', []), \App\Support\PaymentMode::LABELS)));
    }

    public function update(User $actor, array $data): array
    {
        throw_unless($actor->hasRole('admin') && ! $actor->hasRole('superviseur'), \Illuminate\Auth\Access\AuthorizationException::class);
        Gate::forUser($actor)->authorize('cash.configure');
        DB::transaction(function () use ($actor, $data): void {
            $before = self::current();
            foreach ($data['modes'] as $mode => $enabled) {
                Setting::query()->where('key', 'cash_mode_' . $mode)->update(['value' => $enabled ? 'true' : 'false']);
            }
            foreach (['partial_payments', 'discounts'] as $key) {
                Setting::query()->where('key', 'cash_' . $key)->update(['value' => $data[$key] ? 'true' : 'false']);
            }
            $audit = EvenementAudit::query()->create(['user_id' => $actor->id, 'action' => 'caisse.configuration', 'objet_type' => 'cash_policy', 'avant' => $before, 'apres' => $data, 'survenu_le' => now()]);
            SyncOutbox::record('cash.policy.updated', $audit, [], (int) $actor->id);
        });
        $this->settings->flush();
        $this->settings->applyToConfig();

        return self::current();
    }
}
