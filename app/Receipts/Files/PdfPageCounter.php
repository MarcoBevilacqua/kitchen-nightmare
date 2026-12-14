<?php

namespace App\Receipts\Files;

use Imagick;
use Throwable;

/**
 * Counts the pages of a PDF without rendering it (Imagick `pingImage`, Ghostscript behind).
 */
class PdfPageCounter
{
    /**
     * The number of pages, or null when the file is not a readable PDF. The `pdf:` prefix forces the
     * PDF coder, so no other ImageMagick coder ever parses an uploaded file.
     */
    public function pages(string $path): ?int
    {
        if (! is_file($path)) {
            return null;
        }

        try {
            $image = new Imagick;
            $image->pingImage('pdf:'.$path);
            $pages = $image->getNumberImages();
            $image->clear();
        } catch (Throwable) {
            return null;
        }

        return $pages > 0 ? $pages : null;
    }
}
