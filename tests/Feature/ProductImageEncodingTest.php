<?php

namespace Tests\Feature;

use App\Services\ProductImageService;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageEncodingTest extends TestCase
{
    private string $diskName;

    protected function setUp(): void
    {
        parent::setUp();

        $this->diskName = config('filesystems.product_image_disk');
        Storage::fake($this->diskName);
    }

    /** @return array{0: string, 1: string, 2: array|false} path, bytes, getimagesizefromstring() */
    private function stored(UploadedFile $file): array
    {
        $path = app(ProductImageService::class)->store($file);
        $bytes = Storage::disk($this->diskName)->get($path);

        return [$path, $bytes, getimagesizefromstring($bytes)];
    }

    private function jpegBytes(int $width, int $height): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }

    public function test_upload_is_re_encoded_to_webp(): void
    {
        [$path, , $info] = $this->stored(UploadedFile::fake()->image('rose.jpg', 600, 400));

        $this->assertStringStartsWith(ProductImageService::PREFIX.'/', $path);
        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
    }

    public function test_long_side_is_capped_at_800_px_for_both_orientations(): void
    {
        [, , $landscape] = $this->stored(UploadedFile::fake()->image('wide.jpg', 1600, 1000));
        [, , $portrait] = $this->stored(UploadedFile::fake()->image('tall.png', 1000, 1600));

        $this->assertSame([800, 500], [$landscape[0], $landscape[1]]);
        $this->assertSame([500, 800], [$portrait[0], $portrait[1]]);
    }

    public function test_small_images_are_not_upscaled(): void
    {
        [, , $info] = $this->stored(UploadedFile::fake()->image('small.jpg', 300, 200));

        $this->assertSame([300, 200], [$info[0], $info[1]]);
    }

    public function test_exif_block_is_not_kept(): void
    {
        $jpeg = $this->jpegBytes(300, 200);
        $exif = "Exif\0\0"."MM\0*\0\0\0\x08\0\0\0\0\0\0";
        $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $this->assertStringContainsString('Exif', $withExif);

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('exif_', true).'.jpg';
        file_put_contents($tmp, $withExif);

        try {
            [, $bytes] = $this->stored(new UploadedFile($tmp, 'photo.jpg', 'image/jpeg', null, true));
        } finally {
            @unlink($tmp);
        }

        $this->assertStringNotContainsString('EXIF', $bytes);
        $this->assertStringNotContainsString('Exif', $bytes);
    }

    public function test_unreadable_file_is_rejected_and_nothing_is_stored(): void
    {
        try {
            app(ProductImageService::class)->store(UploadedFile::fake()->create('broken.jpg', 10));
            $this->fail('Expected a DomainException.');
        } catch (DomainException) {
            $this->assertSame([], Storage::disk($this->diskName)->allFiles());
        }
    }
}
