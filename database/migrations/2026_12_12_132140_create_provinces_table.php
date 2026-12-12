<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECKS = [
        'provinces_istat_code_check' => "istat_code ~ '^[0-9]{3}$'",
        'provinces_name_check' => "name <> '' AND name = btrim(name)",
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('provinces', function (Blueprint $table) {
            $table->id();
            $table->char('istat_code', 3);
            $table->text('name');
            $table->timestampsTz(6);

            $table->unique('istat_code', 'provinces_istat_code_unique');
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE provinces ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE IF EXISTS provinces DROP CONSTRAINT IF EXISTS {$name}");
        }

        Schema::dropIfExists('provinces');
    }
};
