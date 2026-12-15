<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Receipts\ConfirmReceipt;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ReceiptResource;
use App\Models\Receipt;

class ReceiptConfirmationController extends Controller
{
    public function store(Receipt $receipt, ConfirmReceipt $confirmReceipt): ReceiptResource
    {
        $this->authorize('confirm', $receipt);

        $confirmReceipt($receipt);

        return new ReceiptResource(Receipt::query()->forDetail()->whereKey($receipt->id)->firstOrFail());
    }
}
