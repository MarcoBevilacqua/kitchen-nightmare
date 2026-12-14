<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Receipts\DeleteReceiptLine;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ReceiptResource;
use App\Models\Receipt;
use App\Models\ReceiptLine;

class ReceiptLineController extends Controller
{
    public function destroy(Receipt $receipt, ReceiptLine $line, DeleteReceiptLine $deleteReceiptLine): ReceiptResource
    {
        $this->authorize('update', $receipt);

        $deleteReceiptLine($receipt, $line);

        return new ReceiptResource(Receipt::query()->forDetail()->whereKey($receipt->id)->firstOrFail());
    }
}
