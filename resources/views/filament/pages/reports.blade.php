@php
    $d = $this->data();
    $tone = ['good' => '#16a34a', 'bad' => '#dc2626', 'neutral' => '#6b7280'];
@endphp

<x-filament-panels::page>
    <div style="display:flex; align-items:center; gap:.75rem; flex-wrap:wrap;">
        <span style="font-size:.85rem; opacity:.75;">Periode Laporan</span>
        <div style="min-width:220px;">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="month">
                    @foreach (\App\Filament\Resources\ShipmentResource::monthOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:1rem;">
        @foreach ($d['kpi'] as $k)
            <x-filament::section>
                <div style="font-size:.8rem; opacity:.7;">{{ $k['label'] }}</div>
                <div style="display:flex; align-items:baseline; justify-content:space-between; gap:.5rem;">
                    <span style="font-size:1.9rem; font-weight:700;">{{ $k['value'] }}</span>
                    <span style="font-size:.8rem; font-weight:600; color:{{ $tone[$k['tone']] }};">{{ $k['delta'] }}</span>
                </div>
                <div style="font-size:.72rem; opacity:.6;">dibanding {{ $d['prev_label'] }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:1rem;">
        <x-filament::section heading="Tren Pengiriman Harian" description="Jumlah pengiriman dibuat dalam 7 hari terakhir pada periode ini">
            <div style="display:flex; align-items:flex-end; gap:.6rem; height:200px;">
                @foreach ($d['daily'] as $day)
                    <div style="flex:1; height:100%; display:flex; flex-direction:column; align-items:center; justify-content:flex-end;">
                        <span style="font-size:.72rem; margin-bottom:.2rem;">{{ $day['count'] }}</span>
                        <div style="width:100%; max-width:46px; height:{{ $day['pct'] * 0.75 }}%; min-height:{{ $day['count'] > 0 ? 4 : 1 }}px; background:#2563eb; border-radius:6px 6px 0 0; opacity:{{ $loop->last ? 1 : .55 }};"></div>
                        <span style="font-size:.72rem; opacity:.7; margin-top:.3rem;">{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Distribusi Status" description="Komposisi seluruh pengiriman pada {{ $d['label'] }}">
            @foreach ($d['distribution'] as $row)
                <div style="margin-bottom:.8rem;">
                    <div style="display:flex; justify-content:space-between; font-size:.85rem; margin-bottom:.25rem;">
                        <span>{{ $row['label'] }}</span>
                        <span><strong>{{ $row['count'] }}</strong> &middot; {{ number_format($row['percent'], 1, ',', '') }}%</span>
                    </div>
                    <div style="height:.5rem; border-radius:9999px; background:rgba(128,128,128,.2); overflow:hidden;">
                        <div style="height:100%; width:{{ $row['percent'] }}%; background:{{ $row['color'] }};"></div>
                    </div>
                </div>
            @endforeach
        </x-filament::section>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:1rem;">
        <x-filament::section heading="Perusahaan Tujuan Teratas">
            @forelse ($d['top'] as $row)
                <div style="display:flex; justify-content:space-between; gap:1rem; padding:.55rem 0; border-top:{{ $loop->first ? '0' : '1px solid rgba(128,128,128,.25)' }}; font-size:.88rem;">
                    <span>{{ $row['name'] }}</span>
                    <strong>{{ $row['count'] }} pengiriman</strong>
                </div>
            @empty
                <p style="opacity:.7; font-size:.85rem;">Belum ada data pada periode ini.</p>
            @endforelse
        </x-filament::section>

        <x-filament::section heading="Produktivitas Armada" description="Unit yang dipakai pada periode ini">
            @forelse ($d['fleet'] as $row)
                <div style="margin-bottom:.8rem;">
                    <div style="display:flex; justify-content:space-between; font-size:.85rem; margin-bottom:.25rem;">
                        <span>{{ $row['type'] }}</span>
                        <span>{{ $row['used'] }} / {{ $row['total'] }} unit</span>
                    </div>
                    <div style="height:.5rem; border-radius:9999px; background:rgba(128,128,128,.2); overflow:hidden;">
                        <div style="height:100%; width:{{ $row['pct'] }}%; background:#2563eb;"></div>
                    </div>
                </div>
            @empty
                <p style="opacity:.7; font-size:.85rem;">Belum ada kendaraan.</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>