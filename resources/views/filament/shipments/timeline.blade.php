@php
    $shipment = $getRecord();
    $histories = $shipment->histories()->with('changedBy')->orderBy('id')->get();
@endphp

@if ($histories->isEmpty())
    <p style="opacity: .7;">Belum ada riwayat.</p>
@else
    <ol style="list-style: none; margin: 0; padding: 0;">
        @foreach ($histories as $h)
            @php $status = \App\Enums\ShipmentStatus::tryFrom($h->to_status); @endphp
            <li style="display: flex; gap: .75rem; padding: .5rem 0; border-top: {{ $loop->first ? '0' : '1px solid rgba(128,128,128,.2)' }};">
                <span style="width: .75rem; height: .75rem; margin-top: .35rem; border-radius: 9999px; flex: none; background: {{ $loop->last ? '#2563eb' : '#16a34a' }};"></span>
                <div style="flex: 1;">
                    <div style="display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
                        <strong>{{ $status?->getLabel() ?? $h->to_status }}</strong>
                        <span style="opacity: .7; font-size: .8rem;">
                            {{ $h->created_at->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }} WIB
                        </span>
                    </div>
                    <div style="opacity: .75; font-size: .85rem;">
                        {{ $h->note ?: '-' }}
                        @if ($h->changedBy) &middot; oleh {{ $h->changedBy->name }} @endif
                    </div>
                </div>
            </li>
        @endforeach
    </ol>
@endif