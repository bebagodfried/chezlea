<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('famillies_and_tables', function (Blueprint $table) {
            foreach (['famillies', 'tables'] as $name) {
                Schema::table($name, function (Blueprint $table): void {
                    $table->boolean('active')->default(true)->index();
                });
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('famillies_and_tables', function (Blueprint $table) {
            foreach (['famillies', 'tables'] as $name) {
                Schema::table($name, function (Blueprint $table): void {
                    $table->dropIndex(['active']);
                    $table->dropColumn('active');
                });
            }
        });
    }
};
