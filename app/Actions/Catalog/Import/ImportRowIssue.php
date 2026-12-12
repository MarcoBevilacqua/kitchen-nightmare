<?php

namespace App\Actions\Catalog\Import;

use App\Enums\ImportRowReason;

/**
 * A skipped or warning row of the file, as shown in the import report.
 */
final readonly class ImportRowIssue
{
    public function __construct(
        public int $line,
        public string $product,
        public string $provinceCode,
        public ImportRowReason $reason,
    ) {}
}
