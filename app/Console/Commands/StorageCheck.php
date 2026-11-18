<?php

namespace App\Console\Commands;

use App\Models\ReportExport;
use App\Models\ValidationPhoto;
use App\Support\StorageDisks;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

class StorageCheck extends Command
{
    protected $signature = 'logitrack:storage-check';

    protected $description = 'Memeriksa disk foto dan laporan (tulis, baca, hapus) serta data yang menunjuk ke disk lain';

    public function handle(): int
    {
        $problems = [];
        $warnings = [];

        $targets = ['Foto bukti' => StorageDisks::photos(), 'Laporan' => StorageDisks::reports()];
        $rows = [];

        foreach ($targets as $label => $disk) {
            $info = StorageDisks::isConfigured($disk)
                ? StorageDisks::describe($disk)
                : ['driver' => '?', 'location' => '-', 'shared' => false];

            [$ok, $message] = $this->probe($disk);

            $rows[] = [$label, $disk, $info['driver'], $info['location'], $info['shared'] ? 'ya' : 'tidak', $ok ? 'OK' : 'GAGAL'];
            $this->line("{$label} (disk \"{$disk}\"): {$message}");

            if (! $ok) {
                $problems[] = "{$label}: {$message}";
            } elseif (app()->environment('production') && ! $info['shared']) {
                $warnings[] = "{$label}: disk \"{$disk}\" bersifat lokal per instance. Bila lebih dari satu instance Laravel "
                    .'berjalan, gunakan disk bersama (SHARED_STORAGE_PATH di luar folder rilis, atau S3).';
            }
        }

        $this->newLine();
        $this->table(['Fungsi', 'Disk', 'Jenis', 'Lokasi', 'Dibagi antar instance', 'Uji'], $rows);

        // Data yang sudah tersimpan: di disk mana?
        $usage = [];

        foreach (ValidationPhoto::query()
            ->selectRaw('disk, COUNT(*) as total, COALESCE(SUM(file_size), 0) as bytes')
            ->groupBy('disk')
            ->orderBy('disk')
            ->get() as $r) {
            $usage[] = ['Foto', $r->disk, (int) $r->total, $this->bytes((int) $r->bytes)];
            $this->audit((string) $r->disk, 'foto', (int) $r->total, StorageDisks::photos(), $problems, $warnings);
        }

        foreach (ReportExport::query()
            ->whereNotNull('file_path')
            ->selectRaw('disk, COUNT(*) as total')
            ->groupBy('disk')
            ->orderBy('disk')
            ->get() as $r) {
            $usage[] = ['Laporan', $r->disk, (int) $r->total, '-'];
            $this->audit((string) $r->disk, 'laporan', (int) $r->total, StorageDisks::reports(), $problems, $warnings);
        }

        if ($usage !== []) {
            $this->newLine();
            $this->line('Data tersimpan menurut database:');
            $this->table(['Jenis', 'Disk', 'Jumlah berkas', 'Ukuran foto'], $usage);
        }

        foreach ($warnings as $warning) {
            $this->warn($warning);
        }
        foreach ($problems as $problem) {
            $this->error($problem);
        }

        if ($problems === []) {
            $this->info('Penyimpanan siap dipakai.');
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{0: bool, 1: string} */
    private function probe(string $disk): array
    {
        if (! StorageDisks::isConfigured($disk)) {
            return [false, "disk \"{$disk}\" tidak ada di config/filesystems.php"];
        }

        try {
            $fs = StorageDisks::filesystem($disk);
            $path = 'healthcheck/'.Str::uuid().'.txt';
            $payload = 'logitrack-'.Str::random(32);

            $started = microtime(true);

            if ($fs->put($path, $payload) === false) {
                return [false, 'gagal menulis berkas uji'];
            }

            $read = $fs->get($path);
            $size = $fs->size($path);
            $fs->delete($path);
            $ms = (int) round((microtime(true) - $started) * 1000);

            if ($read !== $payload || $size !== strlen($payload)) {
                return [false, 'isi yang dibaca berbeda dari yang ditulis'];
            }
            if ($fs->exists($path)) {
                return [false, 'berkas uji tidak terhapus'];
            }

            return [true, "tulis, baca, hapus berhasil ({$ms} ms)"];
        } catch (Throwable $e) {
            return [false, $e->getMessage()];
        }
    }

    /**
     * @param  string[]  $problems
     * @param  string[]  $warnings
     */
    private function audit(string $disk, string $what, int $total, string $active, array &$problems, array &$warnings): void
    {
        if (! StorageDisks::isConfigured($disk)) {
            $problems[] = "{$total} {$what} menunjuk disk \"{$disk}\" yang tidak ada di konfigurasi: berkas itu tidak dapat dibuka. "
                .'Tambahkan disknya di config/filesystems.php dan .env.';

            return;
        }

        if ($disk !== $active) {
            $warnings[] = "{$total} {$what} ada di disk \"{$disk}\" (disk aktif sekarang: \"{$active}\"). Tetap dapat dibuka; "
                .'pindahkan dengan: php artisan logitrack:storage-migrate --from='.$disk.' --to='.$active;
        }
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