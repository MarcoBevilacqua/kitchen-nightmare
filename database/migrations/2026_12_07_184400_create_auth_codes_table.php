<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECKS = [
        'auth_codes_purpose_check' => "purpose IN ('email_verification','password_reset')",
        'auth_codes_email_normalised_check' => "email = lower(email) AND email !~ '\\s' AND char_length(email) BETWEEN 3 AND 254",
        'auth_codes_code_hash_check' => "code_hash ~ '^[0-9a-f]{64}$'",
        'auth_codes_failed_attempts_check' => 'failed_attempts BETWEEN 0 AND 5',
        'auth_codes_expiry_check' => 'expires_at > sent_at',
        'auth_codes_used_at_check' => 'used_at IS NULL OR used_at >= sent_at',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('auth_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 32);
            $table->string('email', 255);
            $table->char('code_hash', 64);
            $table->smallInteger('failed_attempts')->default(0);
            $table->timestampTz('sent_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('used_at', 6)->nullable();
            $table->timestampsTz(6);

            $table->unique(['user_id', 'purpose'], 'auth_codes_user_id_purpose_unique');
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE auth_codes ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE IF EXISTS auth_codes DROP CONSTRAINT IF EXISTS {$name}");
        }

        Schema::dropIfExists('auth_codes');
    }
};
