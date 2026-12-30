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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('daily_fine_rate')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['category_id', 'active']);
        });

        Schema::create('asset_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->string('inventory_code', 30)->unique();
            $table->uuid('qr_token')->unique();
            $table->enum('condition', ['baik', 'rusak', 'hilang'])->default('baik');
            $table->enum('status', ['tersedia', 'dipinjam', 'nonaktif'])->default('tersedia');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['asset_id', 'status', 'condition']);
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('requested_at');
            $table->date('loan_date')->nullable();
            $table->date('due_date');
            $table->enum('status', [
                'diajukan',
                'dipinjam',
                'sebagian_dikembalikan',
                'dikembalikan',
                'ditolak',
                'dibatalkan',
                'kedaluwarsa',
                'perlu_penyelesaian',
            ])->default('diajukan');
            $table->text('rejection_reason')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_date']);
            $table->index(['borrower_id', 'status']);
        });

        Schema::create('loan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(['loan_id', 'asset_id']);
        });

        Schema::create('loan_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_unit_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['dipinjam', 'menunggu_verifikasi', 'dikembalikan', 'hilang'])->default('dipinjam');
            $table->dateTime('handed_over_at');
            $table->timestamps();

            $table->unique(['loan_item_id', 'asset_unit_id']);
            $table->index(['asset_unit_id', 'status']);
        });

        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->restrictOnDelete();
            $table->foreignId('borrower_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->enum('status', ['menunggu_verifikasi', 'diverifikasi', 'ditolak', 'dibatalkan'])
                ->default('menunggu_verifikasi');
            $table->dateTime('requested_at');
            $table->dateTime('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['loan_id', 'status']);
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('returns')->restrictOnDelete();
            $table->foreignId('loan_unit_id')->constrained()->restrictOnDelete();
            $table->dateTime('borrower_scanned_at');
            $table->dateTime('staff_scanned_at')->nullable();
            $table->enum('returned_condition', ['baik', 'rusak'])->nullable();
            $table->date('actual_return_date')->nullable();
            $table->unsignedInteger('late_days')->nullable();
            $table->unsignedInteger('fine_rate_snapshot')->nullable();
            $table->unsignedInteger('fine_amount')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['return_id', 'loan_unit_id']);
            $table->index('loan_unit_id');
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 50);
            $table->string('entity_type', 50)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->text('description')->nullable();
            $table->dateTime('occurred_at')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('returns');
        Schema::dropIfExists('loan_units');
        Schema::dropIfExists('loan_items');
        Schema::dropIfExists('loans');
        Schema::dropIfExists('asset_units');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('categories');
    }
};
