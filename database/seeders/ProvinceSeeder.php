<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProvinceSeeder extends Seeder
{
    public function __construct(private readonly ?string $path = null) {}

    /**
     * Upsert the Provinces of the CSV by ISTAT code. Never deletes (R6).
     *
     * The first line is a header and is skipped; only the first two columns (code, name) are read,
     * so `Codice,Provincia` and `istat_code,name` both work, with CRLF or LF line ends.
     */
    public function run(): void
    {
        $path = $this->path ?? database_path('fixtures/Provinces/istat_provinces.csv');
        $handle = @fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("Cannot read the Province file: {$path}");
        }

        $rows = [];
        $now = now();

        try {
            fgetcsv($handle, escape: '');

            while (($fields = fgetcsv($handle, escape: '')) !== false) {
                $code = trim((string) ($fields[0] ?? ''));
                $name = trim((string) ($fields[1] ?? ''));

                if ($code === '' && $name === '') {
                    continue;
                }

                $rows[$code] = ['istat_code' => $code, 'name' => $name, 'created_at' => $now, 'updated_at' => $now];
            }
        } finally {
            fclose($handle);
        }

        DB::table('provinces')->upsert(array_values($rows), ['istat_code'], ['name', 'updated_at']);
    }
}
