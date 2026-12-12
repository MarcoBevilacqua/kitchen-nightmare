<?php

namespace Tests\Feature\Database;

use App\Models\Province;
use Database\Seeders\ProvinceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 001, R6 and AC-29: the seeder upserts by ISTAT code from a CSV and never deletes.
 * Uses its own small fixture, never the real list.
 */
class ProvinceSeederTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = 'tests/Fixtures/Provinces/provinces.csv';

    private function seedFrom(string $path): void
    {
        (new ProvinceSeeder($path))->run();
    }

    /**
     * @return array<string, string>
     */
    private function codesToNames(): array
    {
        return Province::query()->orderBy('istat_code')->pluck('name', 'istat_code')->all();
    }

    private function writeTemp(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'prov');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $path;
    }

    public function test_ac29_seeder_inserts_the_provinces_of_the_file(): void
    {
        $this->seedFrom(base_path(self::FIXTURE));

        $this->assertSame(['058' => 'Roma', '072' => 'Bari', '201' => 'Ancona'], $this->codesToNames());
    }

    public function test_r6_rerun_renames_by_code_without_duplicates(): void
    {
        $this->seedFrom(base_path(self::FIXTURE));
        $this->seedFrom($this->writeTemp("istat_code,name\n072,Bari (nuova)\n"));

        $this->assertSame(['058' => 'Roma', '072' => 'Bari (nuova)', '201' => 'Ancona'], $this->codesToNames());
        $this->assertSame(3, Province::query()->count());
    }

    public function test_r6_seeder_never_deletes_provinces_missing_from_the_file(): void
    {
        Province::factory()->create(['istat_code' => '999', 'name' => 'Vecchia']);

        $this->seedFrom(base_path(self::FIXTURE));

        $this->assertArrayHasKey('999', $this->codesToNames());
        $this->assertSame(4, Province::query()->count());
    }

    public function test_ac29_codice_provincia_header_with_crlf_is_read(): void
    {
        $this->seedFrom($this->writeTemp("Codice,Provincia\r\n058,Roma\r\n072,Bari\r\n"));

        $this->assertSame(['058' => 'Roma', '072' => 'Bari'], $this->codesToNames());
    }

    public function test_ac29_lf_line_ends_and_extra_columns_and_blank_lines_are_accepted(): void
    {
        $this->seedFrom($this->writeTemp("Codice,Provincia,Note\n058,Roma,x\n\n072,Bari,y\n"));

        $this->assertSame(['058' => 'Roma', '072' => 'Bari'], $this->codesToNames());
    }

    public function test_ac29_the_header_is_never_inserted_as_a_province(): void
    {
        $this->seedFrom($this->writeTemp("Codice,Provincia\r\n058,Roma\r\n"));

        $this->assertDatabaseMissing('provinces', ['name' => 'Provincia']);
        $this->assertSame(1, Province::query()->count());
    }
}
