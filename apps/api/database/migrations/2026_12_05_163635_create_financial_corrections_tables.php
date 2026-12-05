<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annulations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('cle_idempotence')->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('motif');
            $table->boolean('restituer_stock');
            $table->decimal('brut', 14, 2);
            $table->decimal('remise', 14, 2);
            $table->decimal('montant', 14, 2);
            $table->json('details');
            $table->timestamp('annule_le')->index();
            $table->timestamps();
        });
        Schema::create('remboursements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('cle_idempotence')->unique();
            $table->foreignId('paiement_id')->constrained('paiements')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('session_caisse_id')->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('montant', 14, 2);
            $table->string('mode');
            $table->text('motif');
            $table->timestamp('encaisse_le')->index();
            $table->timestamps();
        });
        Schema::create('decaissements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('cle_idempotence')->unique();
            $table->foreignId('session_caisse_id')->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('montant', 14, 2);
            $table->string('categorie');
            $table->string('reference')->nullable();
            $table->text('motif');
            $table->timestamp('survenu_le')->index();
            $table->timestamps();
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->foreignId('annulation_id')->nullable()->constrained('annulations')->restrictOnDelete();
            $table->timestamp('annule_le')->nullable();
        });
        Schema::table('paiements', function (Blueprint $table): void {
            $table->foreignId('paiement_origine_id')->nullable()->constrained('paiements')->restrictOnDelete();
            $table->foreignId('remboursement_id')->nullable()->unique()->constrained('remboursements')->restrictOnDelete();
        });
        Schema::table('sessions_caisse', function (Blueprint $table): void {
            $table->decimal('montant_attendu', 14, 2)->nullable();
            $table->json('bilan_cloture')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sessions_caisse', function (Blueprint $table): void {
            $table->dropColumn(['montant_attendu', 'bilan_cloture']);
        });
        Schema::table('paiements', function (Blueprint $table): void {
            $table->dropUnique(['remboursement_id']);
            $table->dropConstrainedForeignId('remboursement_id');
            $table->dropConstrainedForeignId('paiement_origine_id');
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('annulation_id');
            $table->dropColumn('annule_le');
        });
        Schema::dropIfExists('decaissements');
        Schema::dropIfExists('remboursements');
        Schema::dropIfExists('annulations');
    }
};
