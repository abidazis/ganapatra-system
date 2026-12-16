<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PrivateFileService
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    /**
     * @var array<string, string>
     */
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    /**
     * Simpan berkas bukti ke disk private dengan nama acak; ekstensi dari deteksi MIME.
     */
    public function store(UploadedFile $file, string $directory, string $field = 'proof'): string
    {
        $size = $file->getSize();

        if ($size !== false && $size > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                $field => 'Ukuran berkas maksimal 2 MB.',
            ]);
        }

        $mime = $this->detectMime($file);

        if (! isset(self::MIME_EXTENSIONS[$mime])) {
            throw ValidationException::withMessages([
                $field => 'Berkas harus berupa JPG, PNG, atau PDF.',
            ]);
        }

        $name = Str::random(40).'.'.self::MIME_EXTENSIONS[$mime];
        $path = $file->storeAs($directory, $name, 'private');

        if ($path === false) {
            throw ValidationException::withMessages([
                $field => 'Berkas gagal disimpan.',
            ]);
        }

        return $path;
    }

    public function detectMime(UploadedFile $file): string
    {
        $realPath = $file->getRealPath();

        if ($realPath === false) {
            return (string) $file->getMimeType();
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($realPath);

        return is_string($mime) ? $mime : (string) $file->getMimeType();
    }
}
