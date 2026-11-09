<?php

namespace App\Services;

use App\Exceptions\ShipmentRuleException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PhotoStorageService
{
    private const ALLOWED = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

    /** Batas piksel untuk mencegah gambar "bom dekompresi". */
    private const MAX_PIXELS = 50_000_000;

    public function disk(): string
    {
        return config('logitrack.photo.disk', 'local');
    }

    /**
     * Periksa ISI file (bukan nama atau tipe kiriman klien).
     * Mengembalikan metadata untuk disimpan.
     */
    public function inspect(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $info = $path ? @getimagesize($path) : false;

        if ($info === false) {
            throw ShipmentRuleException::rejected('File foto tidak valid atau rusak. Ambil ulang foto.', 'photo_invalid');
        }

        [$width, $height] = $info;
        $mime = $info['mime'] ?? '';

        if (! isset(self::ALLOWED[$mime])) {
            throw ShipmentRuleException::rejected('Format foto harus JPEG atau PNG.', 'photo_invalid');
        }
        if ($width * $height > self::MAX_PIXELS) {
            throw ShipmentRuleException::rejected('Resolusi foto terlalu besar.', 'photo_too_large');
        }

        return [
            'mime' => $mime,
            'ext' => self::ALLOWED[$mime],
            'width' => $width,
            'height' => $height,
            'size' => $file->getSize(),
            'original_name' => Str::limit(
                preg_replace('/[^\w.\- ]/u', '_', basename($file->getClientOriginalName())),
                100,
                ''
            ),
            'exif' => $this->readExif($path, $mime),
        ];
    }

    /** Simpan dengan nama acak. Mengembalikan ['disk' => ..., 'path' => ...]. */
    public function store(UploadedFile $file, array $meta, int $shipmentId): array
    {
        $disk = $this->disk();
        $dir = sprintf('validations/%s/%d', now()->format('Y/m'), $shipmentId);
        $name = Str::uuid().'.'.$meta['ext'];

        $path = Storage::disk($disk)->putFileAs($dir, $file, $name);

        if ($path === false) {
            throw new RuntimeException('Gagal menyimpan foto ke storage.');
        }

        return ['disk' => $disk, 'path' => $path];
    }

    public function delete(array $stored): void
    {
        try {
            Storage::disk($stored['disk'])->delete($stored['path']);
        } catch (Throwable $e) {
            Log::warning('photo.cleanup_failed', ['path' => $stored['path'], 'error' => $e->getMessage()]);
        }
    }

    /** EXIF hanya informasi tambahan, bukan dasar validasi. */
    private function readExif(?string $path, string $mime): ?array
    {
        if (! $path || $mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return null;
        }

        try {
            $exif = @exif_read_data($path);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($exif)) {
            return null;
        }

        $clean = fn ($v) => Str::limit(mb_scrub(trim((string) $v)), 100, '');

        $out = array_filter([
            'make' => isset($exif['Make']) ? $clean($exif['Make']) : null,
            'model' => isset($exif['Model']) ? $clean($exif['Model']) : null,
            'taken_at' => isset($exif['DateTimeOriginal']) ? $clean($exif['DateTimeOriginal']) : null,
            'has_gps' => isset($exif['GPSLatitude']),
        ], fn ($v) => $v !== null);

        return $out ?: null;
    }
}