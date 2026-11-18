<?php

namespace App\Jobs;

use App\Models\ReportExport;
use App\Services\ShipmentReportExporter;
use App\Support\Period;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Membuat laporan CSV di latar belakang, lalu memberi tahu pemintanya. */
class GenerateShipmentReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public ReportExport $export)
    {
        $this->onQueue('low');
    }

    /** @return int[] */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(ShipmentReportExporter $exporter): void
    {
        $export = $this->export->fresh();

        // Aman diulang: laporan yang sudah jadi tidak dibuat lagi.
        if ($export === null || $export->status === 'done') {
            return;
        }

        $export->update(['status' => 'processing', 'error' => null, 'started_at' => now()]);

        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new RuntimeException('Tidak dapat membuat berkas sementara.');
        }

        try {
            $rows = $exporter->write($stream, Period::month($export->month));
            rewind($stream);

            $path = sprintf('reports/%s/%s.csv', now()->format('Y/m'), Str::uuid());

            if (Storage::disk($export->disk)->put($path, $stream) === false) {
                throw new RuntimeException('Gagal menyimpan berkas laporan.');
            }
        } finally {
            fclose($stream);
        }

        $export->update([
            'status' => 'done',
            'file_path' => $path,
            'row_count' => $rows,
            'finished_at' => now(),
        ]);

        $label = Period::month($export->month)->label();
        $this->tell(
            $export,
            'Laporan siap diunduh',
            "Laporan pengiriman {$label} ({$rows} baris) sudah selesai dibuat.",
            true,
        );
    }

    /** Dipanggil setelah semua percobaan gagal. */
    public function failed(Throwable $e): void
    {
        $export = $this->export->fresh();
        if ($export === null) {
            return;
        }

        $export->update([
            'status' => 'failed',
            'error' => Str::limit($e->getMessage(), 500, ''),
            'finished_at' => now(),
        ]);

        $this->tell($export, 'Laporan gagal dibuat', 'Terjadi masalah saat membuat laporan. Coba buat ulang.', false);
    }

    private function tell(ReportExport $export, string $title, string $body, bool $ok): void
    {
        $user = $export->user;
        if ($user === null) {
            return;
        }

        $notification = Notification::make()
            ->title($title)
            ->body($body)
            ->icon($ok ? 'heroicon-o-document-arrow-down' : 'heroicon-o-exclamation-triangle')
            ->iconColor($ok ? 'success' : 'danger');

        if ($ok) {
            $notification->actions([
                Action::make('download')
                    ->label('Unduh')
                    ->button()
                    ->url(route('reports.exports.download', $export, false)),
            ]);
        }

        $notification->sendToDatabase($user);
    }

        /** @return string[] */
    public function tags(): array
    {
        return ['report', 'month:'.$this->export->month];
    }
}