<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $legacy = DB::table('settings')->where('key', 'cash_mode_mobile_money')->value('value') ?? 'true';
        foreach (['tmoney', 'flooz'] as $mode) {
            DB::table('settings')->insertOrIgnore([
                'key'        => 'cash_mode_' . $mode, 'value' => $legacy, 'type' => 'boolean', 'group' => 'caisse',
                'label'      => $mode, 'description' => 'Configuration depuis la page Caisse.', 'is_readonly' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Preserve the configured policy and all historical payment modes.
    }
};
