<?php

namespace Database\Factories;

use App\Enums\ReceiptFailureReason;
use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Receipt>
 */
class ReceiptFactory extends Factory
{
    /**
     * A freshly uploaded Receipt: processing, with its file and nothing extracted yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => ReceiptStatus::Processing,
            'failure_reason' => null,
            'store_name' => null,
            'purchase_date' => null,
            'printed_total' => null,
            'file_path' => fn (array $attributes): string => 'users/'.$attributes['user_id'].'/receipts/'.Str::lower((string) Str::ulid()).'.jpg',
            'file_mime_type' => 'image/jpeg',
            'file_size' => fake()->numberBetween(50_000, 2_000_000),
            'file_deleted_at' => null,
            'extracted_at' => null,
            'confirmed_at' => null,
        ];
    }

    public function processing(): static
    {
        return $this->state([
            'status' => ReceiptStatus::Processing,
            'failure_reason' => null,
            'extracted_at' => null,
            'confirmed_at' => null,
        ]);
    }

    /**
     * Extracted and waiting for the owner, with a header.
     */
    public function toReview(): static
    {
        return $this->state(fn () => [
            'status' => ReceiptStatus::ToReview,
            'failure_reason' => null,
            'store_name' => 'Esselunga',
            'purchase_date' => '2026-12-05',
            'extracted_at' => now(),
            'confirmed_at' => null,
        ]);
    }

    public function confirmed(): static
    {
        return $this->state(fn () => [
            'status' => ReceiptStatus::Confirmed,
            'failure_reason' => null,
            'store_name' => 'Esselunga',
            'purchase_date' => '2026-12-05',
            'extracted_at' => now(),
            'confirmed_at' => now(),
        ]);
    }

    public function failed(ReceiptFailureReason $reason = ReceiptFailureReason::ExtractionFailed): static
    {
        return $this->state(fn () => [
            'status' => ReceiptStatus::Failed,
            'failure_reason' => $reason,
            'extracted_at' => now(),
            'confirmed_at' => null,
        ]);
    }

    public function pdf(): static
    {
        return $this->state(fn () => [
            'file_mime_type' => 'application/pdf',
            'file_path' => fn (array $resolved): string => 'users/'.$resolved['user_id'].'/receipts/'.Str::lower((string) Str::ulid()).'.pdf',
        ]);
    }

    public function heic(): static
    {
        return $this->state(fn () => [
            'file_mime_type' => 'image/heic',
            'file_path' => fn (array $resolved): string => 'users/'.$resolved['user_id'].'/receipts/'.Str::lower((string) Str::ulid()).'.heic',
        ]);
    }

    public function withoutDate(): static
    {
        return $this->state(['purchase_date' => null]);
    }

    public function withHeader(?string $store, ?string $date, ?string $total): static
    {
        return $this->state([
            'store_name' => $store,
            'purchase_date' => $date,
            'printed_total' => $total,
        ]);
    }
}
