<?php

namespace App\Receipts\Extraction\Claude;

use App\Enums\ReceiptFailureReason;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use Imagick;
use ImagickException;
use ImagickPixel;

/**
 * Re-encodes an upload to a metadata-free JPEG before it leaves the server (R14: EXIF may hold GPS).
 * Orientation is applied, transparency is flattened on white, the long edge is capped and never enlarged.
 * A PDF is returned untouched.
 */
class ReceiptImagePreparer
{
    private const CODERS = [
        'image/jpeg' => 'jpeg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function prepare(string $absolutePath, string $mimeType): PreparedFile
    {
        if ($mimeType === 'application/pdf') {
            $contents = file_get_contents($absolutePath);

            if ($contents === false) {
                throw new PermanentExtractionException(ReceiptFailureReason::Unreadable, 'The receipt file cannot be read.');
            }

            return new PreparedFile($contents, 'application/pdf');
        }

        $coder = self::CODERS[$mimeType] ?? null;

        if ($coder === null) {
            throw new PermanentExtractionException(ReceiptFailureReason::Unreadable, 'Unsupported receipt image type.');
        }

        try {
            return new PreparedFile($this->toJpeg($coder, $absolutePath), 'image/jpeg');
        } catch (ImagickException $e) {
            throw new PermanentExtractionException(ReceiptFailureReason::Unreadable, 'The receipt image cannot be decoded.', $e);
        }
    }

    /**
     * @throws ImagickException
     */
    private function toJpeg(string $coder, string $absolutePath): string
    {
        $image = new Imagick;
        $image->setBackgroundColor(new ImagickPixel('white'));
        // The explicit coder keeps ImageMagick from guessing the format from the file name or content.
        $image->readImage("{$coder}:{$absolutePath}");
        $image->setIteratorIndex(0);

        $image = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
        $image->autoOrient();
        $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);

        $edge = max(1, (int) config('receipts.claude.max_image_edge'));
        $width = $image->getImageWidth();
        $height = $image->getImageHeight();
        $longest = max($width, $height);

        if ($longest > $edge) {
            $scale = $edge / $longest;
            $image->resizeImage(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), Imagick::FILTER_LANCZOS, 1);
        }

        $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
        $image->setImageFormat('jpeg');
        $image->setImageCompression(Imagick::COMPRESSION_JPEG);
        $image->setImageCompressionQuality(85);
        $image->stripImage();

        return $image->getImageBlob();
    }
}
