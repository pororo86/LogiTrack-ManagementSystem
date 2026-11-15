<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ShipmentResource;
use App\Models\Shipment;
use App\Models\ShipmentDestination;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ShipmentMetrics;
use App\Support\Period;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use App\Services\ReportExportService;
use Filament\Notifications\Notification;

class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Laporan';

    protected static ?string $title = 'Laporan Operasional';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.pages.reports';

    /** Format "2026-11". Nilai dari browser selalu dibersihkan oleh Period::month(). */
    public string $month = '';

    public static function canAccess(): bool
    {
        return self::can('reports.view');
    }

    public function mount(): void
    {
        $this->month = Period::month()->ym;
    }

    public function getSubheading(): ?string
    {
        return 'Analisis performa pengiriman dan produktivitas armada';
    }

        protected function getHeaderActions(): array
    {
        return [
            Action::make('queueExport')
                ->label('Buat Laporan')
                ->icon('heroicon-o-document-arrow-down')
                ->tooltip('Dibuat di latar belakang. Anda diberi tahu lewat ikon lonceng saat selesai.')
                ->visible(fn (): bool => self::can('reports.export'))
                ->action(function (): void {
                    /** @var User $user */
                    $user = Auth::user();
                    $export = app(ReportExportService::class)->request($user, $this->month);

                    if ($export->status === 'failed') {
                        Notification::make()
                            ->title('Laporan tidak dapat dibuat')
                            ->body((string) $export->error)
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Laporan sedang dibuat')
                        ->body('Anda akan menerima notifikasi (ikon lonceng) saat laporan siap diunduh.')
                        ->success()
                        ->send();
                }),

            Action::make('export')
                ->label('Unduh Cepat (CSV)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(fn (): string => route('reports.export', ['month' => Period::month($this->month)->ym]))
                ->visible(fn (): bool => self::can('reports.export')),
        ];
    }

    private static function can(string $permission): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can($permission);
    }

    /** Seluruh data halaman. Dipanggil dari Blade: $this->data(). */
    public function data(): array
    {
        $period = Period::month($this->month);
        $prev = $period->previous();
        $metrics = app(ShipmentMetrics::class);

        $cur = $metrics->forPeriod($period);
        $old = $metrics->forPeriod($prev);

        $kpi = fn (string $label, string $key, bool $upIsGood = true, bool $neutral = false, string $suffix = '') => (function () use ($label, $key, $upIsGood, $neutral, $suffix, $cur, $old) {
            $delta = ShipmentMetrics::delta($cur[$key], $old[$key]);
            $percent = $delta['percent'];

            return [
                'label' => $label,
                'value' => ($key === 'success_rate' ? number_format($cur[$key], 1, ',', '') : $cur[$key]).$suffix,
                'delta' => ShipmentMetrics::deltaText($delta),
                'tone' => $neutral || $percent === null || $percent === 0
                    ? 'neutral'
                    : (($percent > 0) === $upIsGood ? 'good' : 'bad'),
            ];
        })();

        $total = max($cur['total'], 1);
        $distribution = collect([
            ['Terkirim', 'success', '#16a34a'],
            ['Dalam Perjalanan', 'moving', '#2563eb'],
            ['Menunggu', 'waiting', '#f59e0b'],
            ['Terlambat', 'late', '#dc2626'],
            ['Gagal', 'failed', '#6b7280'],
        ])->map(fn ($r) => [
            'label' => $r[0],
            'count' => $cur[$r[1]],
            'percent' => round($cur[$r[1]] / $total * 100, 1),
            'color' => $r[2],
        ])->all();

        return [
            'label' => $period->label(),
            'prev_label' => $prev->label(),
            'kpi' => [
                $kpi('Total Pengiriman', 'total'),
                $kpi('Berhasil Terkirim', 'success'),
                $kpi('Dalam Perjalanan', 'moving', neutral: true),
                $kpi('Tingkat Keberhasilan', 'success_rate', suffix: '%'),
            ],
            'daily' => $this->daily($period),
            'distribution' => $distribution,
            'top' => $this->topCompanies($period),
            'fleet' => $this->fleet($period),
        ];
    }

    private function daily(Period $period): array
    {
        $last = $period->lastDay();
        $first = $last->copy()->subDays(6);

        $counts = Shipment::query()
            ->whereBetween('created_at', [$first->copy()->utc(), $last->copy()->endOfDay()->utc()])
            ->get(['created_at'])
            ->countBy(fn ($s) => $s->created_at->copy()->timezone(Period::TZ)->toDateString());

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $first->copy()->addDays($i);
            $days[] = [
                'label' => $day->copy()->locale('id')->translatedFormat('D'),
                'count' => (int) $counts->get($day->toDateString(), 0),
            ];
        }

        $max = max(array_column($days, 'count') ?: [0]);

        return array_map(fn ($d) => $d + ['pct' => $max > 0 ? (int) round($d['count'] / $max * 100) : 0], $days);
    }

    private function topCompanies(Period $period): array
    {
        return ShipmentDestination::query()
            ->join('shipments', 'shipments.id', '=', 'shipment_destinations.shipment_id')
            ->whereNull('shipments.deleted_at')
            ->whereBetween('shipments.created_at', [$period->start, $period->end])
            ->selectRaw('shipment_destinations.company_name as name, COUNT(DISTINCT shipments.id) as total')
            ->groupBy('shipment_destinations.company_name')
            ->orderByDesc('total')
            ->orderBy('name')
            ->limit(5)
            ->get()
            ->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->total])
            ->all();
    }

    /** Unit yang dipakai pada periode, per jenis kendaraan. */
    private function fleet(Period $period): array
    {
        $totals = Vehicle::query()->get(['id', 'type'])->countBy('type');

        $used = Shipment::query()
            ->whereBetween('created_at', [$period->start, $period->end])
            ->whereNotNull('vehicle_id')
            ->with('vehicle:id,type')
            ->get(['id', 'vehicle_id'])
            ->pluck('vehicle')
            ->filter()
            ->unique('id')
            ->countBy('type');

        return $totals->map(fn ($total, $type) => [
            'type' => $type,
            'used' => (int) $used->get($type, 0),
            'total' => (int) $total,
            'pct' => $total > 0 ? (int) round($used->get($type, 0) / $total * 100) : 0,
        ])->sortByDesc('total')->values()->all();
    }
}