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
        Schema::table('evenements_audit', function (Blueprint $table) {
            $table->index(['survenu_le', 'id']);
            $table->index(['action', 'survenu_le']);
            $table->index(['user_id', 'survenu_le']);
            $table->index('objet_uuid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('evenements_audit', function (Blueprint $table) {
            $table->dropIndex(['survenu_le', 'id']);
            $table->dropIndex(['action', 'survenu_le']);
            $table->dropIndex(['user_id', 'survenu_le']);
            $table->dropIndex(['objet_uuid']);
        });
    }
};
