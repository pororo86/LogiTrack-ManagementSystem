<?php

namespace App\Services;

use App\Models\Shipment;
use App\Support\Period;

class ShipmentReportExporter
{
    private const HEADERS = [
        'No. Pengiriman', 'Perusahaan Pengirim', 'Tujuan', 'Driver', 'Kendaraan', 'Status',
        'Kategori Gagal', 'Dibuat (WIB)', 'Berangkat (WIB)', 'Selesai (WIB)', 'Durasi (menit)',
    ];

    /**
     * Menulis laporan CSV ke aliran yang sudah terbuka. Mengembalikan jumlah baris data.
     *
     * @param  resource  $stream
     */
    public function write($stream, Period $period): int
    {
        fwrite($stream, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
        $this->row($stream, self::HEADERS);

        $count = 0;

        Shipment::query()
            ->whereBetween('created_at', [$period->start, $period->end])
            ->with(['driver.user', 'vehicle', 'destinations'])
            ->chunkById(500, function ($chunk) use ($stream, &$count) {
                foreach ($chunk as $s) {
                    $this->row($stream, [
                        $s->shipment_number,
                        $s->company_name,
                        $s->destinations->pluck('company_name')->implode('; '),
                        $s->driver?->user?->name,
                        $s->vehicle?->plate_number,
                        $s->status->getLabel(),
                        $s->failure_category?->getLabel(),
                        $this->wib($s->created_at),
                        $this->wib($s->start_time),
                        $this->wib($s->completed_at),
                        ($s->start_time && $s->completed_at)
                            ? (int) round($s->start_time->diffInMinutes($s->completed_at))
                            : null,
                    ]);
                    $count++;
                }
            });

        return $count;
    }

    /** Cegah CSV injection: sel yang diawali = + - @ dibaca Excel sebagai rumus. */
    public static function safe(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    private function row($stream, array $cells): void
    {
        fputcsv($stream, array_map([self::class, 'safe'], $cells), ',', '"', '\\');
    }

    private function wib($time): ?string
    {
        return $time?->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i');
    }
}