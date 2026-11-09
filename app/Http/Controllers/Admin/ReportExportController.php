<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\User;
use App\Support\Period;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless($user !== null && $user->can('reports.export'), 403);

        $period = Period::month($request->query('month'));

        return response()->streamDownload(function () use ($period) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8

            $this->row($out, [
                'No. Pengiriman', 'Perusahaan Pengirim', 'Tujuan', 'Driver', 'Kendaraan', 'Status',
                'Kategori Gagal', 'Dibuat (WIB)', 'Berangkat (WIB)', 'Selesai (WIB)', 'Durasi (menit)',
            ]);

            Shipment::query()
                ->whereBetween('created_at', [$period->start, $period->end])
                ->with(['driver.user', 'vehicle', 'destinations'])
                ->chunkById(500, function ($chunk) use ($out) {
                    foreach ($chunk as $s) {
                        $this->row($out, [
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
                    }
                });

            fclose($out);
        }, 'laporan-pengiriman-'.$period->ym.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function row($out, array $cells): void
    {
        fputcsv($out, array_map([self::class, 'safe'], $cells), ',', '"', '\\');
    }

    /** Cegah CSV injection: sel yang diawali = + - @ dibaca Excel sebagai rumus. */
    public static function safe(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    private function wib($time): ?string
    {
        return $time?->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i');
    }
}