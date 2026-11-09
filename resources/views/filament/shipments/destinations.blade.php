@php
    $shipment = $getRecord();
    $shipment->loadMissing('destinations');
    $fmt = fn ($t) => $t?->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M, H:i') ?? '-';
@endphp

<div style="overflow-x: auto;">
    <table style="width: 100%; border-collapse: collapse; font-size: .875rem;">
        <thead>
            <tr style="text-align: left; opacity: .7;">
                <th style="padding: .5rem;">#</th>
                <th style="padding: .5rem;">Perusahaan</th>
                <th style="padding: .5rem;">Status</th>
                <th style="padding: .5rem;">Tiba</th>
                <th style="padding: .5rem;">Selesai</th>
                <th style="padding: .5rem;">Radius</th>
                <th style="padding: .5rem;"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($shipment->destinations as $d)
                <tr style="border-top: 1px solid rgba(128,128,128,.25);">
                    <td style="padding: .5rem;">{{ $d->sequence }}</td>
                    <td style="padding: .5rem;">
                        <strong>{{ $d->company_name }}</strong><br>
                        <span style="opacity: .7;">{{ $d->city ?: '-' }} &middot; {{ number_format($d->latitude, 6) }}, {{ number_format($d->longitude, 6) }}</span>
                    </td>
                    <td style="padding: .5rem;">
                        <x-filament::badge :color="$d->status->getColor()">{{ $d->status->getLabel() }}</x-filament::badge>
                    </td>
                    <td style="padding: .5rem;">{{ $fmt($d->arrival_time) }}</td>
                    <td style="padding: .5rem;">{{ $fmt($d->completed_at) }}</td>
                    <td style="padding: .5rem;">{{ $d->validation_radius }} m</td>
                    <td style="padding: .5rem;">
                        <a href="https://www.google.com/maps/@?api=1&amp;map_action=pano&amp;viewpoint={{ $d->latitude }},{{ $d->longitude }}"
                           target="_blank" rel="noopener noreferrer" style="text-decoration: underline;">Lihat Street View</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" style="padding: .75rem; opacity: .7;">Belum ada tujuan.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>