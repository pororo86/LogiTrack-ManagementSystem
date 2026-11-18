<?php

namespace App\Services;

use App\Jobs\GenerateShipmentReport;
use App\Models\ReportExport;
use App\Models\User;
use App\Support\Background;
use App\Support\Period;

class ReportExportService
{
    /**
     * Membuat permintaan laporan dan mengantrekannya.
     * Permintaan yang sama yang masih berjalan dipakai ulang (tidak menumpuk).
     */
    public function request(User $user, ?string $month): ReportExport
    {
        $ym = Period::month($month)->ym;

        $running = ReportExport::where('user_id', $user->id)
            ->where('month', $ym)
            ->whereIn('status', ['pending', 'processing'])
            ->where('created_at', '>=', now()->subMinutes(30))   // yang lebih lama dianggap macet
            ->latest('id')
            ->first();

        if ($running !== null) {
            return $running;
        }

        $export = ReportExport::create([
            'user_id' => $user->id,
            'month' => $ym,
            'status' => 'pending',
            'disk' => config('logitrack.report.disk', 'local'),
        ]);

        $queued = Background::dispatch('report.generate', fn () => GenerateShipmentReport::dispatch($export));

        if (! $queued) {
            $export->update([
                'status' => 'failed',
                'error' => 'Antrean tidak tersedia. Coba lagi sebentar lagi, atau gunakan Unduh Cepat.',
            ]);
        }

        return $export->refresh();
    }
}