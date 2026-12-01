<?php

namespace App\Services;

use DomainException;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Single place that knows where product photos live (object storage).
 * Paths saved before the move (e.g. "products/x.jpg" on the container disk)
 * are "legacy": they no longer exist anywhere, so they resolve to no URL
 * and the UI shows the placeholder.
 *
 * Every new upload is re-encoded to WebP (see toWebp), so photos stored
 * before this change keep their old extension and keep working.
 */
class ProductImageService
{
    /** Folder of every photo stored on the object-storage disk. */
    public const PREFIX = 'product-images';

    /** Longest side of a stored photo in pixels. Smaller photos are never upscaled. */
    public const MAX_SIDE = 800;

    private const WEBP_QUALITY = 82;

    public function disk(): Filesystem
    {
        return \Illuminate\Support\Facades\Storage::disk(config('filesystems.product_image_disk'));
    }

    public function store(UploadedFile $file): string
    {
        $path = self::PREFIX.'/'.Str::uuid().'.webp';

        try {
            $saved = $this->disk()->put($path, $this->toWebp($file), ['mimetype' => 'image/webp']);
        } catch (Throwable $e) {
            report($e);
            $saved = false;
        }

        if (! $saved) {
            throw new DomainException('Image upload failed. Please try again.');
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if (! $this->isManaged($path)) {
            return;
        }

        try {
            $this->disk()->delete($path);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function isManaged(?string $path): bool
    {
        return filled($path) && str_starts_with($path, self::PREFIX.'/');
    }

    public function url(?string $path): ?string
    {
        return $this->isManaged($path) ? $this->disk()->url($path) : null;
    }

    /**
     * Decode, fix the camera orientation, scale down and encode as WebP.
     * Re-encoding on a fresh canvas drops EXIF and every other metadata block.
     */
    private function toWebp(UploadedFile $file): string
    {
        if (! function_exists('imagewebp')) {
            throw new RuntimeException('GD was built without WebP support.');
        }

        $realPath = $file->getRealPath();
        $contents = $realPath ? file_get_contents($realPath) : false;
        $source = $contents === false ? false : @imagecreatefromstring($contents);

        if (! $source) {
            throw new RuntimeException('The uploaded file is not a readable image.');
        }

        $source = $this->applyOrientation($source, (string) $realPath);

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $encoded = imagewebp($canvas, null, self::WEBP_QUALITY);
        $bytes = (string) ob_get_clean();

        if (! $encoded || $bytes === '') {
            throw new RuntimeException('WebP encoding failed.');
        }

        return $bytes;
    }

    /** Phone photos carry a rotation in EXIF. Apply it before the tag is dropped. */
    private function applyOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
