<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sanctum's polymorphic tokenable cannot have a foreign key, so a trigger guarantees that no
 * personal access token outlives its user (spec 000 AC-39). The morph class is embedded in a
 * dollar-quoted constant, which needs no backslash escaping whatever standard_conforming_strings is.
 * If a morph map is added later, update the trigger in a new migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        $morphClass = (new User)->getMorphClass();

        // The only interpolated value is the model's own morph class, never user input.
        // @phpstan-ignore argument.type
        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION delete_user_personal_access_tokens() RETURNS trigger AS \$fn\$
            BEGIN
                DELETE FROM personal_access_tokens
                WHERE tokenable_type = \$mc\${$morphClass}\$mc\$ AND tokenable_id = OLD.id;
                RETURN OLD;
            END;
            \$fn\$ LANGUAGE plpgsql
            SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS users_delete_tokens ON users');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER users_delete_tokens
            AFTER DELETE ON users
            FOR EACH ROW EXECUTE FUNCTION delete_user_personal_access_tokens()
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS users_delete_tokens ON users');
        DB::unprepared('DROP FUNCTION IF EXISTS delete_user_personal_access_tokens()');
    }
};
