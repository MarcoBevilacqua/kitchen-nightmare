<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Receipts\AcceptReceiptConsent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AcceptReceiptConsentRequest;
use App\Http\Resources\Api\V1\ReceiptConsentResource;
use App\Models\User;
use Illuminate\Http\Request;

class ReceiptConsentController extends Controller
{
    public function show(Request $request): ReceiptConsentResource
    {
        /** @var User $user */
        $user = $request->user();

        return new ReceiptConsentResource($user);
    }

    public function update(AcceptReceiptConsentRequest $request, AcceptReceiptConsent $acceptReceiptConsent): ReceiptConsentResource
    {
        /** @var User $user */
        $user = $request->user();

        return new ReceiptConsentResource($acceptReceiptConsent($user));
    }
}
