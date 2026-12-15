<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

class ImageService
{
    public const MAX_DIMENSION = 5000;

    public const MEDIUM_WIDTH = 900;

    public const THUMB_WIDTH = 400;

    private const MAX_INPUT_BYTES = 2 * 1024 * 1024;

    /**
     * Simpan gambar produk (medium 900px + thumb 400px).
     * Ekstensi file ditentukan dari MIME terdeteksi, bukan nama file pengguna.
     *
     * @return string path relatif pada disk public_uploads
     *
     * @throws ValidationException
     */
    public function storeProductImage(UploadedFile $file, int $productId): string
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'images' => 'Berkas gambar tidak valid atau gagal diunggah.',
            ]);
        }

        if ($file->getSize() > self::MAX_INPUT_BYTES) {
            throw ValidationException::withMessages([
                'images' => 'Ukuran setiap gambar maksimal 2 MB.',
            ]);
        }

        $sourcePath = $file->getPathname();
        $detectedMime = $this->detectMime($sourcePath);
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        if (! isset($allowedMimes[$detectedMime])) {
            throw ValidationException::withMessages([
                'images' => 'Format gambar harus JPG, PNG, atau WebP.',
            ]);
        }

        if ($detectedMime === 'image/webp' && ! $this->supportsWebp()) {
            throw ValidationException::withMessages([
                'images' => 'Format WebP tidak didukung oleh server ini.',
            ]);
        }

        // Cek dimensi dari header gambar SEBELUM dekode penuh (mencegah memory exhaustion).
        $dimensions = @getimagesize($sourcePath);

        if ($dimensions === false || empty($dimensions[0]) || empty($dimensions[1])) {
            throw ValidationException::withMessages([
                'images' => 'Berkas gambar tidak dapat dibaca.',
            ]);
        }

        $width = (int) $dimensions[0];
        $height = (int) $dimensions[1];

        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            throw ValidationException::withMessages([
                'images' => 'Dimensi gambar maksimal '.self::MAX_DIMENSION.'x'.self::MAX_DIMENSION.' piksel.',
            ]);
        }

        if (($dimensions['mime'] ?? null) !== $detectedMime) {
            throw ValidationException::withMessages([
                'images' => 'Tipe berkas gambar tidak dikenali.',
            ]);
        }

        $outputExtension = $this->outputExtension($detectedMime);
        $token = Str::lower(Str::random(32));
        $directory = "products/{$productId}";
        $mediumPath = "{$directory}/{$token}.{$outputExtension}";
        $thumbPath = self::thumbPath($mediumPath);
        $disk = Storage::disk('public_uploads');

        try {
            $manager = ImageManager::gd();

            // Decode terpisah untuk medium dan thumb agar metadata EXIF hilang saat re-encode.
            $mediumImage = $manager->read($sourcePath);
            $mediumImage->orient();
            $mediumImage->scaleDown(width: self::MEDIUM_WIDTH);
            $mediumData = $this->encode($mediumImage, $outputExtension, 82);

            $thumbImage = $manager->read($sourcePath);
            $thumbImage->orient();
            $thumbImage->scaleDown(width: self::THUMB_WIDTH);
            $thumbData = $this->encode($thumbImage, $outputExtension, 78);

            $disk->makeDirectory($directory);
            $disk->put($mediumPath, $mediumData);
            $disk->put($thumbPath, $thumbData);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'images' => 'Gambar tidak dapat diproses. Pastikan berkas adalah gambar yang valid.',
            ]);
        }

        return $mediumPath;
    }

    public function deleteImageFiles(string $path): void
    {
        $disk = Storage::disk('public_uploads');
        $disk->delete([$path, self::thumbPath($path)]);
    }

    public function url(string $path): string
    {
        return Storage::disk('public_uploads')->url($path);
    }

    public function thumbUrl(string $path): string
    {
        return $this->url(self::thumbPath($path));
    }

    public static function thumbPath(string $path): string
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        if ($extension === '') {
            return "{$path}-thumb";
        }

        return substr($path, 0, -strlen($extension) - 1)."-thumb.{$extension}";
    }

    public function supportsWebp(): bool
    {
        return function_exists('imagewebp')
            && defined('IMG_WEBP')
            && (imagetypes() & IMG_WEBP) !== 0;
    }

    private function detectMime(string $path): string
    {
        if (! function_exists('finfo_open')) {
            return (string) ($this->dimensionsMime($path) ?? '');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) finfo_file($finfo, $path) : '';

        if ($finfo) {
            finfo_close($finfo);
        }

        return $mime;
    }

    private function dimensionsMime(string $path): ?string
    {
        $info = @getimagesize($path);

        return is_array($info) ? ($info['mime'] ?? null) : null;
    }

    private function outputExtension(string $mime): string
    {
        if ($this->supportsWebp()) {
            return 'webp';
        }

        return $mime === 'image/png' ? 'png' : 'jpg';
    }

    private function encode(ImageInterface $image, string $extension, int $quality): string
    {
        return match ($extension) {
            'webp' => (string) $image->toWebp(quality: $quality, strip: true),
            'png' => (string) $image->toPng(),
            default => (string) $image->toJpeg(quality: $quality, strip: true),
        };
    }
}
