<?php

namespace App\Console\Commands;

use App\Models\ReportExport;
use App\Support\StorageDisks;
use Illuminate\Console\Command;
use Throwable;

class ReportsPrune extends Command
{
    protected $signature = 'logitrack:reports-prune {--days=14 : Hapus laporan yang lebih lama dari ini (hari)}';

    protected $description = 'Menghapus laporan CSV lama beserta berkasnya';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);
        $deleted = 0;

        ReportExport::query()->where('created_at', '<', $cutoff)->chunkById(100, function ($exports) use (&$deleted) {
            foreach ($exports as $export) {
                if ($export->file_path && StorageDisks::isConfigured($export->disk)) {
                    try {
                        StorageDisks::filesystem($export->disk)->delete($export->file_path);
                    } catch (Throwable) {
                        // berkas mungkin sudah hilang; barisnya tetap dibersihkan
                    }
                }

                $export->delete();
                $deleted++;
            }
        });

        $this->info("{$deleted} laporan lebih lama dari {$days} hari dihapus.");

        return self::SUCCESS;
    }
}