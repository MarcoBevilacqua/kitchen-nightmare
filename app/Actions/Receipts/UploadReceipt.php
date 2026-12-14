<?php

namespace App\Actions\Receipts;

use App\Enums\ReceiptStatus;
use App\Jobs\ExtractReceipt;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores the uploaded file privately, creates the Receipt `processing` and queues its extraction (AC-1).
 */
class UploadReceipt
{
    /**
     * @param  string  $mimeType  the detected type, already normalised to one of the six stored values
     */
    public function __invoke(User $user, UploadedFile $file, string $mimeType): Receipt
    {
        $publicId = Str::lower((string) Str::ulid());
        $extension = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/heic' => 'heic',
            'image/heif' => 'heif',
            default => 'pdf',
        };

        $disk = Storage::disk('local');
        $path = $disk->putFileAs("users/{$user->id}/receipts", $file, "{$publicId}.{$extension}");

        if ($path === false) {
            throw new \RuntimeException('The receipt file could not be stored.');
        }

        try {
            $receipt = DB::transaction(function () use ($user, $file, $mimeType, $path, $publicId): Receipt {
                $receipt = new Receipt([
                    'user_id' => $user->id,
                    'status' => ReceiptStatus::Processing,
                    'file_path' => $path,
                    'file_mime_type' => $mimeType,
                    'file_size' => (int) $file->getSize(),
                ]);
                $receipt->public_id = $publicId;
                $receipt->save();

                return $receipt;
            });
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }

        ExtractReceipt::dispatch($receipt)->afterCommit();

        return $receipt;
    }
}
