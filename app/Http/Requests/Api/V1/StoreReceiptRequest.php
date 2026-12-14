<?php

namespace App\Http\Requests\Api\V1;

use App\Concerns\ReceiptValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * POST /api/v1/receipts (spec 002 AC-1 to AC-5, AC-50).
 */
class StoreReceiptRequest extends FormRequest
{
    use ReceiptValidationRules;

    /**
     * The types accepted in the MVP. The `receipts` table also allows `image/heic` and `image/heif` for task P11.
     */
    private const STORED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /**
     * The User must have accepted the notice for the configured provider (AC-50).
     */
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();

        return $user->hasReceiptConsent();
    }

    protected function failedAuthorization(): never
    {
        throw new HttpResponseException(response()->json([
            'message' => __('receipts.consent_required'),
            'code' => 'receipt_consent_required',
        ], 403));
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return ['file' => $this->fileRules()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->fileMessages();
    }

    /**
     * A detected type outside the stored values is refused here, before any insert (S6).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('file')) {
                return;
            }

            if (! in_array($this->storedMimeType(), self::STORED_MIME_TYPES, true)) {
                $validator->errors()->add('file', __('receipts.file.format'));
            }
        }];
    }

    public function uploadedFile(): UploadedFile
    {
        $file = $this->file('file');

        if (! $file instanceof UploadedFile) {
            throw new LogicException('The file is validated before it is read.');
        }

        return $file;
    }

    /**
     * The type detected from the content.
     *
     * Task P11 (HEIC) restores the folding of `image/heic-sequence` and `image/heif-sequence` into `image/heic` and `image/heif` here.
     */
    public function storedMimeType(): string
    {
        return (string) $this->uploadedFile()->getMimeType();
    }
}
