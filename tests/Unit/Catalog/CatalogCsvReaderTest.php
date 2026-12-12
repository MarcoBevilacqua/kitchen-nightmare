<?php

namespace Tests\Unit\Catalog;

use App\Actions\Catalog\Import\CatalogCsvReader;
use App\Actions\Catalog\Import\CatalogImportException;
use Tests\TestCase;

/**
 * Spec 001 AC-10, R8/AC-51 and plan 3b step 3: `CatalogCsvReader::read(string $path)` returns (array or
 * generator) rows keyed by physical line number (header = 1) whose values are the raw strings of the
 * required fields `year, month, category, province_istat, product, price_min, price_max, price_avg`
 * (header names trimmed and lowercased). Other columns are ignored (they may or may not be returned).
 * Throws `CatalogImportException` for an unreadable file (message key `catalog.import.file_unreadable`)
 * (this test boots the app so the messages may use the translator) or a missing required field (`catalog.import.missing_field`, the message names the field).
 */
class CatalogCsvReaderTest extends TestCase
{
    private const HEADER = 'year,month,category,province_istat,product,price_min,price_max,price_avg';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function file(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'catalog');
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function read(string $path): array
    {
        return iterator_to_array((new CatalogCsvReader)->read($path));
    }

    public function test_ac10_reads_rows_keyed_by_physical_line_number(): void
    {
        $rows = $this->read($this->file(self::HEADER."\n2026,10,orto,072,Banane (1000 Gr),1.4,3.0,2.0\n2026,10,orto,058,Mele (1000 Gr),1,2,1.5\n"));

        $this->assertSame([2, 3], array_keys($rows));
        $this->assertSame('2026', $rows[2]['year']);
        $this->assertSame('10', $rows[2]['month']);
        $this->assertSame('orto', $rows[2]['category']);
        $this->assertSame('072', $rows[2]['province_istat']);
        $this->assertSame('Banane (1000 Gr)', $rows[2]['product']);
        $this->assertSame('1.4', $rows[2]['price_min']);
        $this->assertSame('3.0', $rows[2]['price_max']);
        $this->assertSame('2.0', $rows[2]['price_avg']);
        $this->assertSame('Mele (1000 Gr)', $rows[3]['product']);
    }

    public function test_ac10_strips_a_utf8_bom_and_accepts_windows_line_ends(): void
    {
        $rows = $this->read($this->file("\xEF\xBB\xBF".self::HEADER."\r\n2026,10,orto,072,Banane (1000 Gr),1.4,3.0,2.0\r\n"));

        $this->assertSame('2026', $rows[2]['year']);
        $this->assertSame('2.0', $rows[2]['price_avg']);
    }

    public function test_ac10_detects_the_semicolon_delimiter_from_the_header(): void
    {
        $rows = $this->read($this->file(str_replace(',', ';', self::HEADER)."\n2026;10;orto;072;Banane, Gialle (1000 Gr);1,4;3,0;2,0\n"));

        $this->assertSame('Banane, Gialle (1000 Gr)', $rows[2]['product']);
        $this->assertSame('1,4', $rows[2]['price_min']);
        $this->assertSame('2,0', $rows[2]['price_avg']);
    }

    public function test_ac10_quoted_fields_with_commas_stay_in_one_field(): void
    {
        $rows = $this->read($this->file(self::HEADER."\n2026,10,orto,072,\"Carne, Primo Taglio (1000 Gr)\",16.2,24.0,19.01\n"));

        $this->assertSame('Carne, Primo Taglio (1000 Gr)', $rows[2]['product']);
        $this->assertSame('19.01', $rows[2]['price_avg']);
    }

    public function test_ac10_converts_a_line_that_is_not_utf8_from_windows_1252(): void
    {
        $rows = $this->read($this->file(self::HEADER."\n2026,10,orto,072,Caff\xE8 (1000 Gr),1,3,2\n2026,10,orto,072,Caff\xC3\xA8 Due (1000 Gr),1,3,2\n"));

        $this->assertSame('Caffè (1000 Gr)', $rows[2]['product']);
        $this->assertSame('Caffè Due (1000 Gr)', $rows[3]['product']);
    }

    public function test_ac10_header_names_are_trimmed_and_lowercased_and_other_fields_ignored(): void
    {
        $header = 'ID, Year ,MONTH,province,category,province_istat,Product,price_min,price_max,PRICE_AVG,source_url';
        $rows = $this->read($this->file($header."\n7,2026,10,Bari,orto,072,Banane (1000 Gr),1.4,3.0,2.0,http://x\n"));

        $this->assertSame('2026', $rows[2]['year']);
        $this->assertSame('Banane (1000 Gr)', $rows[2]['product']);
        $this->assertSame('2.0', $rows[2]['price_avg']);
        $this->assertSame('072', $rows[2]['province_istat']);
    }

    public function test_ac10_blank_lines_are_ignored_and_line_numbers_stay_physical(): void
    {
        $rows = $this->read($this->file(self::HEADER."\n\n2026,10,orto,072,Banane (1000 Gr),1.4,3.0,2.0\n\n2026,10,orto,072,Mele (1000 Gr),1,3,2\n"));

        $this->assertSame([3, 5], array_keys($rows));
    }

    public function test_r8_missing_required_field_throws_naming_the_field(): void
    {
        $path = $this->file("year,month,category,province_istat,product,price_min,price_avg\n2026,10,orto,072,Banane (1000 Gr),1.4,2.0\n");

        $this->expectException(CatalogImportException::class);
        $this->expectExceptionMessage('price_max');

        $this->read($path);
    }

    public function test_r8_missing_file_throws(): void
    {
        $this->expectException(CatalogImportException::class);

        $this->read(sys_get_temp_dir().DIRECTORY_SEPARATOR.'does-not-exist-'.uniqid().'.csv');
    }
}
