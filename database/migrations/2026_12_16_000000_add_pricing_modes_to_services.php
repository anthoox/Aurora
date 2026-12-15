<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->string('pricing_mode')->default('fixed_booking')->after('price');
        });
        Schema::table('service_source', function (Blueprint $table): void {
            $table->string('pricing_mode')->nullable()->after('price');
        });
        Schema::create('service_pricing_tiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('min_participants');
            $table->unsignedInteger('max_participants')->nullable();
            $table->string('type');
            $table->decimal('amount', 10, 4);
            $table->timestamps();
            $table->index(['service_id', 'source_id', 'min_participants'], 'pricing_tiers_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_pricing_tiers');
        Schema::table('service_source', fn (Blueprint $table) => $table->dropColumn('pricing_mode'));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('pricing_mode'));
    }
};
