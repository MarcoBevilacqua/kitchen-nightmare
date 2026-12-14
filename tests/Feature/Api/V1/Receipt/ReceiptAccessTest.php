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
 * Spec 002 access rules. A3 covers AC-7 on upload; A6 adds the Guest and ownership cases.
 */
class ReceiptAccessTest extends TestCase
{
    use RefreshDatabase;
    use UsesReceiptFixtures;

    public function test_ac7_unverified_user_cannot_upload(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->unverified()->create([
            'receipt_consent_provider' => config('receipts.provider.key'),
            'receipt_consent_at' => now(),
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/receipts', ['file' => $this->fixtureUpload('receipt.jpg')])
            ->assertForbidden()
            ->assertJsonPath('code', 'email_unverified');

        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_ac7_unverified_user_cannot_use_the_consent_routes(): void
    {
        Sanctum::actingAs(User::factory()->unverified()->create());

        $this->getJson('/api/v1/receipt-consent')->assertForbidden()->assertJsonPath('code', 'email_unverified');
        $this->putJson('/api/v1/receipt-consent', ['accepted' => true])->assertForbidden()->assertJsonPath('code', 'email_unverified');
    }
}
