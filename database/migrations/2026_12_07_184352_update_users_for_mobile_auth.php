<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 000 (mobile auth): stores emails normalised, converts timestamps to timestamptz and
 * records the accepted terms.
 *
 * The terms backfill records consent that was never given. It exists only so that development
 * rows satisfy NOT NULL (production has no users yet).
 */
return new class extends Migration
{
    private const TIMESTAMP_COLUMNS = ['email_verified_at', 'created_at', 'updated_at', 'two_factor_confirmed_at'];

    private const EMAIL_CHECK = "email = lower(email) AND email !~ '\\s' AND char_length(email) BETWEEN 3 AND 254";

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement('UPDATE users SET email = lower(btrim(email)) WHERE email <> lower(btrim(email))');

        $invalid = DB::table('users')->whereRaw('NOT ('.self::EMAIL_CHECK.')')->pluck('id');
        if ($invalid->isNotEmpty()) {
            $ids = $invalid->implode(', ');
            throw new RuntimeException("Cannot add users_email_normalised_check: users with invalid emails: {$ids}.");
        }

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_normalised_check CHECK ('.self::EMAIL_CHECK.')');

        foreach (self::TIMESTAMP_COLUMNS as $column) {
            if (Schema::hasColumn('users', $column)) {
                DB::statement("ALTER TABLE users ALTER COLUMN {$column} TYPE timestamptz USING {$column} AT TIME ZONE 'UTC'");
            }
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('terms_version', 32)->nullable();
            $table->timestampTz('terms_accepted_at', 6)->nullable();
        });

        DB::statement("UPDATE users SET terms_version = 'pre-launch', terms_accepted_at = created_at");
        DB::statement('ALTER TABLE users ALTER COLUMN terms_version SET NOT NULL');
        DB::statement('ALTER TABLE users ALTER COLUMN terms_accepted_at SET NOT NULL');
    }

    /**
     * Reverse the migrations.
     *
     * The email normalisation (lowercase, trimmed) cannot be reversed.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_email_normalised_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['terms_version', 'terms_accepted_at']);
        });

        foreach (self::TIMESTAMP_COLUMNS as $column) {
            if (Schema::hasColumn('users', $column)) {
                DB::statement("ALTER TABLE users ALTER COLUMN {$column} TYPE timestamp USING {$column} AT TIME ZONE 'UTC'");
            }
        }
    }
};
