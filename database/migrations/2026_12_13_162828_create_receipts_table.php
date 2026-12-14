<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECKS = [
        'receipts_public_id_check' => "public_id ~ '^[0-9a-z]{26}$'",
        'receipts_status_check' => "status IN ('processing','to_review','confirmed','failed')",
        'receipts_failure_check' => "(status = 'failed') = (failure_reason IS NOT NULL) AND (failure_reason IS NULL OR failure_reason IN ('unreadable','extraction_failed'))",
        'receipts_store_name_check' => 'store_name IS NULL OR (store_name = btrim(store_name) AND char_length(store_name) BETWEEN 1 AND 200)',
        'receipts_purchase_date_check' => "purchase_date IS NULL OR purchase_date >= DATE '2000-01-01'",
        'receipts_printed_total_check' => 'printed_total IS NULL OR (printed_total >= 0 AND printed_total < 100000)',
        'receipts_file_path_check' => "file_path IS NULL OR file_path <> ''",
        'receipts_file_mime_type_check' => "file_mime_type IN ('image/jpeg','image/png','image/webp','image/heic','image/heif','application/pdf')",
        'receipts_file_size_check' => 'file_size > 0 AND file_size <= 5242880',
        'receipts_confirmed_check' => "(status = 'confirmed') = (confirmed_at IS NOT NULL)",
    ];

    /**
     * Run the migrations.
     *
     * file_deleted_at ships now (always null in the MVP); its CHECK and the retention index come with the later phase.
     */
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('processing');
            $table->string('failure_reason', 32)->nullable();
            $table->text('store_name')->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('printed_total', 10, 2)->nullable();
            $table->text('file_path')->nullable();
            $table->string('file_mime_type', 64);
            $table->integer('file_size');
            $table->timestampTz('file_deleted_at', 6)->nullable();
            $table->timestampTz('extracted_at', 6)->nullable();
            $table->timestampTz('confirmed_at', 6)->nullable();
            $table->timestampsTz(6);

            $table->unique('public_id', 'receipts_public_id_unique');
            $table->index('user_id', 'receipts_user_id_index');
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE receipts ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE IF EXISTS receipts DROP CONSTRAINT IF EXISTS {$name}");
        }

        Schema::dropIfExists('receipts');
    }
};
