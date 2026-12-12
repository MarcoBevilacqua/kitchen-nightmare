<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECKS = [
        'catalog_products_public_id_check' => "public_id ~ '^[0-9a-z]{26}$'",
        'catalog_products_name_check' => "name <> '' AND name = btrim(name)",
        'catalog_products_name_key_check' => "name_key <> '' AND name_key = btrim(name_key)",
        'catalog_products_unit_check' => "unit IN ('kg','l','piece')",
        'catalog_products_category_check' => "category IS NULL OR (category <> '' AND category = btrim(category))",
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('catalog_products', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id');
            $table->text('name');
            $table->text('name_key');
            $table->string('unit', 8);
            $table->text('category')->nullable();
            $table->timestampsTz(6);

            $table->unique('public_id', 'catalog_products_public_id_unique');
            $table->unique(['name_key', 'unit'], 'catalog_products_name_key_unit_unique');
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE catalog_products ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE IF EXISTS catalog_products DROP CONSTRAINT IF EXISTS {$name}");
        }

        Schema::dropIfExists('catalog_products');
    }
};
