<?php

namespace Tests\Feature\Actions;

use App\Actions\Auth\ConsumeAuthCode;
use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use BackedEnum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 000, AC-20 to AC-22 at action level, plan section 2b (lock, guarded increment, guarded consume).
 *
 * ConsumeAuthCode returns an AuthCodeCheck (status ok|invalid|exhausted|expired, attemptsLeft) and
 * never throws for a bad code: the calling Action throws after the transaction has committed.
 * `status` may be a string or a backed enum; both are accepted here.
 */
class ConsumeAuthCodeTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = '123456';

    private const WRONG = '654321';

    private function consume(User $user, string $code, ?callable &$ran = null, AuthCodePurpose $purpose = AuthCodePurpose::EmailVerification): object
    {
        $calls = 0;
        $check = app(ConsumeAuthCode::class)($user, $purpose, $code, function (AuthCode $row) use (&$calls): void {
            $calls++;
        });
        $ran = fn (): int => $calls;

        return $check;
    }

    private function checkStatus(object $check): string
    {
        $status = $check->status;

        return $status instanceof BackedEnum ? (string) $status->value : (string) $status;
    }

    private function seedCode(?User $user = null, string $state = ''): array
    {
        $user ??= User::factory()->unverified()->create();
        $factory = AuthCode::factory()->for($user);
        $factory = match ($state) {
            'expired' => $factory->expired(),
            'used' => $factory->used(),
            'exhausted' => $factory->exhausted(),
            default => $factory,
        };
        $row = $factory->create(['code_hash' => AuthCode::hashCode(self::CODE)]);

        return [$user, $row];
    }

    public function test_ac19_correct_code_is_consumed_and_the_closure_runs_once_with_the_row(): void
    {
        [$user, $row] = $this->seedCode();
        $received = null;

        $check = app(ConsumeAuthCode::class)(
            $user,
            AuthCodePurpose::EmailVerification,
            self::CODE,
            function (AuthCode $r) use (&$received): void {
                $received = $r;
            },
        );

        $this->assertSame('ok', $this->checkStatus($check));
        $this->assertInstanceOf(AuthCode::class, $received);
        $this->assertTrue($received->is($row));
        $this->assertNotNull($row->fresh()->used_at);
    }

    public function test_ac20_wrong_code_counts_an_attempt_and_does_not_run_the_closure(): void
    {
        [$user, $row] = $this->seedCode();

        $check = $this->consume($user, self::WRONG, $ran);

        $this->assertSame('invalid', $this->checkStatus($check));
        $this->assertSame(4, $check->attemptsLeft);
        $this->assertSame(0, $ran());
        $this->assertSame(1, $row->fresh()->failed_attempts);
        $this->assertNull($row->fresh()->used_at);
    }

    public function test_ac20_guarded_increment_never_exceeds_five_and_used_code_cannot_be_consumed_twice(): void
    {
        [$user, $row] = $this->seedCode();

        $statuses = [];
        for ($i = 0; $i < 7; $i++) {
            $statuses[] = $this->checkStatus($this->consume($user, self::WRONG, $ran));
        }

        $this->assertSame(['invalid', 'invalid', 'invalid', 'invalid', 'exhausted', 'expired', 'expired'], $statuses);
        $this->assertSame(5, $row->fresh()->failed_attempts);

        // The correct code no longer works on an exhausted row, and does not run the closure.
        $check = $this->consume($user, self::CODE, $ran);
        $this->assertNotSame('ok', $this->checkStatus($check));
        $this->assertSame(0, $ran());
        $this->assertNull($row->fresh()->used_at);
        $this->assertSame(5, $row->fresh()->failed_attempts);

        // A used code cannot be consumed twice.
        [$otherUser, $otherRow] = $this->seedCode();
        $first = $this->consume($otherUser, self::CODE, $ranFirst);
        $second = $this->consume($otherUser, self::CODE, $ranSecond);

        $this->assertSame('ok', $this->checkStatus($first));
        $this->assertSame(1, $ranFirst());
        $this->assertSame('expired', $this->checkStatus($second));
        $this->assertSame(0, $ranSecond());
        $this->assertNotNull($otherRow->fresh()->used_at);
    }

    public function test_ac20_fifth_wrong_attempt_reports_exhausted_with_no_attempts_left(): void
    {
        [$user, $row] = $this->seedCode();
        $row->forceFill(['failed_attempts' => 4])->save();

        $check = $this->consume($user, self::WRONG, $ran);

        $this->assertSame('exhausted', $this->checkStatus($check));
        $this->assertSame(0, $check->attemptsLeft);
        $this->assertSame(5, $row->fresh()->failed_attempts);
        $this->assertSame(0, $ran());
    }

    public function test_ac21_expired_code_is_reported_expired_without_counting_or_running_the_closure(): void
    {
        [$user, $row] = $this->seedCode(state: 'expired');

        $check = $this->consume($user, self::CODE, $ran);

        $this->assertSame('expired', $this->checkStatus($check));
        $this->assertSame(0, $ran());
        $this->assertSame(0, $row->fresh()->failed_attempts);
        $this->assertNull($row->fresh()->used_at);

        $check = $this->consume($user, self::WRONG, $ran);
        $this->assertSame('expired', $this->checkStatus($check));
        $this->assertSame(0, $row->fresh()->failed_attempts);
    }

    public function test_ac21_used_or_exhausted_code_is_reported_expired_with_no_write(): void
    {
        foreach (['used', 'exhausted'] as $state) {
            [$user, $row] = $this->seedCode(state: $state);
            $before = $row->fresh()->only(['failed_attempts', 'used_at']);

            $check = $this->consume($user, self::CODE, $ran);

            $this->assertSame('expired', $this->checkStatus($check), $state);
            $this->assertSame(0, $ran(), $state);
            $this->assertEquals($before, $row->fresh()->only(['failed_attempts', 'used_at']), $state);
        }
    }

    public function test_ac21_no_row_is_reported_expired(): void
    {
        $user = User::factory()->unverified()->create();

        $check = $this->consume($user, self::CODE, $ran);

        $this->assertSame('expired', $this->checkStatus($check));
        $this->assertSame(0, $ran());
    }

    public function test_ac21_a_code_of_another_purpose_or_user_is_not_consumed(): void
    {
        [$user, $row] = $this->seedCode();
        $stranger = User::factory()->unverified()->create();

        $this->assertSame('expired', $this->checkStatus($this->consume($stranger, self::CODE, $ran)));
        $this->assertSame('expired', $this->checkStatus($this->consume($user, self::CODE, $ran, AuthCodePurpose::PasswordReset)));

        $this->assertNull($row->fresh()->used_at);
        $this->assertSame(0, $row->fresh()->failed_attempts);
    }

    public function test_ac19_the_closure_runs_in_the_same_transaction_so_its_failure_rolls_back_the_consume(): void
    {
        [$user, $row] = $this->seedCode();

        try {
            app(ConsumeAuthCode::class)($user, AuthCodePurpose::EmailVerification, self::CODE, function (): void {
                throw new \RuntimeException('follow-up write failed');
            });
            $this->fail('The closure exception should propagate.');
        } catch (\RuntimeException $e) {
            $this->assertSame('follow-up write failed', $e->getMessage());
        }

        $this->assertNull($row->fresh()->used_at);
    }
}
