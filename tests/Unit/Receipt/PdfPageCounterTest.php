<?php

namespace Tests\Unit\Receipt;

use App\Receipts\Files\PdfPageCounter;
use PHPUnit\Framework\TestCase;

/**
 * Spec 002, AC-4: `PdfPageCounter::pages(string $path): ?int`, null when the file is not a readable PDF.
 */
class PdfPageCounterTest extends TestCase
{
    private function fixture(string $name): string
    {
        return dirname(__DIR__, 2).'/Fixtures/Receipts/'.$name;
    }

    public function test_ac4_counts_the_pages_of_a_pdf(): void
    {
        $counter = new PdfPageCounter;

        $this->assertSame(1, $counter->pages($this->fixture('one-page.pdf')));
        $this->assertSame(2, $counter->pages($this->fixture('two-pages.pdf')));
    }

    public function test_ac4_an_unreadable_pdf_has_no_page_count(): void
    {
        $counter = new PdfPageCounter;

        $broken = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($broken, "%PDF-1.4\nnot really a pdf\n");

        $this->assertNull($counter->pages($broken));
        $this->assertNull($counter->pages($this->fixture('not-a-receipt.txt')));
        $this->assertNull($counter->pages($this->fixture('receipt.jpg')));
        $this->assertNull($counter->pages($this->fixture('does-not-exist.pdf')));
    }
}
