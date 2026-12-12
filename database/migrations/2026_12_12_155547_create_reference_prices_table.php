<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECKS = [
        'reference_prices_price_avg_check' => 'price_avg > 0 AND price_avg < 100000',
        'reference_prices_range_check' => '(price_min IS NULL) = (price_max IS NULL) AND (price_min IS NULL OR (price_min > 0 AND price_min <= price_avg AND price_avg <= price_max AND price_max < 100000))',
        'reference_prices_reference_month_check' => 'extract(day FROM reference_month) = 1',
        'reference_prices_source_name_check' => 'source_name = btrim(source_name) AND char_length(source_name) BETWEEN 1 AND 200',
    ];

    /**
     * Run the migrations.
     *
     * MVP: no import_run_id (the import log is phase 2).
     */
    public function up(): void
    {
        Schema::create('reference_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_product_id')->constrained()->restrictOnDelete();
            $table->foreignId('province_id')->constrained()->restrictOnDelete();
            $table->decimal('price_avg', 10, 4);
            $table->decimal('price_min', 10, 4)->nullable();
            $table->decimal('price_max', 10, 4)->nullable();
            $table->date('reference_month');
            $table->text('source_name');
            $table->timestampsTz(6);

            $table->unique(['catalog_product_id', 'province_id'], 'reference_prices_catalog_product_id_province_id_unique');
            $table->index('province_id', 'reference_prices_province_id_index');
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE reference_prices ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE IF EXISTS reference_prices DROP CONSTRAINT IF EXISTS {$name}");
        }

        Schema::dropIfExists('reference_prices');
    }
};
