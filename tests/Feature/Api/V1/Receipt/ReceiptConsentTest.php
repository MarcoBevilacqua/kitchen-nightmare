<?php

namespace Tests\Feature\Api\V1\Receipt;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesReceiptFixtures;
use Tests\TestCase;

/**
 * Spec 002, AC-50: the one-time notice naming the provider, on `/api/v1/receipt-consent` and the upload gate.
 */
class ReceiptConsentTest extends TestCase
{
    use RefreshDatabase;
    use UsesReceiptFixtures;

    public function test_ac50_upload_requires_consent(): void
    {
        Storage::fake('local');
        Queue::fake();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/receipts', ['file' => $this->fixtureUpload('receipt.jpg')])
            ->assertForbidden()
            ->assertExactJson([
                'message' => "Accetta l'informativa sul trattamento degli scontrini prima di caricarne uno.",
                'code' => 'receipt_consent_required',
            ]);

        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_ac50_before_accepting_the_notice_is_not_accepted(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/receipt-consent')
            ->assertOk()
            ->assertExactJson(['data' => ['provider' => 'Anthropic (Claude)', 'accepted' => false, 'accepted_at' => null]]);
    }

    public function test_ac50_accepting_records_provider_and_time(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/receipt-consent', ['accepted' => true])
            ->assertOk()
            ->assertExactJson(['data' => [
                'provider' => 'Anthropic (Claude)',
                'accepted' => true,
                'accepted_at' => now()->toIso8601String(),
            ]]);

        $user->refresh();
        $this->assertSame('anthropic', $user->receipt_consent_provider);
        $this->assertSame(now()->toIso8601String(), $user->receipt_consent_at?->toIso8601String());
        $this->getJson('/api/v1/receipt-consent')->assertJsonPath('data.accepted', true);

        // Accepting again is idempotent.
        $this->putJson('/api/v1/receipt-consent', ['accepted' => true])->assertOk()->assertJsonPath('data.accepted', true);
    }

    public function test_ac50_after_accepting_the_user_can_upload(): void
    {
        Storage::fake('local');
        Queue::fake();
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/v1/receipt-consent', ['accepted' => true])->assertOk();

        $this->postJson('/api/v1/receipts', ['file' => $this->fixtureUpload('receipt.jpg')])->assertCreated();
    }

    public function test_ac50_accepted_must_be_true(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/receipt-consent', [])->assertUnprocessable()->assertJsonValidationErrors('accepted');
        $this->putJson('/api/v1/receipt-consent', ['accepted' => false])->assertUnprocessable()->assertJsonValidationErrors('accepted');

        $this->assertNull($user->refresh()->receipt_consent_provider);
        $this->assertNull($user->receipt_consent_at);
    }

    public function test_ac50_consent_names_the_provider_and_is_asked_again_for_another(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = $this->consentedUser();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/receipt-consent')->assertJsonPath('data.accepted', true);

        config(['receipts.provider.key' => 'other-provider', 'receipts.provider.name' => 'Altro Servizio']);

        $this->getJson('/api/v1/receipt-consent')
            ->assertOk()
            ->assertJsonPath('data.provider', 'Altro Servizio')
            ->assertJsonPath('data.accepted', false)
            ->assertJsonPath('data.accepted_at', null);

        $this->postJson('/api/v1/receipts', ['file' => $this->fixtureUpload('receipt.jpg')])
            ->assertForbidden()
            ->assertJsonPath('code', 'receipt_consent_required');

        $this->putJson('/api/v1/receipt-consent', ['accepted' => true])
            ->assertOk()
            ->assertJsonPath('data.provider', 'Altro Servizio')
            ->assertJsonPath('data.accepted', true);

        $this->assertSame('other-provider', $user->refresh()->receipt_consent_provider);
        $this->postJson('/api/v1/receipts', ['file' => $this->fixtureUpload('receipt.jpg')])->assertCreated();
    }
}
