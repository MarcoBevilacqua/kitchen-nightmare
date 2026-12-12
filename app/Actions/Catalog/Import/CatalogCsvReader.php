<?php

namespace App\Actions\Catalog\Import;

use Generator;

/**
 * Reads the MIMIT CSV layout (spec 001 AC-10, R8): UTF-8 BOM stripped, `,` or `;` detected from the header,
 * lines that are not valid UTF-8 converted from Windows-1252, header names trimmed and lowercased, blank
 * lines ignored. Rows are keyed by their physical line number (header = 1). Each record must fit on one line.
 */
class CatalogCsvReader
{
    /**
     * @var list<string>
     */
    public const REQUIRED_FIELDS = ['year', 'month', 'category', 'province_istat', 'product', 'price_min', 'price_max', 'price_avg'];

    /**
     * @return Generator<int, array<string, string>>
     *
     * @throws CatalogImportException
     */
    public function read(string $path): Generator
    {
        $handle = is_file($path) ? @fopen($path, 'rb') : false;

        if ($handle === false) {
            throw new CatalogImportException(__('catalog.import.file_unreadable'));
        }

        try {
            $header = $this->nextLine($handle);

            if ($header === null) {
                throw new CatalogImportException(__('catalog.import.missing_field', ['field' => self::REQUIRED_FIELDS[0]]));
            }

            $header = (string) preg_replace('/^\xEF\xBB\xBF/', '', $header);
            $delimiter = substr_count($header, ';') > substr_count($header, ',') ? ';' : ',';
            $names = array_map(fn (?string $name): string => mb_strtolower(trim((string) $name)), str_getcsv($header, $delimiter, '"', ''));

            foreach (self::REQUIRED_FIELDS as $field) {
                if (! in_array($field, $names, true)) {
                    throw new CatalogImportException(__('catalog.import.missing_field', ['field' => $field]));
                }
            }

            $lineNumber = 1;

            while (($line = $this->nextLine($handle)) !== null) {
                $lineNumber++;

                if (trim($line) === '') {
                    continue;
                }

                $values = str_getcsv($line, $delimiter, '"', '');
                $row = [];

                foreach ($names as $index => $name) {
                    $row[$name] = (string) ($values[$index] ?? '');
                }

                yield $lineNumber => $row;
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function nextLine($handle): ?string
    {
        $line = fgets($handle);

        if ($line === false) {
            return null;
        }

        $line = rtrim($line, "\r\n");

        return mb_check_encoding($line, 'UTF-8') ? $line : mb_convert_encoding($line, 'UTF-8', 'Windows-1252');
    }
}
