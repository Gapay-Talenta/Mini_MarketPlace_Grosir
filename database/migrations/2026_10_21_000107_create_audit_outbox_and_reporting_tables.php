<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Domain E — Jejak audit tindakan admin (append-only).
 * Sumber: docs/schema.dbml & docs/draft_rincian_project_laravel.md
 */
return new class extends Migration
{
    public function up(): void
    {
        // Audit Logs (Log append-only jejak keputusan dan aksi admin)
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 60); // verify_bank_account|upsert_commission_rate|upsert_shipping_rate|store_status_change|...
            $table->string('subject_type', 60); // polymorphic class name
            $table->unsignedBigInteger('subject_id');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestampTz('created_at', 6);

            $table->index(['subject_type', 'subject_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
