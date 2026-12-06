<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_sources', function (Blueprint $table): void {
            $table->uuid('source_uuid')->primary();
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->timestamp('last_received_at')->nullable();
        });
        Schema::create('sync_received_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('source_uuid')->constrained('sync_sources', 'source_uuid');
            $table->uuid('event_uuid');
            $table->unsignedBigInteger('sequence');
            $table->char('sha256', 64);
            $table->json('envelope');
            $table->timestamp('received_at');
            $table->unique(['source_uuid', 'event_uuid']);
            $table->unique(['source_uuid', 'sequence']);
        });
        Schema::create('sync_objects', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('source_uuid')->constrained('sync_sources', 'source_uuid');
            $table->string('object_type', 64);
            $table->uuid('object_uuid');
            $table->unsignedBigInteger('sequence');
            $table->json('data');
            $table->timestamp('occurred_at');
            $table->timestamp('received_at');
            $table->unique(['source_uuid', 'object_type', 'object_uuid']);
        });
        Schema::table('evenements_synchronisation', function (Blueprint $table): void {
            $table->index(['confirme_le', 'sequence'], 'sync_pending_sequence');
        });
    }

    public function down(): void
    {
        Schema::table('evenements_synchronisation', function (Blueprint $table): void {
            $table->dropIndex('sync_pending_sequence');
        });
        Schema::dropIfExists('sync_objects');
        Schema::dropIfExists('sync_received_events');
        Schema::dropIfExists('sync_sources');
    }
};
