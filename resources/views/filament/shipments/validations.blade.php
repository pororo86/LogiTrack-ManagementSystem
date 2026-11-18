@php
    $shipment = $getRecord();
    $validations = $shipment->validations()->with(['photos', 'destination', 'driver.user'])->orderBy('id')->get();
@endphp

@if ($validations->isEmpty())
    <p style="opacity: .7;">Belum ada bukti validasi.</p>
@else
    @foreach ($validations as $v)
        <div style="padding: .75rem 0; border-top: {{ $loop->first ? '0' : '1px solid rgba(128,128,128,.25)' }};">
            <div style="display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; align-items: center;">
                <strong>{{ $v->validation_type->label() }}</strong>
                <span style="opacity: .7; font-size: .8rem;">
                    {{ $v->received_at->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }} WIB
                </span>
            </div>

            <div style="margin-top: .25rem; font-size: .85rem; opacity: .85;">
                @if ($v->destination) {{ $v->destination->company_name }} &middot; @endif
                Driver: {{ $v->driver?->user?->name ?? '-' }}
            </div>

            <div style="margin-top: .35rem; font-size: .85rem; display: flex; gap: .5rem; flex-wrap: wrap; align-items: center;">
                <x-filament::badge :color="$v->gps_valid ? 'success' : 'danger'">
                    GPS {{ $v->gps_valid ? 'valid' : 'tidak valid' }}
                </x-filament::badge>
                                @php $delay = abs($v->received_at->diffInMinutes($v->captured_at)); @endphp
                @if ($delay >= 3)
                    <x-filament::badge color="warning">Dikirim terlambat {{ round($delay) }} menit</x-filament::badge>
                @endif
                @php $pinLink = \App\Support\MapLinks::pin($v->latitude, $v->longitude); @endphp
                @if ($pinLink)
                    <a href="{{ $pinLink }}" target="_blank" rel="noopener noreferrer" style="text-decoration: underline;">
                        {{ number_format($v->latitude, 6) }}, {{ number_format($v->longitude, 6) }}
                    </a>
                @endif
                @php $streetViewLink = \App\Support\MapLinks::streetView($v->latitude, $v->longitude); @endphp
                @if ($streetViewLink)
                    <a href="{{ $streetViewLink }}" target="_blank" rel="noopener noreferrer" style="text-decoration: underline;">Street View lokasi bukti</a>
                @endif
                <span>Akurasi &plusmn;{{ round($v->accuracy) }} m</span>
                @if ($v->distance_from_destination !== null)
                    <span>Jarak {{ round($v->distance_from_destination) }} m (radius {{ $v->validation_radius }} m)</span>
                @endif
            </div>

            @if ($v->photos->isNotEmpty())
                <div style="margin-top: .5rem; display: flex; gap: .5rem; flex-wrap: wrap;">
                    @foreach ($v->photos as $photo)
                        <a href="{{ route('media.validation-photo', $photo) }}" target="_blank" rel="noopener noreferrer">
                            <img src="{{ route('media.validation-photo.thumb', $photo) }}" alt="Foto {{ $v->validation_type->label() }}"
                                 loading="lazy" style="width: 160px; height: 120px; object-fit: cover; border-radius: 8px;">
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
@endif