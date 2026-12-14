<?php

namespace Tests\Unit\Receipt;

use App\Enums\ReceiptFailureReason;
use App\Receipts\Extraction\Claude\PreparedFile;
use App\Receipts\Extraction\Claude\ReceiptImagePreparer;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use Imagick;
use ImagickPixel;
use Tests\TestCase;

/**
 * Spec 002 plan 4b / R14: images are re-encoded to a metadata-free JPEG (EXIF may hold GPS), orientation applied,
 * long edge capped; PDFs pass through. HEIC/HEIF are out of the MVP (task P11) and not tested here.
 *
 * Assumed API: `ReceiptImagePreparer::prepare(string $absolutePath, string $mimeType): PreparedFile`,
 * `PreparedFile(string $contents, string $mimeType)` (readonly; mimeType is image/jpeg or application/pdf).
 */
class ReceiptImagePreparerTest extends TestCase
{
    /** @var list<string> */
    private array $temp = [];

    protected function tearDown(): void
    {
        foreach ($this->temp as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function fixture(string $name): string
    {
        return base_path("tests/Fixtures/Receipts/{$name}");
    }

    private function tempPath(string $extension): string
    {
        return $this->temp[] = sys_get_temp_dir().'/prep-'.bin2hex(random_bytes(6)).'.'.$extension;
    }

    /**
     * Inserts a minimal EXIF APP1 segment (big-endian TIFF with one Orientation entry), followed by `$extra` payload bytes.
     */
    private function injectExif(string $path, int $orientation, string $extra = ''): void
    {
        $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01".pack('n', $orientation)."\0\0\0\0\0\0".$extra;
        $jpeg = (string) file_get_contents($path);

        file_put_contents($path, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));
    }

    private function prepare(string $path, string $mime): PreparedFile
    {
        return (new ReceiptImagePreparer)->prepare($path, $mime);
    }

    private function decode(PreparedFile $file): Imagick
    {
        $image = new Imagick;
        $image->readImageBlob($file->contents);

        return $image;
    }

    public function test_r14_metadata_is_stripped_from_a_jpeg(): void
    {
        $source = new Imagick;
        $source->newImage(100, 50, new ImagickPixel('white'));
        $source->setImageFormat('jpeg');
        $source->setImageProperty('comment', 'secret-gps-comment');
        $source->profileImage('xmp', '<x:xmpmeta>secret-xmp-payload</x:xmpmeta>');
        $path = $this->tempPath('jpg');
        $source->writeImage($path);
        $this->injectExif($path, 1, 'secret-exif-payload');

        $this->assertStringContainsString('secret-xmp-payload', (string) file_get_contents($path), 'test setup: the source must carry metadata');

        $prepared = $this->prepare($path, 'image/jpeg');

        $this->assertSame('image/jpeg', $prepared->mimeType);
        $this->assertStringStartsWith("\xFF\xD8", $prepared->contents);
        $this->assertStringNotContainsString('secret', $prepared->contents);
        $this->assertSame([], $this->decode($prepared)->getImageProfiles('*', false));
    }

    public function test_r14_png_and_webp_become_jpeg(): void
    {
        foreach (['receipt.png' => 'image/png', 'receipt.webp' => 'image/webp', 'receipt.jpg' => 'image/jpeg'] as $name => $mime) {
            $prepared = $this->prepare($this->fixture($name), $mime);

            $this->assertSame('image/jpeg', $prepared->mimeType, $name);
            $this->assertStringStartsWith("\xFF\xD8", $prepared->contents, $name);
            $this->assertSame('JPEG', $this->decode($prepared)->getImageFormat(), $name);
        }
    }

    public function test_r14_orientation_is_applied_and_the_tag_removed(): void
    {
        $source = new Imagick;
        $source->newImage(100, 50, new ImagickPixel('white'));
        $source->setImageFormat('jpeg');
        $path = $this->tempPath('jpg');
        $source->writeImage($path);
        $this->injectExif($path, 6);
        $this->assertSame(Imagick::ORIENTATION_RIGHTTOP, (new Imagick($path))->getImageOrientation(), 'test setup: the source must carry the orientation');

        $image = $this->decode($this->prepare($path, 'image/jpeg'));

        $this->assertSame(50, $image->getImageWidth());
        $this->assertSame(100, $image->getImageHeight());
        $this->assertContains($image->getImageOrientation(), [Imagick::ORIENTATION_UNDEFINED, Imagick::ORIENTATION_TOPLEFT]);
    }

    public function test_r14_long_edge_is_capped_to_the_configured_maximum_keeping_the_ratio(): void
    {
        config(['receipts.claude.max_image_edge' => 800]);

        $source = new Imagick;
        $source->newImage(3000, 1000, new ImagickPixel('white'));
        $source->setImageFormat('png');
        $path = $this->tempPath('png');
        $source->writeImage($path);

        $image = $this->decode($this->prepare($path, 'image/png'));

        $this->assertSame(800, $image->getImageWidth());
        $this->assertEqualsWithDelta(267, $image->getImageHeight(), 1);
    }

    public function test_r14_small_images_are_not_enlarged(): void
    {
        $original = new Imagick($this->fixture('receipt.jpg'));

        $image = $this->decode($this->prepare($this->fixture('receipt.jpg'), 'image/jpeg'));

        $this->assertSame($original->getImageWidth(), $image->getImageWidth());
        $this->assertSame($original->getImageHeight(), $image->getImageHeight());
    }

    public function test_r14_transparent_png_is_flattened_on_white(): void
    {
        $source = new Imagick;
        $source->newImage(20, 20, new ImagickPixel('transparent'));
        $source->setImageFormat('png');
        $path = $this->tempPath('png');
        $source->writeImage($path);

        $image = $this->decode($this->prepare($path, 'image/png'));
        $pixel = $image->getImagePixelColor(5, 5)->getColor();

        $this->assertGreaterThan(240, $pixel['r']);
        $this->assertGreaterThan(240, $pixel['g']);
        $this->assertGreaterThan(240, $pixel['b']);
    }

    public function test_r14_a_pdf_is_passed_through_unchanged(): void
    {
        $prepared = $this->prepare($this->fixture('one-page.pdf'), 'application/pdf');

        $this->assertSame('application/pdf', $prepared->mimeType);
        $this->assertSame(file_get_contents($this->fixture('one-page.pdf')), $prepared->contents);
    }

    public function test_ac21_an_undecodable_image_is_a_permanent_unreadable_failure(): void
    {
        try {
            $this->prepare($this->fixture('not-a-receipt.txt'), 'image/jpeg');
            $this->fail('Expected PermanentExtractionException');
        } catch (PermanentExtractionException $e) {
            $this->assertSame(ReceiptFailureReason::Unreadable, $e->reason);
        }
    }
}
