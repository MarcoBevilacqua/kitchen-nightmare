<?php

namespace App\Concerns;

use App\Rules\SinglePagePdf;
use Illuminate\Contracts\Validation\ValidationRule;

trait ReceiptValidationRules
{
    /**
     * Mime types accepted by content. HEIC is out of the MVP (spec 002 R8); task P11 adds `image/heic`, `image/heif`
     * and the two `*-sequence` types back (see StoreReceiptRequest::storedMimeType()).
     */
    public const ACCEPTED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /**
     * Rules for the uploaded receipt file (AC-2 to AC-5); they stop at the first failure.
     *
     * @return array<int, ValidationRule|string>
     */
    protected function fileRules(): array
    {
        return [
            'bail',
            'required',
            'file',
            'mimetypes:'.implode(',', self::ACCEPTED_MIME_TYPES),
            'max:'.config('receipts.max_upload_kb'),
            new SinglePagePdf,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function fileMessages(): array
    {
        return [
            'file.required' => __('receipts.file.required'),
            'file.file' => __('receipts.file.format'),
            'file.uploaded' => __('receipts.file.too_large'),
            'file.mimetypes' => __('receipts.file.format'),
            'file.max' => __('receipts.file.too_large'),
        ];
    }
}
