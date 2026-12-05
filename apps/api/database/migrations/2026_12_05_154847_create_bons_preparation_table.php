<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bons_preparation', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->uuid('cle_idempotence')->nullable()->unique();
            $table->string('empreinte_requete', 64)->nullable();
            $table->text('commentaire')->nullable();
            $table->string('status')->default('pending')->index();
            $table->timestamp('emise_le')->nullable();
            $table->timestamp('preparee_le')->nullable();
            $table->timestamp('prete_le')->nullable();
            $table->timestamp('servie_le')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'numero']);
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->foreignId('bon_preparation_id')->nullable()->constrained('bons_preparation')->restrictOnDelete();
            $table->string('designation')->nullable();
            $table->text('commentaire')->nullable();
        });
        Schema::table('impressions', function (Blueprint $table): void {
            $table->foreignId('bon_preparation_id')->nullable()->constrained('bons_preparation')->restrictOnDelete();
            $table->uuid('cle_idempotence')->nullable();
            $table->unique(['cle_idempotence', 'type']);
        });
    }

    public function down(): void
    {
        Schema::table('impressions', function (Blueprint $table): void {
            $table->dropUnique(['cle_idempotence', 'type']);
            $table->dropConstrainedForeignId('bon_preparation_id');
            $table->dropColumn('cle_idempotence');
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('bon_preparation_id');
            $table->dropColumn(['designation', 'commentaire']);
        });
        Schema::dropIfExists('bons_preparation');
    }
};
