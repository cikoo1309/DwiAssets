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
        Schema::create('transaction_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('return_id')->nullable()->unique()->constrained('returns')->cascadeOnDelete();
            $table->char('qr_token_hash', 64)->nullable()->unique();
            $table->text('qr_token')->nullable();
            $table->char('alternative_code_hash', 64)->nullable()->unique();
            $table->text('alternative_code')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_confirmations');
    }
};
