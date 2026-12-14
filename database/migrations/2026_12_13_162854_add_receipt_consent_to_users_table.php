<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('receipt_consent_provider')->nullable();
            $table->timestampTz('receipt_consent_at', 6)->nullable();
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_receipt_consent_check CHECK ((receipt_consent_provider IS NULL) = (receipt_consent_at IS NULL))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_receipt_consent_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['receipt_consent_provider', 'receipt_consent_at']);
        });
    }
};
