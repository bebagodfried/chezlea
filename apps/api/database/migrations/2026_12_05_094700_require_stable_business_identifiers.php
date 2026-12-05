<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'famillies', 'tables', 'articles', 'order_items'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->uuid('uuid')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'famillies', 'tables', 'articles', 'order_items'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->uuid('uuid')->nullable()->change();
            });
        }
    }
};
