<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECKS = [
        'receipt_lines_public_id_check' => "public_id ~ '^[0-9a-z]{26}$'",
        'receipt_lines_position_check' => 'position >= 1',
        'receipt_lines_kind_check' => "kind IN ('item','unrecognised')",
        'receipt_lines_void_check' => "kind = 'unrecognised' OR NOT is_void_or_return",
        'receipt_lines_raw_text_check' => 'char_length(raw_text) <= 500',
        'receipt_lines_description_check' => 'char_length(description) <= 200',
        'receipt_lines_quantity_check' => 'quantity IS NULL OR (quantity >= 0 AND quantity < 1000000)',
        'receipt_lines_unit_check' => "unit IS NULL OR unit IN ('kg','l','piece')",
        'receipt_lines_quantity_unit_check' => '(quantity IS NULL) = (unit IS NULL)',
        'receipt_lines_quantity_source_check' => "quantity_source IN ('explicit','estimated','user_entered','unknown') AND ((quantity_source = 'unknown') = (quantity IS NULL))",
        'receipt_lines_pack_check' => '(pack_count IS NULL) = (pack_size IS NULL) AND (pack_size IS NULL) = (pack_size_unit IS NULL) AND (pack_count IS NULL OR (pack_count BETWEEN 1 AND 1000 AND pack_size > 0))',
        'receipt_lines_pack_size_unit_check' => "pack_size_unit IS NULL OR pack_size_unit IN ('g','hg','kg','ml','cl','l')",
        'receipt_lines_unit_price_check' => 'unit_price IS NULL OR (unit_price >= 0 AND unit_price < 100000)',
        'receipt_lines_line_price_check' => 'line_price IS NULL OR (line_price >= 0 AND line_price < 100000)',
        'receipt_lines_discount_check' => 'discount >= 0 AND discount < 100000',
        'receipt_lines_unrecognised_check' => "kind = 'item' OR (catalog_product_id IS NULL AND quantity IS NULL AND pack_count IS NULL AND unit_price IS NULL AND discount = 0)",
    ];

    /**
     * Run the migrations.
     *
     * net_price is generated and explicitly STORED (PostgreSQL 18 defaults to VIRTUAL); NULL when line_price
     * is NULL, because GREATEST ignores NULL arguments and would otherwise hide a missing price as 0.
     */
    public function up(): void
    {
        Schema::create('receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id');
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->integer('position');
            $table->string('kind', 16);
            $table->boolean('is_void_or_return')->default(false);
            $table->text('raw_text')->default('');
            $table->text('description')->default('');
            $table->decimal('quantity', 12, 3)->nullable();
            $table->string('unit', 8)->nullable();
            $table->string('quantity_source', 16)->default('unknown');
            $table->integer('pack_count')->nullable();
            $table->decimal('pack_size', 10, 3)->nullable();
            $table->string('pack_size_unit', 4)->nullable();
            $table->decimal('unit_price', 10, 4)->nullable();
            $table->decimal('line_price', 10, 2)->nullable();
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('net_price', 10, 2)->nullable()->storedAs(
                'CASE WHEN line_price IS NULL THEN NULL ELSE GREATEST(line_price - discount, 0) END',
            );
            $table->foreignId('catalog_product_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampsTz(6);

            $table->unique('public_id', 'receipt_lines_public_id_unique');
            $table->unique(['receipt_id', 'position'], 'receipt_lines_receipt_id_position_unique')
                ->deferrable()
                ->initiallyImmediate();
            $table->index('catalog_product_id', 'receipt_lines_catalog_product_id_index');
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE receipt_lines ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE IF EXISTS receipt_lines DROP CONSTRAINT IF EXISTS {$name}");
        }

        Schema::dropIfExists('receipt_lines');
    }
};
