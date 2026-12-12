<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECKS = [
        'price_overrides_price_check' => 'price > 0 AND price < 100000',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('price_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_product_id')->constrained()->restrictOnDelete();
            $table->decimal('price', 10, 4);
            $table->timestampsTz(6);

            $table->unique(['user_id', 'catalog_product_id'], 'price_overrides_user_id_catalog_product_id_unique');
            $table->index('catalog_product_id', 'price_overrides_catalog_product_id_index');
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE price_overrides ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE IF EXISTS price_overrides DROP CONSTRAINT IF EXISTS {$name}");
        }

        Schema::dropIfExists('price_overrides');
    }
};
