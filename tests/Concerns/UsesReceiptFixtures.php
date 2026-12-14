<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Receipt upload fixtures (tests/Fixtures/Receipts) as uploaded files, and users who accepted the notice.
 */
trait UsesReceiptFixtures
{
    /**
     * A fixture as an uploaded file. The client-sent type is left empty: the API must detect it from the content.
     */
    protected function fixtureUpload(string $name, ?string $asName = null): UploadedFile
    {
        $path = base_path("tests/Fixtures/Receipts/{$name}");

        return new UploadedFile($path, $asName ?? $name, null, null, true);
    }

    /**
     * A valid JPEG padded with trailing zero bytes to an exact size.
     */
    protected function jpegOfSize(int $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'rcpt');
        $jpeg = (string) file_get_contents(base_path('tests/Fixtures/Receipts/receipt.jpg'));
        file_put_contents($path, $jpeg.str_repeat("\0", $bytes - strlen($jpeg)));

        return new UploadedFile($path, 'big.jpg', null, null, true);
    }

    /**
     * A verified User who accepted the notice for the configured provider.
     */
    protected function consentedUser(): User
    {
        return User::factory()->create([
            'receipt_consent_provider' => config('receipts.provider.key'),
            'receipt_consent_at' => now(),
        ]);
    }
}
