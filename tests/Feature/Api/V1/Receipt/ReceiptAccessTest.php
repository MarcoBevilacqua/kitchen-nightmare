<?php

namespace Tests\Feature\Api\V1\Receipt;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return array<string, array{0: string, 1: string}> method and URI template, `{id}` is the Receipt public id
     */
    public static function receiptRoutes(): array
    {
        return [
            'show' => ['GET', '/api/v1/receipts/{id}'],
            'file' => ['GET', '/api/v1/receipts/{id}/file'],
            'delete line' => ['DELETE', '/api/v1/receipts/{id}/lines/01jf8z6q0t3w5y7a9c1e3g5j7k'],
            'confirm' => ['POST', '/api/v1/receipts/{id}/confirm'],
        ];
    }

    #[DataProvider('receiptRoutes')]
    public function test_ac6_guest_gets_401_and_no_data_on_every_receipt_route(string $method, string $uri): void
    {
        Storage::fake('local');
        $receipt = Receipt::factory()->toReview()->create();
        Storage::disk('local')->put($receipt->file_path, 'secret-bytes');

        $this->json($method, str_replace('{id}', $receipt->public_id, $uri))->assertUnauthorized();
        $this->getJson('/api/v1/receipts')->assertUnauthorized()->assertJsonMissingPath('data');
    }

    #[DataProvider('receiptRoutes')]
    public function test_ac48_another_users_receipt_is_404_on_every_route(string $method, string $uri): void
    {
        Storage::fake('local');
        $receipt = Receipt::factory()->toReview()->withHeader('Esselunga', '2026-12-05', null)->create();
        Storage::disk('local')->put($receipt->file_path, 'secret-bytes');
        Sanctum::actingAs(User::factory()->create());

        $this->json($method, str_replace('{id}', $receipt->public_id, $uri))
            ->assertNotFound()
            ->assertJsonMissingPath('data');
    }

    public function test_ac48_unknown_receipt_id_is_404_like_a_foreign_one(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/receipts/01jf8z6q0t3w5y7a9c1e3g5j7k')->assertNotFound();
        $this->getJson('/api/v1/receipts/01jf8z6q0t3w5y7a9c1e3g5j7k/file')->assertNotFound();
    }

    public function test_ac48_unverified_user_is_refused_on_the_read_routes(): void
    {
        $receipt = Receipt::factory()->toReview()->create();
        Sanctum::actingAs(User::factory()->unverified()->create());

        $this->getJson('/api/v1/receipts')->assertForbidden()->assertJsonPath('code', 'email_unverified');
        $this->getJson("/api/v1/receipts/{$receipt->public_id}")->assertForbidden()->assertJsonPath('code', 'email_unverified');
    }
}
