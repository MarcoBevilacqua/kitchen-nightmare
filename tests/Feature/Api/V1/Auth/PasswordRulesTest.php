<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Concerns\PasswordValidationRules;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;
use Tests\TestCase;

/**
 * Spec 000, R5 (password rules), R12 (confirmation) and R13 (Italian), AC-5 by way of the shared TestCase setup.
 *
 * No endpoint is used yet (registration is T5): the shared rules from
 * PasswordValidationRules are exercised directly through Validator::make.
 */
class PasswordRulesTest extends TestCase
{
    /**
     * Validate a password pair with the shared rules.
     */
    private function validate(string $password, ?string $confirmation = null): ValidatorInstance
    {
        $rules = new class
        {
            use PasswordValidationRules;

            /**
             * @return array<string, array<mixed>>
             */
            public function all(): array
            {
                return [
                    'password' => $this->passwordRules(),
                    'password_confirmation' => $this->passwordConfirmationRules(),
                ];
            }
        };

        $validator = Validator::make([
            'password' => $password,
            'password_confirmation' => $confirmation ?? $password,
        ], $rules->all());

        $validator->passes();

        return $validator;
    }

    /**
     * Fake the pwnedpasswords range API so that the given password is reported as breached.
     */
    private function fakeBreached(string $password): void
    {
        $suffix = substr(strtoupper(sha1($password)), 5);

        $this->fakeBreachApi(Http::response("0018A45C4D1DEF81644B54AB7F969B88D65:1\r\n{$suffix}:12345\r\n", 200));
    }

    public function test_r5_password_of_7_characters_is_rejected(): void
    {
        $validator = $this->validate('Abcdef7');

        $this->assertTrue($validator->errors()->has('password'));
    }

    public function test_r5_password_of_8_characters_is_accepted(): void
    {
        $validator = $this->validate('qZ7!mK2p');

        $this->assertSame([], $validator->errors()->toArray());
    }

    public function test_r5_password_of_128_characters_is_accepted(): void
    {
        $validator = $this->validate(str_repeat('a1', 64));

        $this->assertSame([], $validator->errors()->toArray());
    }

    public function test_r5_password_of_129_characters_is_rejected(): void
    {
        $validator = $this->validate(str_repeat('a', 129));

        $this->assertTrue($validator->errors()->has('password'));
    }

    public function test_r5_spaces_and_no_character_class_rules(): void
    {
        $validator = $this->validate('only lowercase words here');

        $this->assertSame([], $validator->errors()->toArray());
    }

    public function test_r5_breached_password_is_rejected_and_only_the_hash_prefix_is_sent(): void
    {
        $password = 'correct horse battery staple';
        $this->fakeBreached($password);

        $validator = $this->validate($password);

        $this->assertTrue($validator->errors()->has('password'));
        Http::assertSent(function ($request) use ($password): bool {
            $sha1 = strtoupper(sha1($password));

            return $request->url() === 'https://api.pwnedpasswords.com/range/'.substr($sha1, 0, 5)
                && ! str_contains($request->url(), $password);
        });
    }

    public function test_r5_password_not_in_the_breach_list_is_accepted(): void
    {
        $this->fakeBreachApi(Http::response("0018A45C4D1DEF81644B54AB7F969B88D65:1\r\n", 200));

        $validator = $this->validate('qZ7!mK2p-unique');

        $this->assertSame([], $validator->errors()->toArray());
    }

    public function test_r5_password_is_accepted_when_the_breach_api_is_unreachable(): void
    {
        $this->fakeBreachApi(fn () => throw new ConnectionException('Could not resolve host'));

        $validator = $this->validate('qZ7!mK2p-unique');

        $this->assertSame([], $validator->errors()->toArray());
    }

    public function test_r5_password_is_accepted_when_the_breach_api_answers_with_a_server_error(): void
    {
        $this->fakeBreachApi(Http::response('boom', 503));

        $validator = $this->validate('qZ7!mK2p-unique');

        $this->assertSame([], $validator->errors()->toArray());
    }

    public function test_r12_confirmation_mismatch_is_reported_on_password_confirmation_not_on_password(): void
    {
        $validator = $this->validate('qZ7!mK2p-unique', 'something else entirely');

        $this->assertTrue($validator->errors()->has('password_confirmation'));
        $this->assertFalse($validator->errors()->has('password'));
    }

    public function test_r12_missing_confirmation_is_reported_on_password_confirmation(): void
    {
        $validator = Validator::make(
            ['password' => 'qZ7!mK2p-unique'],
            [
                'password' => ['required', 'string'],
                'password_confirmation' => (new class
                {
                    use PasswordValidationRules;

                    /**
                     * @return array<int, mixed>
                     */
                    public function rules(): array
                    {
                        return $this->passwordConfirmationRules();
                    }
                })->rules(),
            ],
        );

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('password_confirmation'));
    }

    public function test_r13_application_locale_is_italian(): void
    {
        $this->assertSame('it', app()->getLocale());
    }

    public function test_r13_validation_messages_are_in_italian(): void
    {
        $validator = $this->validate('short');

        $expected = __('validation.min.string', ['attribute' => 'password', 'min' => 8]);

        $this->assertContains($expected, $validator->errors()->get('password'));
        $this->assertStringNotContainsString('must be at least', $expected);
        $this->assertStringContainsString('almeno', $expected);
    }

    public function test_r13_confirmation_mismatch_message_is_in_italian(): void
    {
        $validator = $this->validate('qZ7!mK2p-unique', 'different');

        $message = $validator->errors()->first('password_confirmation');

        $this->assertStringNotContainsString('must match', $message);
        $this->assertSame(
            __('validation.same', ['attribute' => __('validation.attributes.password_confirmation'), 'other' => __('validation.attributes.password')]),
            $message,
        );
    }

    public function test_ac5_test_case_blocks_stray_http_requests(): void
    {
        $this->expectException(\RuntimeException::class);

        Http::get('https://example.com/not-faked');
    }

    public function test_ac5_test_case_fakes_the_breach_api_by_default(): void
    {
        $validator = $this->validate('qZ7!mK2p-unique');

        $this->assertSame([], $validator->errors()->toArray());
    }
}
