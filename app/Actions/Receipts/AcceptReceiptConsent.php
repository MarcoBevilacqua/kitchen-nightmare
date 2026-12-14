<?php

namespace App\Actions\Receipts;

use App\Models\User;

/**
 * Records that the User accepted the notice naming the configured extraction provider (AC-50).
 */
class AcceptReceiptConsent
{
    public function __invoke(User $user): User
    {
        // Accepting again only restamps the time; the provider is always the configured one.
        $user->forceFill([
            'receipt_consent_provider' => config('receipts.provider.key'),
            'receipt_consent_at' => now(),
        ])->save();

        return $user;
    }
}
