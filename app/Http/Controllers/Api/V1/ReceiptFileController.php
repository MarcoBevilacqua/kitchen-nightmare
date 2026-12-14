<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptFileController extends Controller
{
    /**
     * Streams the original upload from the private disk (AC-44, AC-49).
     */
    public function show(Receipt $receipt): StreamedResponse
    {
        $this->authorize('downloadFile', $receipt);

        $path = (string) $receipt->file_path;
        $disk = Storage::disk('local');

        abort_if($path === '' || ! $disk->exists($path), 404);

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $filename = 'scontrino-'.$receipt->public_id.($extension !== '' ? '.'.$extension : '');

        return new StreamedResponse(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $receipt->file_mime_type,
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
