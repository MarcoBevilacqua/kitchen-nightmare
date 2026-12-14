<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECKS = [
        'receipt_description_links_description_key_check' => "description_key <> '' AND description_key = btrim(description_key)",
        'receipt_description_links_description_check' => "description <> '' AND description = btrim(description) AND char_length(description) <= 200",
    ];

    /**
     * Run the migrations.
     *
     * description_key is computed only in PHP (ReceiptDescriptionLink::key()); no length cap, normalisation can lengthen it.
     */
    public function up(): void
    {
        Schema::create('receipt_description_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('description_key');
            $table->text('description');
            $table->foreignId('catalog_product_id')->constrained()->cascadeOnDelete();
            $table->timestampsTz(6);

            $table->unique(['user_id', 'description_key'], 'receipt_description_links_user_id_description_key_unique');
            $table->index('catalog_product_id', 'receipt_description_links_catalog_product_id_index');
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE receipt_description_links ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE IF EXISTS receipt_description_links DROP CONSTRAINT IF EXISTS {$name}");
        }

        Schema::dropIfExists('receipt_description_links');
    }
};
