<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            [
                'key'         => 'otp_ttl',
                'value'       => config('otp.ttl_seconds', 300),
                'type'        => 'integer',
                'group'       => 'otp',
                'label'       => 'OTP TTL',
                'description' => 'OTP expiry in seconds.',
            ],
            [
                'key'         => 'otp_allowed_attempts',
                'value'       => config('otp.allowed_attempts', 5),
                'type'        => 'integer',
                'group'       => 'otp',
                'label'       => 'Max OTP Attempts',
                'description' => 'Max failed OTP attempts before the code is revoked.',
            ],
            [
                'key'         => 'otp_warning_attempts',
                'value'       => config('otp.warning_attempts', 3),
                'type'        => 'integer',
                'group'       => 'otp',
                'label'       => 'OTP Warning Threshold',
                'description' => 'Remaining attempts count at which a warning is shown.',
            ],
            [
                'key'         => 'token_access_ttl',
                'value'       => config('sanctum.ttl_access', 120),
                'type'        => 'integer',
                'group'       => 'token',
                'label'       => 'Access Token TTL',
                'description' => 'Access token expiry in minutes.',
            ],
            [
                'key'         => 'token_refresh_ttl',
                'value'       => config('sanctum.ttl_refresh', 10080),
                'type'        => 'integer',
                'group'       => 'token',
                'label'       => 'Refresh Token TTL',
                'description' => 'Refresh token expiry in minutes.',
            ],
            [
                'key'         => 'app_name',
                'value'       => config('app.name', 'Gravel API'),
                'type'        => 'string',
                'group'       => 'app',
                'label'       => 'App Name',
                'description' => 'Application display name.',
            ],
            [
                'key'         => 'app_env',
                'value'       => config('app.env', 'production'),
                'type'        => 'string',
                'group'       => 'app',
                'label'       => 'App Environment',
                'description' => 'Application environment (local, staging, production).',
                'is_readonly' => true,
            ],
            [
                'key'         => 'app_debug',
                'value'       => config('app.debug') ? 'true' : 'false',
                'type'        => 'boolean',
                'group'       => 'app',
                'label'       => 'Debug Mode',
                'description' => 'Enable application debug mode. Disable in production.',
            ],
        ];

        foreach ($defaults as $setting) {
            Setting::firstOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
