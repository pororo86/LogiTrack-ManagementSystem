<?php

namespace App\Jobs;

use App\Models\ValidationPhoto;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Membuat thumbnail foto bukti. Foto asli tidak diubah. */
class ProcessShipmentPhoto implements ShouldQueue
{
    use Queueable;

    public const MAX_SIDE = 480;

    public int $tries = 3;

    public int $timeout = 60;

    /** Foto yang sudah dihapus: job dibuang tanpa galat. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ValidationPhoto $photo)
    {
        $this->onQueue('default');
    }

    /** @return int[] */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(): void
    {
        $photo = $this->photo->fresh();
        if ($photo === null) {
            return;
        }

        $disk = Storage::disk($photo->disk);

        // Aman diulang: bila sudah diproses, tidak melakukan apa pun.
        if ($photo->processed_at !== null && $photo->thumbnail_path !== null && $disk->exists($photo->thumbnail_path)) {
            return;
        }

        if (! $disk->exists($photo->file_path)) {
            throw new RuntimeException("Berkas foto tidak ditemukan: {$photo->file_path}");
        }

        $source = @imagecreatefromstring((string) $disk->get($photo->file_path));
        if ($source === false) {
            throw new RuntimeException('Isi berkas bukan gambar yang dapat dibaca.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1.0, self::MAX_SIDE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $thumb = imagecreatetruecolor($newWidth, $newHeight);
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagejpeg($thumb, null, 78);
        $jpeg = (string) ob_get_clean();

        $path = dirname($photo->file_path).'/thumb_'.pathinfo($photo->file_path, PATHINFO_FILENAME).'.jpg';
        $disk->put($path, $jpeg);

        $photo->update(['thumbnail_path' => $path, 'processed_at' => now()]);

        Log::info('photo.processed', [
            'photo_id' => $photo->id, 'from' => "{$width}x{$height}", 'to' => "{$newWidth}x{$newHeight}",
        ]);
    }

    public function failed(Throwable $e): void
    {
        Log::error('photo.process_failed', ['photo_id' => $this->photo->id, 'error' => $e->getMessage()]);
    }
}