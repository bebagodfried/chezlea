<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('encaissements', function (Blueprint $table): void {
            $table->decimal('montant_recu', 14, 2)->nullable();
            $table->decimal('monnaie_rendue', 14, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('encaissements', function (Blueprint $table): void {
            $table->dropColumn(['montant_recu', 'monnaie_rendue']);
        });
    }
};
