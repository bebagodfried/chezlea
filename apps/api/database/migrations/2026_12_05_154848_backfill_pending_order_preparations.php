<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->insertOrIgnore(['name' => 'cuisine', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('orders')->where('status', 'pending')->orderBy('id')->chunkById(200, function (Collection $orders): void {
            foreach ($orders as $order) {
                if (DB::table('bons_preparation')->where('order_id', $order->id)->exists()) {
                    continue;
                }
                $id = DB::table('bons_preparation')->insertGetId([
                    'uuid'       => (string) Str::uuid(), 'order_id' => $order->id, 'user_id' => $order->server_id,
                    'numero'     => 1, 'status' => 'pending', 'commentaire' => $order->commentaire,
                    'created_at' => $order->created_at, 'updated_at' => $order->updated_at,
                ]);
                DB::table('order_items')->where('order_id', $order->id)->whereNull('bon_preparation_id')->update(['bon_preparation_id' => $id]);
            }
        });
    }

    public function down(): void
    {
        // Conserver les bons attribués et les habilitations existantes.
    }
};
