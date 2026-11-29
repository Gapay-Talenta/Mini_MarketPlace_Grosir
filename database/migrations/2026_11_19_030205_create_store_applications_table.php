<?php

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
        Schema::create('store_applications', function (Blueprint $table): void {
            $table->id();
            $table->string('store_name', 120);
            $table->string('store_slug', 80);
            $table->text('description')->nullable();
            $table->string('pic_name', 120);
            $table->string('pic_email', 255);
            $table->string('pic_phone', 30);
            $table->string('bank_name', 60);
            $table->string('account_holder_name', 120);
            $table->text('account_number_encrypted');
            $table->char('account_last4', 4);
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at', 6)->nullable();
            $table->foreignId('approved_store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->timestamps(6);

            $table->index(['store_slug', 'status']);
            $table->index(['pic_email', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_applications');
    }
};
