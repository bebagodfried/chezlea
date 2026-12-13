<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_configurations', function (Blueprint $table): void {
            $table->id();
            $table->string('mode')->default('browser');
            $table->json('printers');
            $table->timestamps();
        });
        DB::table('print_configurations')->insert(['id' => 1, 'mode' => 'browser', 'printers' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('network_print_jobs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('source_key')->unique();
            $table->string('document_type');
            $table->string('destination');
            $table->json('endpoint');
            $table->text('content');
            $table->json('document_guard');
            $table->string('status')->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('error', 1000)->nullable();
            $table->foreignId('original_id')->nullable()->constrained('network_print_jobs')->restrictOnDelete();
            $table->string('motif', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_print_jobs');
        Schema::dropIfExists('print_configurations');
    }
};
