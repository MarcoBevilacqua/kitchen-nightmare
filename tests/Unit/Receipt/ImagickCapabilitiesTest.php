<?php

namespace Tests\Unit\Receipt;

use Imagick;
use ImagickException;
use PHPUnit\Framework\TestCase;

/**
 * Plan section 7: the runtime image (dev container and production) must read HEIC, HEIF and PDF with
 * Imagick, because the upload accepts them (AC-1) and extraction converts them (A5). HEIC is out of the MVP (R8, task P11), but its coders stay checked.
 */
class ImagickCapabilitiesTest extends TestCase
{
    public function test_imagick_lists_the_receipt_formats(): void
    {
        $formats = Imagick::queryFormats();

        foreach (['JPEG', 'PNG', 'WEBP', 'HEIC', 'HEIF', 'PDF'] as $format) {
            $this->assertContains($format, $formats, "Imagick has no {$format} coder");
        }
    }

    public function test_imagick_reads_a_pdf_through_ghostscript(): void
    {
        $image = new Imagick;
        $image->setResolution(36, 36);
        $image->readImage('pdf:'.dirname(__DIR__, 2).'/Fixtures/Receipts/one-page.pdf[0]');

        $this->assertGreaterThan(0, $image->getImageWidth());
    }

    public function test_imagick_decodes_a_heic_photo(): void
    {
        try {
            $image = new Imagick(dirname(__DIR__, 2).'/Fixtures/Receipts/receipt.heic');
        } catch (ImagickException $e) {
            if (str_contains($e->getMessage(), 'Unsupported codec')) {
                $this->markTestSkipped('Task P11: HEIC is out of the MVP (spec 002 R8); libheif has no HEVC decoder here (libheif-plugin-libde265 missing), so iPhone HEIC photos cannot be decoded. '.$e->getMessage());
            }

            throw $e;
        }

        $this->assertSame(128, $image->getImageWidth());
        $this->assertSame(192, $image->getImageHeight());
    }
}
