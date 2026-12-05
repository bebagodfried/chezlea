<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['cash_mode_especes', 'cash_mode_mobile_money', 'cash_mode_carte', 'cash_mode_autre', 'cash_partial_payments', 'cash_discounts'] as $key) {
            DB::table('settings')->insertOrIgnore([
                'key'         => $key, 'value' => 'true', 'type' => 'boolean', 'group' => 'caisse', 'label' => $key,
                'description' => 'Configuration depuis la page Caisse.', 'is_readonly' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Conserver la configuration choisie par le gestionnaire.
    }
};
