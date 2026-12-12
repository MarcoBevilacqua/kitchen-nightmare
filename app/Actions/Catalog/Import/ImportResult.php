<?php

namespace App\Actions\Catalog\Import;

/**
 * The in-memory outcome of one import run (MVP: nothing is stored).
 */
final readonly class ImportResult
{
    /**
     * @param  list<ImportRowIssue>  $issues  skipped and warning rows in ascending line order
     */
    public function __construct(
        public ImportOutcome $outcome,
        public ?string $message = null,
        public int $rowsImported = 0,
        public int $rowsWithWarning = 0,
        public int $rowsSkipped = 0,
        public int $productsCreated = 0,
        public int $pricesCreated = 0,
        public int $pricesUpdated = 0,
        public int $pricesUnchanged = 0,
        public array $issues = [],
    ) {}

    public static function refused(string $message): self
    {
        return new self(ImportOutcome::Refused, $message);
    }

    public static function failed(string $message): self
    {
        return new self(ImportOutcome::Failed, $message);
    }
}
