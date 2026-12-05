<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions_caisse', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('date_operationnelle');
            $table->timestamp('ouverte_le');
            $table->timestamp('cloturee_le')->nullable();
            $table->decimal('fond_initial', 14, 2)->default(0);
            $table->decimal('montant_compte', 14, 2)->nullable();
            $table->decimal('ecart', 14, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('encaissements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('cle_idempotence')->unique();
            $table->foreignId('session_caisse_id')->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('montant', 14, 2);
            $table->decimal('remise', 14, 2)->default(0);
            $table->string('mode')->default('especes');
            $table->json('order_ids');
            $table->json('details');
            $table->timestamp('encaisse_le');
            $table->timestamps();
        });

        Schema::create('paiements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('session_caisse_id')->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('encaissement_id')->nullable()->constrained('encaissements')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('montant', 14, 2);
            $table->string('mode')->default('especes');
            $table->string('nature')->default('encaissement');
            $table->timestamp('encaisse_le');
            $table->timestamps();
        });

        Schema::create('mouvements_stock', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('article_id')->constrained('articles')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->string('nature');
            $table->decimal('quantite', 14, 3);
            $table->decimal('stock_avant', 14, 3)->nullable();
            $table->decimal('stock_apres', 14, 3)->nullable();
            $table->string('motif')->nullable();
            $table->timestamp('survenu_le');
            $table->timestamps();
        });

        Schema::create('evenements_audit', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('objet_type');
            $table->string('objet_uuid')->nullable();
            $table->json('avant')->nullable();
            $table->json('apres')->nullable();
            $table->string('motif')->nullable();
            $table->timestamp('survenu_le');
            $table->timestamps();
        });

        Schema::create('evenements_synchronisation', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('sequence')->unique()->nullable();
            $table->string('type');
            $table->string('objet_type');
            $table->string('objet_uuid');
            $table->json('payload');
            $table->string('statut')->default('en_attente');
            $table->unsignedInteger('tentatives')->default(0);
            $table->timestamp('prochaine_tentative_le')->nullable();
            $table->timestamp('confirme_le')->nullable();
            $table->text('erreur')->nullable();
            $table->timestamps();
        });

        Schema::create('impressions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('encaissement_id')->nullable()->constrained('encaissements')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type'); // bon_cuisine, ticket_client, reglement_client, reglement_caisse, reglement_cuisine
            $table->foreignId('impression_origine_id')->nullable()->constrained('impressions')->nullOnDelete();
            $table->string('statut')->default('pdf_genere');
            $table->unsignedInteger('tentatives')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impressions');
        Schema::dropIfExists('evenements_synchronisation');
        Schema::dropIfExists('evenements_audit');
        Schema::dropIfExists('mouvements_stock');
        Schema::dropIfExists('paiements');
        Schema::dropIfExists('encaissements');
        Schema::dropIfExists('sessions_caisse');
    }
};
