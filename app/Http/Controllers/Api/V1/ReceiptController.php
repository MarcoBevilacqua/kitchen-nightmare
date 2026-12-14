<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Receipts\UploadReceipt;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReceiptRequest;
use App\Http\Resources\Api\V1\ReceiptResource;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class ReceiptController extends Controller
{
    /**
     * Consent (403) and the file rules (422) are checked by the Form Request; verified email by the route.
     */
    public function store(StoreReceiptRequest $request, UploadReceipt $uploadReceipt): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $receipt = $uploadReceipt($user, $request->uploadedFile(), $request->storedMimeType());

        $receipt = Receipt::query()->forListing()->with('lines.catalogProduct')->whereKey($receipt->id)->firstOrFail();

        return (new ReceiptResource($receipt))->response()->setStatusCode(201);
    }
}
