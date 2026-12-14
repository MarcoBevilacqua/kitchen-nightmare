<?php

namespace App\Rules;

use App\Receipts\Files\PdfPageCounter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * A PDF must have exactly one page (AC-4); a PDF that cannot be read is an unsupported format (AC-2).
 * Files of any other type pass: the `mimetypes` rule decides about them.
 */
class SinglePagePdf implements ValidationRule
{
    public function __construct(private readonly PdfPageCounter $counter = new PdfPageCounter) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || $value->getMimeType() !== 'application/pdf') {
            return;
        }

        $pages = $this->counter->pages($value->getPathname());

        if ($pages === null) {
            $fail('receipts.file.format')->translate();
        } elseif ($pages !== 1) {
            $fail('receipts.file.single_page_pdf')->translate();
        }
    }
}
