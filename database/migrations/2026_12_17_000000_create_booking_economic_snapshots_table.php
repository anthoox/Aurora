<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('booking_economic_snapshots', function (Blueprint $table): void {
        $table->id(); $table->foreignId('booking_id')->constrained()->cascadeOnDelete(); $table->boolean('is_current')->default(true); $table->unsignedBigInteger('current_booking_key')->nullable(); $table->string('currency', 3)->default('EUR');
        $table->unsignedInteger('participants_count'); $table->decimal('base_amount', 12, 2)->nullable(); $table->string('pricing_mode')->nullable(); $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
        $table->json('tier_snapshot')->nullable(); $table->decimal('standard_amount', 12, 2)->nullable(); $table->decimal('catalog_amount', 12, 2)->nullable();
        $table->decimal('custom_amount', 12, 2)->nullable(); $table->string('discount_type')->nullable(); $table->decimal('discount_value', 12, 4)->nullable(); $table->decimal('discount_amount', 12, 2)->nullable(); $table->decimal('final_amount', 12, 2)->nullable();
        $table->foreignId('modified_by')->nullable()->constrained('users')->nullOnDelete(); $table->text('modification_reason')->nullable(); $table->timestamp('calculated_at')->nullable(); $table->timestamps(); $table->index(['booking_id', 'is_current']); $table->unique('current_booking_key', 'booking_economic_one_current');
    }); }
    public function down(): void { Schema::dropIfExists('booking_economic_snapshots'); }
};
