<?php

namespace App\Receipts\Extraction\Claude;

/**
 * The bytes that are sent to Claude: a metadata-free JPEG or the original PDF.
 */
final readonly class PreparedFile
{
    public function __construct(
        #[\SensitiveParameter]
        public string $contents,
        public string $mimeType,
    ) {}
}
