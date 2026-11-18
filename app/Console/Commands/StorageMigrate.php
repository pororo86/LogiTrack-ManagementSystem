<?php

namespace App\Console\Commands;

use App\Models\ReportExport;
use App\Models\ValidationPhoto;
use App\Support\StorageDisks;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Throwable;

class StorageMigrate extends Command
{
    protected $signature = 'logitrack:storage-migrate
        {--from= : Disk asal (mis. local)}
        {--to= : Disk tujuan (mis. shared atau s3)}
        {--only=all : photos, reports, atau all}
        {--chunk=100 : Jumlah baris per putaran}
        {--dry-run : Hanya menghitung, tidak menyalin atau mengubah apa pun}
        {--delete-source : Hapus berkas asal setelah baris berpindah dan terverifikasi}';

    protected $description = 'Memindahkan foto bukti dan laporan dari satu disk ke disk lain (aman diulang)';

    /** @var array<string, int> */
    private array $stats = ['rows' => 0, 'moved' => 0, 'copied' => 0, 'skipped' => 0, 'bytes' => 0, 'failed' => 0];

    public function handle(): int
    {
        $from = trim((string) $this->option('from'));
        $to = trim((string) $this->option('to'));
        $only = (string) $this->option('only');
        $dry = (bool) $this->option('dry-run');
        $delete = (bool) $this->option('delete-source');
        $chunk = max(10, min(500, (int) $this->option('chunk')));

        if ($from === '' || $to === '') {
            $this->error('Isi --from dan --to. Contoh: php artisan logitrack:storage-migrate --from=local --to=shared');

            return self::FAILURE;
        }
        if ($from === $to) {
            $this->error('Disk asal dan tujuan sama.');

            return self::FAILURE;
        }
        foreach ([$from, $to] as $disk) {
            if (! StorageDisks::isConfigured($disk)) {
                $this->error("Disk \"{$disk}\" tidak ada di config/filesystems.php.");

                return self::FAILURE;
            }
        }
        if (! in_array($only, ['photos', 'reports', 'all'], true)) {
            $this->error('--only harus photos, reports, atau all.');

            return self::FAILURE;
        }
        if ($dry && $delete) {
            $this->warn('--delete-source diabaikan pada --dry-run.');
            $delete = false;
        }

        $src = StorageDisks::filesystem($from);
        $dst = StorageDisks::filesystem($to);

        $this->line(($dry ? '[SIMULASI] ' : '')."Memindahkan {$only} dari \"{$from}\" ke \"{$to}\"...");

        if ($only !== 'reports') {
            $this->photos($from, $to, $src, $dst, $chunk, $dry, $delete);
        }
        if ($only !== 'photos') {
            $this->reports($from, $to, $src, $dst, $chunk, $dry, $delete);
        }

        $this->newLine();
        $this->info($dry ? 'Simulasi selesai (tidak ada yang diubah).' : 'Selesai.');
        $this->table(['Hasil', 'Jumlah'], [
            [$dry ? 'Baris yang akan dipindah' : 'Baris dipindah', $this->stats['moved'].' dari '.$this->stats['rows']],
            [$dry ? 'Berkas yang akan disalin' : 'Berkas disalin', $this->stats['copied']],
            ['Berkas dilewati (sudah ada dan ukurannya sama)', $this->stats['skipped']],
            ['Total ukuran yang diperiksa', $this->bytes($this->stats['bytes'])],
            ['Gagal', $this->stats['failed']],
        ]);

        if ($this->stats['failed'] > 0) {
            $this->error('Ada baris yang gagal dan tetap berada di disk asal. Perbaiki penyebabnya, lalu jalankan lagi (aman diulang).');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function photos(string $from, string $to, FilesystemAdapter $src, FilesystemAdapter $dst, int $chunk, bool $dry, bool $delete): void
    {
        // chunkById memakai id, jadi aman walau kolom "disk" berubah di tengah jalan.
        ValidationPhoto::query()->where('disk', $from)->chunkById($chunk, function ($photos) use ($to, $src, $dst, $dry, $delete) {
            foreach ($photos as $photo) {
                $this->stats['rows']++;

                try {
                    $main = $this->transfer([$photo->file_path], $src, $dst, $dry);
                    if (! $main['ok']) {
                        $this->problem("foto #{$photo->id}", $main['reason'], $photo->file_path);

                        continue;
                    }

                    $changes = ['disk' => $to];
                    $paths = [$photo->file_path];
                    $thumb = ['copied' => 0, 'skipped' => 0, 'bytes' => 0];

                    if ($photo->thumbnail_path) {
                        $t = $this->transfer([$photo->thumbnail_path], $src, $dst, $dry);

                        if ($t['ok']) {
                            $thumb = $t;
                            $paths[] = $photo->thumbnail_path;
                        } elseif ($t['reason'] === 'missing') {
                            // Thumbnail hanya pelengkap: tanpa itu, panel memakai foto aslinya.
                            $changes['thumbnail_path'] = null;
                            $changes['processed_at'] = null;
                        } else {
                            $this->problem("thumbnail foto #{$photo->id}", $t['reason'], $photo->thumbnail_path);

                            continue;
                        }
                    }

                    foreach ([$main, $thumb] as $part) {
                        $this->stats['copied'] += $part['copied'];
                        $this->stats['skipped'] += $part['skipped'];
                        $this->stats['bytes'] += $part['bytes'];
                    }

                    // Baris baru berpindah SETELAH semua berkas terverifikasi di tujuan.
                    if (! $dry) {
                        $photo->update($changes);

                        if ($delete) {
                            $this->purge($src, $paths);
                        }
                    }

                    $this->stats['moved']++;
                } catch (Throwable $e) {
                    $this->problem("foto #{$photo->id}", 'error', $e->getMessage());
                }
            }
        });
    }

    private function reports(string $from, string $to, FilesystemAdapter $src, FilesystemAdapter $dst, int $chunk, bool $dry, bool $delete): void
    {
        ReportExport::query()->where('disk', $from)->whereNotNull('file_path')
            ->chunkById($chunk, function ($exports) use ($to, $src, $dst, $dry, $delete) {
                foreach ($exports as $export) {
                    $this->stats['rows']++;

                    try {
                        $result = $this->transfer([$export->file_path], $src, $dst, $dry);
                        if (! $result['ok']) {
                            $this->problem("laporan #{$export->id}", $result['reason'], $export->file_path);

                            continue;
                        }

                        $this->stats['copied'] += $result['copied'];
                        $this->stats['skipped'] += $result['skipped'];
                        $this->stats['bytes'] += $result['bytes'];

                        if (! $dry) {
                            $export->update(['disk' => $to]);

                            if ($delete) {
                                $this->purge($src, [$export->file_path]);
                            }
                        }

                        $this->stats['moved']++;
                    } catch (Throwable $e) {
                        $this->problem("laporan #{$export->id}", 'error', $e->getMessage());
                    }
                }
            });

        // Permintaan laporan yang belum punya berkas: pekerjaannya kelak menulis ke disk di barisnya.
        $unfinished = ReportExport::query()->where('disk', $from)->whereNull('file_path');
        if (! $dry) {
            $unfinished->update(['disk' => $to]);
        }
    }

    /**
     * Menyalin berkas ke tujuan dan memverifikasi ukurannya.
     * Berkas yang sudah ada di tujuan dengan ukuran sama dilewati (aman diulang).
     *
     * @param  string[]  $paths
     * @return array{ok: bool, reason: ?string, bytes: int, copied: int, skipped: int}
     */
    private function transfer(array $paths, FilesystemAdapter $src, FilesystemAdapter $dst, bool $dry): array
    {
        $result = ['ok' => true, 'reason' => null, 'bytes' => 0, 'copied' => 0, 'skipped' => 0];

        foreach (array_filter($paths) as $path) {
            if (! $src->exists($path)) {
                return array_merge($result, ['ok' => false, 'reason' => 'missing']);
            }

            $size = $src->size($path);
            $result['bytes'] += $size;

            if ($dst->exists($path) && $dst->size($path) === $size) {
                $result['skipped']++;

                continue;
            }

            if ($dry) {
                $result['copied']++;

                continue;
            }

            $stream = $src->readStream($path);
            if (! is_resource($stream)) {
                return array_merge($result, ['ok' => false, 'reason' => 'read_failed']);
            }

            try {
                $written = $dst->writeStream($path, $stream);
            } finally {
                fclose($stream);
            }

            if ($written === false || ! $dst->exists($path) || $dst->size($path) !== $size) {
                return array_merge($result, ['ok' => false, 'reason' => 'verify_failed']);
            }

            $result['copied']++;
        }

        return $result;
    }

    /** @param  string[]  $paths */
    private function purge(FilesystemAdapter $src, array $paths): void
    {
        try {
            $src->delete($paths);
        } catch (Throwable) {
            // sisa berkas di disk asal tidak berbahaya; boleh dibersihkan manual
        }
    }

    private function problem(string $what, ?string $reason, string $detail): void
    {
        $this->stats['failed']++;

        $text = match ($reason) {
            'missing' => 'berkas tidak ditemukan di disk asal',
            'read_failed' => 'berkas tidak dapat dibaca dari disk asal',
            'verify_failed' => 'salinan di tujuan gagal diverifikasi',
            default => 'galat',
        };

        $this->warn("  {$what}: {$text} ({$detail})");
    }

    private function bytes(int $bytes): string
    {
        return match (true) {
            $bytes >= 1_073_741_824 => number_format($bytes / 1_073_741_824, 2).' GB',
            $bytes >= 1_048_576 => number_format($bytes / 1_048_576, 1).' MB',
            $bytes >= 1024 => number_format($bytes / 1024).' KB',
            default => $bytes.' B',
        };
    }
}