<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Receipts\UploadReceipt;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReceiptRequest;
use App\Http\Resources\Api\V1\ReceiptResource;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReceiptController extends Controller
{
    /**
     * The User's receipts, newest first, without lines (AC-42, AC-43). Not paginated.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return ReceiptResource::collection(
            Receipt::query()->forListing()->where('receipts.user_id', $user->id)->get(),
        );
    }

    public function show(Receipt $receipt): ReceiptResource
    {
        $this->authorize('view', $receipt);

        $receipt = Receipt::query()->forDetail()->whereKey($receipt->id)->firstOrFail();

        return new ReceiptResource($receipt);
    }

    /**
     * Consent (403) and the file rules (422) are checked by the Form Request; verified email by the route.
     */
    public function store(StoreReceiptRequest $request, UploadReceipt $uploadReceipt): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $receipt = $uploadReceipt($user, $request->uploadedFile(), $request->storedMimeType());

        $receipt = Receipt::query()->forDetail()->whereKey($receipt->id)->firstOrFail();

        return (new ReceiptResource($receipt))->response()->setStatusCode(201);
    }
}
