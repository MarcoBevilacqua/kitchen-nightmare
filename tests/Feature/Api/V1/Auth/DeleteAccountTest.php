<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\AuthCode;
use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\Receipt;
use App\Models\ReceiptDescriptionLink;
use App\Models\ReceiptLine;
use App\Models\ReferencePrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesProvinces;
use Tests\TestCase;

/**
 * Spec 000, AC-39 to AC-43 and AC-24 (account deletion, plan sections 2c, 3 and 4).
 *
 * DELETE /api/v1/me {current_password} answers 204. The factory password is "password".
 * Files live on the private "local" disk under users/{id}/.
 */
class DeleteAccountTest extends TestCase
{
    use CreatesProvinces, RefreshDatabase;

    private const URL = '/api/v1/me';

    private const PASSWORD = 'password';

    private function putFile(User $user, string $name = 'receipt.jpg'): string
    {
        $path = "users/{$user->id}/receipts/{$name}";
        Storage::disk('local')->put($path, 'binary');

        return $path;
    }

    private function tokenRows(User $user): int
    {
        return DB::table('personal_access_tokens')
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->id)
            ->count();
    }

    public function test_ac39_correct_password_deletes_user_sessions_codes_and_files(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $plain = $user->createToken('Pixel 8')->plainTextToken;
        $user->createToken('iPad');
        AuthCode::factory()->create(['user_id' => $user->id]);
        AuthCode::factory()->forPasswordReset()->create(['user_id' => $user->id]);
        PriceOverride::factory()->create(['user_id' => $user->id]);
        $path = $this->putFile($user);

        $this->withToken($plain)
            ->deleteJson(self::URL, ['current_password' => self::PASSWORD])
            ->assertNoContent();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertSame(0, $this->tokenRows($user));
        $this->assertDatabaseMissing('auth_codes', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('price_overrides', ['user_id' => $user->id]);
        $this->assertNull(PersonalAccessToken::findToken($plain));
        Storage::disk('local')->assertMissing($path);
        $this->assertFalse(Storage::disk('local')->exists("users/{$user->id}"));

        $this->app['auth']->forgetGuards();
        $this->withToken($plain)->getJson(self::URL)->assertUnauthorized();
    }

    public function test_ac39_receipts_lines_links_files_and_consent_are_deleted(): void
    {
        Storage::fake('local');
        $user = User::factory()->create([
            'receipt_consent_provider' => config('receipts.provider.key'),
            'receipt_consent_at' => now(),
        ]);
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        $line = ReceiptLine::factory()->for($receipt)->create();
        $confirmed = Receipt::factory()->for($user)->confirmed()->create();
        $link = ReceiptDescriptionLink::factory()->create(['user_id' => $user->id]);
        Storage::disk('local')->put($receipt->file_path, 'bytes');
        Storage::disk('local')->put($confirmed->file_path, 'bytes');

        Sanctum::actingAs($user);
        $this->deleteJson(self::URL, ['current_password' => self::PASSWORD])->assertNoContent();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('receipts', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('receipt_lines', ['id' => $line->id]);
        $this->assertDatabaseMissing('receipt_description_links', ['id' => $link->id]);
        Storage::disk('local')->assertMissing($receipt->file_path);
        Storage::disk('local')->assertMissing($confirmed->file_path);
        $this->assertFalse(Storage::disk('local')->exists("users/{$user->id}"));
    }

    public function test_ac40_other_users_receipts_lines_links_and_the_catalog_remain(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $other = User::factory()->create([
            'receipt_consent_provider' => config('receipts.provider.key'),
            'receipt_consent_at' => now(),
        ]);
        $product = CatalogProduct::factory()->create();
        Receipt::factory()->for($user)->toReview()->create();
        $receipt = Receipt::factory()->for($other)->toReview()->create();
        $line = ReceiptLine::factory()->for($receipt)->linkedTo($product)->create();
        $link = ReceiptDescriptionLink::factory()->create(['user_id' => $other->id, 'catalog_product_id' => $product->id]);
        Storage::disk('local')->put($receipt->file_path, 'bytes');

        Sanctum::actingAs($user);
        $this->deleteJson(self::URL, ['current_password' => self::PASSWORD])->assertNoContent();

        $this->assertDatabaseHas('receipts', ['id' => $receipt->id]);
        $this->assertDatabaseHas('receipt_lines', ['id' => $line->id, 'catalog_product_id' => $product->id]);
        $this->assertDatabaseHas('receipt_description_links', ['id' => $link->id]);
        $this->assertDatabaseHas('catalog_products', ['id' => $product->id]);
        $this->assertNotNull($other->fresh()?->receipt_consent_at);
        Storage::disk('local')->assertExists($receipt->file_path);
    }

    public function test_ac39_trigger_removes_tokens_when_a_user_row_is_deleted_directly(): void
    {
        $user = User::factory()->create();
        $user->createToken('one');
        $user->createToken('two');
        $this->assertSame(2, $this->tokenRows($user));

        DB::table('users')->where('id', $user->id)->delete();

        $this->assertSame(0, $this->tokenRows($user));
    }

    public function test_ac40_other_users_data_and_files_are_unchanged(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $otherPlain = $other->createToken('Other phone')->plainTextToken;
        AuthCode::factory()->create(['user_id' => $other->id]);
        $product = CatalogProduct::factory()->create();
        $referencePrice = ReferencePrice::factory()->create(['catalog_product_id' => $product->id]);
        PriceOverride::factory()->create(['user_id' => $user->id, 'catalog_product_id' => $product->id]);
        $otherOverride = PriceOverride::factory()->create(['user_id' => $other->id, 'catalog_product_id' => $product->id]);
        $this->putFile($user);
        $otherPath = $this->putFile($other);

        Sanctum::actingAs($user);
        $this->deleteJson(self::URL, ['current_password' => self::PASSWORD])->assertNoContent();

        $this->assertDatabaseHas('catalog_products', ['id' => $product->id]);
        $this->assertDatabaseHas('reference_prices', ['id' => $referencePrice->id]);
        $this->assertDatabaseHas('provinces', ['id' => $referencePrice->province_id]);
        $this->assertDatabaseHas('price_overrides', ['id' => $otherOverride->id]);

        $this->assertDatabaseHas('users', ['id' => $other->id, 'email' => $other->email]);
        $this->assertSame(1, $this->tokenRows($other));
        $this->assertNotNull(PersonalAccessToken::findToken($otherPlain));
        $this->assertDatabaseHas('auth_codes', ['user_id' => $other->id]);
        Storage::disk('local')->assertExists($otherPath);
    }

    public function test_ac41_wrong_password_deletes_nothing(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $user->createToken('Pixel 8');
        AuthCode::factory()->create(['user_id' => $user->id]);
        $path = $this->putFile($user);

        Sanctum::actingAs($user);
        $this->deleteJson(self::URL, ['current_password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertSame(1, $this->tokenRows($user));
        $this->assertDatabaseHas('auth_codes', ['user_id' => $user->id]);
        Storage::disk('local')->assertExists($path);
    }

    public function test_ac41_missing_password_deletes_nothing(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $path = $this->putFile($user);

        Sanctum::actingAs($user);
        $this->deleteJson(self::URL)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        Storage::disk('local')->assertExists($path);
    }

    public function test_ac42_email_of_deleted_account_registers_as_a_fresh_user(): void
    {
        Storage::fake('local');
        Notification::fake();
        $user = User::factory()->create(['email' => 'mario.rossi@example.it']);
        $oldId = $user->id;
        $this->putFile($user);

        Sanctum::actingAs($user);
        $this->deleteJson(self::URL, ['current_password' => self::PASSWORD])->assertNoContent();
        $this->app['auth']->forgetGuards();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Mario Rossi',
            'email' => 'mario.rossi@example.it',
            'password' => 'qZ7!mK2p-unique',
            'password_confirmation' => 'qZ7!mK2p-unique',
            'terms_accepted' => true,
            'device_name' => 'Pixel 8',
            'province' => $this->roma()->istat_code,
        ]);

        $response->assertCreated();
        $new = User::query()->where('email', 'mario.rossi@example.it')->sole();
        $this->assertNotSame($oldId, $new->id);
        $this->assertNull($new->email_verified_at);
        $this->assertSame(1, $this->tokenRows($new));
        $this->assertSame([], Storage::disk('local')->allFiles("users/{$new->id}"));
        $this->assertSame([], Storage::disk('local')->allFiles("users/{$oldId}"));
    }

    public function test_ac24_unverified_user_can_delete_the_account(): void
    {
        $user = User::factory()->unverified()->create();
        $user->createToken('Pixel 8');

        Sanctum::actingAs($user);
        $this->deleteJson(self::URL, ['current_password' => self::PASSWORD])->assertNoContent();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertSame(0, $this->tokenRows($user));
    }

    public function test_ac43_guest_gets_401_and_nothing_is_deleted(): void
    {
        $user = User::factory()->create();

        $this->deleteJson(self::URL, ['current_password' => self::PASSWORD])->assertUnauthorized();

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_ac43_only_the_caller_is_deleted(): void
    {
        $caller = User::factory()->create();
        $bystander = User::factory()->create();

        Sanctum::actingAs($caller);
        $this->deleteJson(self::URL, ['current_password' => self::PASSWORD, 'id' => $bystander->id])
            ->assertNoContent();

        $this->assertDatabaseMissing('users', ['id' => $caller->id]);
        $this->assertDatabaseHas('users', ['id' => $bystander->id]);
    }
}
