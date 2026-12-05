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
        foreach (['users', 'famillies', 'tables', 'articles', 'order_items'] as $name) {
            DB::table($name)->whereNull('uuid')->orderBy('id')->chunkById(500, function (Collection $rows) use ($name): void {
                foreach ($rows as $row) {
                    DB::table($name)->where('id', $row->id)->whereNull('uuid')->update(['uuid' => (string) Str::uuid()]);
                }
            });
        }
        DB::table('settings')->insertOrIgnore([
            'key'         => 'sync_source_uuid', 'value' => (string) Str::uuid(), 'type' => 'string',
            'group'       => 'synchronisation', 'label' => 'Identifiant de cette installation',
            'is_readonly' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Ne pas effacer des identifiants durables déjà attribués.
    }
};
