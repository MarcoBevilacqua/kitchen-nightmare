<?php

namespace Tests\Feature\Database;

use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spec 000 plan section 2: named CHECK constraints, unique key, cascade and column types.
 *
 * Bad rows are inserted with the query builder on purpose: the model mutator and factories
 * would otherwise normalise them. A failed statement aborts the PostgreSQL transaction that
 * RefreshDatabase wraps the test in, so each test provokes at most one violation.
 */
class AuthSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function userRow(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Mario Rossi',
            'email' => 'mario@example.it',
            'password' => 'x',
            'terms_version' => 'test',
            'terms_accepted_at' => '2026-12-07 10:00:00+00',
            'created_at' => '2026-12-07 10:00:00+00',
            'updated_at' => '2026-12-07 10:00:00+00',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function codeRow(int $userId, array $overrides = []): array
    {
        return array_merge([
            'user_id' => $userId,
            'purpose' => 'email_verification',
            'email' => 'mario@example.it',
            'code_hash' => str_repeat('a', 64),
            'failed_attempts' => 0,
            'sent_at' => '2026-12-07 10:00:00+00',
            'expires_at' => '2026-12-07 10:15:00+00',
            'used_at' => null,
            'created_at' => '2026-12-07 10:00:00+00',
            'updated_at' => '2026-12-07 10:00:00+00',
        ], $overrides);
    }

    private function assertViolates(string $constraint, callable $insert): void
    {
        try {
            $insert();
        } catch (QueryException $e) {
            $this->assertStringContainsString($constraint, $e->getMessage());

            return;
        }

        $this->fail("Expected the insert to violate {$constraint}.");
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badEmails(): array
    {
        return [
            'uppercase' => ['Mario@Example.IT'],
            'inner whitespace' => ['ma rio@example.it'],
            'leading space' => [' mario@example.it'],
            'trailing newline' => ["mario@example.it\n"],
            'too short' => ['a@'],
            'too long' => [str_repeat('a', 243).'@example.com'],
        ];
    }

    #[DataProvider('badEmails')]
    public function test_ac5_users_email_normalised_check_rejects_bad_email(string $email): void
    {
        $this->assertViolates('users_email_normalised_check', fn () => DB::table('users')->insert($this->userRow(['email' => $email])));
    }

    public function test_ac5_users_email_normalised_check_accepts_a_normalised_email(): void
    {
        DB::table('users')->insert($this->userRow());

        $this->assertDatabaseHas('users', ['email' => 'mario@example.it']);
    }

    public function test_ac4_users_terms_version_is_not_null(): void
    {
        $this->assertViolates('null value in column "terms_version"', fn () => DB::table('users')->insert($this->userRow(['terms_version' => null])));
    }

    public function test_ac4_users_terms_accepted_at_is_not_null(): void
    {
        $this->assertViolates('null value in column "terms_accepted_at"', fn () => DB::table('users')->insert($this->userRow(['terms_accepted_at' => null])));
    }

    public function test_ac4_terms_columns_are_not_null_and_correctly_typed(): void
    {
        $columns = DB::table('information_schema.columns')
            ->where('table_name', 'users')
            ->whereIn('column_name', ['terms_version', 'terms_accepted_at'])
            ->get()
            ->keyBy('column_name');

        $this->assertCount(2, $columns);
        $this->assertSame('NO', $columns['terms_version']->is_nullable);
        $this->assertSame('character varying', $columns['terms_version']->data_type);
        $this->assertSame(32, (int) $columns['terms_version']->character_maximum_length);
        $this->assertSame('NO', $columns['terms_accepted_at']->is_nullable);
        $this->assertSame('timestamp with time zone', $columns['terms_accepted_at']->data_type);
    }

    public function test_users_and_auth_codes_timestamps_are_timestamptz(): void
    {
        $expected = [
            'users' => ['email_verified_at', 'created_at', 'updated_at', 'terms_accepted_at'],
            'auth_codes' => ['sent_at', 'expires_at', 'used_at', 'created_at', 'updated_at'],
        ];

        foreach ($expected as $table => $columns) {
            $rows = DB::table('information_schema.columns')
                ->where('table_name', $table)
                ->whereIn('column_name', $columns)
                ->pluck('data_type', 'column_name');

            $this->assertCount(count($columns), $rows, "Columns missing on {$table}");
            foreach ($columns as $column) {
                $this->assertSame('timestamp with time zone', $rows[$column], "{$table}.{$column}");
            }
        }
    }

    public function test_ac18_auth_codes_purpose_check_rejects_unknown_purpose(): void
    {
        $user = User::factory()->create();

        $this->assertViolates('auth_codes_purpose_check', fn () => DB::table('auth_codes')->insert($this->codeRow($user->id, ['purpose' => 'magic_link'])));
    }

    #[DataProvider('badEmails')]
    public function test_ac5_auth_codes_email_normalised_check_rejects_bad_email(string $email): void
    {
        $user = User::factory()->create();

        $this->assertViolates('auth_codes_email_normalised_check', fn () => DB::table('auth_codes')->insert($this->codeRow($user->id, ['email' => $email])));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badHashes(): array
    {
        return [
            'plain code' => ['123456'],
            'uppercase hex' => [str_repeat('A', 64)],
            'non hex' => [str_repeat('g', 64)],
        ];
    }

    #[DataProvider('badHashes')]
    public function test_ac18_auth_codes_code_hash_check_rejects_non_hex_hash(string $hash): void
    {
        $user = User::factory()->create();

        $this->assertViolates('auth_codes_code_hash_check', fn () => DB::table('auth_codes')->insert($this->codeRow($user->id, ['code_hash' => $hash])));
    }

    public function test_ac18_code_hash_column_is_char_64(): void
    {
        $column = DB::table('information_schema.columns')
            ->where('table_name', 'auth_codes')
            ->where('column_name', 'code_hash')
            ->first();

        $this->assertNotNull($column);
        $this->assertSame('character', $column->data_type);
        $this->assertSame(64, (int) $column->character_maximum_length);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function badAttemptCounts(): array
    {
        return ['negative' => [-1], 'six' => [6]];
    }

    #[DataProvider('badAttemptCounts')]
    public function test_ac20_auth_codes_failed_attempts_check_rejects_out_of_range(int $attempts): void
    {
        $user = User::factory()->create();

        $this->assertViolates('auth_codes_failed_attempts_check', fn () => DB::table('auth_codes')->insert($this->codeRow($user->id, ['failed_attempts' => $attempts])));
    }

    public function test_ac20_failed_attempts_accepts_zero_and_five(): void
    {
        $zero = User::factory()->create();
        $five = User::factory()->create();

        DB::table('auth_codes')->insert($this->codeRow($zero->id, ['failed_attempts' => 0]));
        DB::table('auth_codes')->insert($this->codeRow($five->id, ['failed_attempts' => 5]));

        $this->assertDatabaseCount('auth_codes', 2);
    }

    public function test_ac18_auth_codes_expiry_check_rejects_expiry_not_after_sent_at(): void
    {
        $user = User::factory()->create();

        $this->assertViolates('auth_codes_expiry_check', fn () => DB::table('auth_codes')->insert($this->codeRow($user->id, [
            'sent_at' => '2026-12-07 10:00:00+00',
            'expires_at' => '2026-12-07 10:00:00+00',
        ])));
    }

    public function test_ac18_auth_codes_expiry_check_rejects_expiry_before_sent_at(): void
    {
        $user = User::factory()->create();

        $this->assertViolates('auth_codes_expiry_check', fn () => DB::table('auth_codes')->insert($this->codeRow($user->id, [
            'expires_at' => '2026-12-07 09:59:00+00',
        ])));
    }

    public function test_ac18_auth_codes_used_at_check_rejects_use_before_sent_at(): void
    {
        $user = User::factory()->create();

        $this->assertViolates('auth_codes_used_at_check', fn () => DB::table('auth_codes')->insert($this->codeRow($user->id, [
            'used_at' => '2026-12-07 09:59:59+00',
        ])));
    }

    public function test_ac18_auth_codes_used_at_check_accepts_use_at_sent_at_or_later(): void
    {
        $at = User::factory()->create();
        $later = User::factory()->create();

        DB::table('auth_codes')->insert($this->codeRow($at->id, ['used_at' => '2026-12-07 10:00:00+00']));
        DB::table('auth_codes')->insert($this->codeRow($later->id, ['used_at' => '2026-12-07 10:05:00+00']));

        $this->assertDatabaseCount('auth_codes', 2);
    }

    public function test_ac18_user_id_and_purpose_are_unique(): void
    {
        $user = User::factory()->create();
        DB::table('auth_codes')->insert($this->codeRow($user->id));

        $this->assertViolates('auth_codes_user_id_purpose_unique', fn () => DB::table('auth_codes')->insert($this->codeRow($user->id)));
    }

    public function test_ac18_same_user_may_hold_one_code_per_purpose(): void
    {
        $user = User::factory()->create();

        DB::table('auth_codes')->insert($this->codeRow($user->id, ['purpose' => 'email_verification']));
        DB::table('auth_codes')->insert($this->codeRow($user->id, ['purpose' => 'password_reset']));

        $this->assertDatabaseCount('auth_codes', 2);
    }

    public function test_ac39_deleting_a_user_cascades_to_auth_codes(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        DB::table('auth_codes')->insert($this->codeRow($user->id, ['purpose' => 'email_verification']));
        DB::table('auth_codes')->insert($this->codeRow($user->id, ['purpose' => 'password_reset']));
        DB::table('auth_codes')->insert($this->codeRow($other->id));

        DB::table('users')->where('id', $user->id)->delete();

        $this->assertDatabaseMissing('auth_codes', ['user_id' => $user->id]);
        $this->assertDatabaseHas('auth_codes', ['user_id' => $other->id]);
    }

    public function test_ac39_auth_codes_foreign_key_rejects_unknown_user(): void
    {
        $this->assertViolates('auth_codes_user_id_foreign', fn () => DB::table('auth_codes')->insert($this->codeRow(999999)));
    }

    public function test_ac20_failed_attempts_check_matches_the_model_limit(): void
    {
        $definition = $this->checkDefinition('auth_codes_failed_attempts_check');

        $this->assertStringContainsString((string) AuthCode::MAX_ATTEMPTS, $definition);
    }

    public function test_ac18_purpose_check_matches_the_enum_cases(): void
    {
        $definition = $this->checkDefinition('auth_codes_purpose_check');

        preg_match_all("/'([^']+)'/", $definition, $matches);
        $allowed = array_values(array_unique($matches[1]));
        sort($allowed);

        $expected = array_map(fn (AuthCodePurpose $purpose): string => $purpose->value, AuthCodePurpose::cases());
        sort($expected);

        $this->assertSame($expected, $allowed);
    }

    public function test_auth_codes_timestamps_keep_microseconds(): void
    {
        $precisions = DB::table('information_schema.columns')
            ->where('table_name', 'auth_codes')
            ->whereIn('column_name', ['sent_at', 'expires_at', 'used_at', 'created_at', 'updated_at'])
            ->pluck('datetime_precision', 'column_name');

        $this->assertCount(5, $precisions);
        foreach ($precisions as $column => $precision) {
            $this->assertSame(6, (int) $precision, "{$column} should be timestamptz(6)");
        }
    }

    private function checkDefinition(string $constraint): string
    {
        $row = DB::selectOne('SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conname = ?', [$constraint]);

        $this->assertNotNull($row, "Constraint {$constraint} not found");

        return $row->definition;
    }
}
