@php
    $editable = $this->canEdit();
    $field = fn (string $name) => $errors->first('data.'.$name);
@endphp

<x-filament-panels::page>
    <form wire:submit="save" style="display:flex; flex-direction:column; gap:1.25rem;">

        <x-filament::section heading="Profil Perusahaan" description="Informasi yang ditampilkan pada dokumen dan resi pengiriman.">
            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:1rem;">
                @foreach ([
                    ['company_name', 'Nama Perusahaan', 'text'],
                    ['company_email', 'Email Perusahaan', 'email'],
                    ['company_phone', 'Nomor Telepon', 'text'],
                    ['company_address', 'Alamat Operasional', 'text'],
                ] as [$name, $label, $type])
                    <div>
                        <label style="display:block; font-size:.85rem; font-weight:600; margin-bottom:.3rem;">{{ $label }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input :type="$type" wire:model="data.{{ $name }}" :disabled="! $editable" />
                        </x-filament::input.wrapper>
                        @if ($field($name))
                            <p style="color:#dc2626; font-size:.8rem; margin-top:.25rem;">{{ $field($name) }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Integrasi Peta & Lokasi" description="Hanya informasi. Nilai ini diatur di berkas .env server.">
            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:.75rem; font-size:.875rem;">
                <div><span style="opacity:.7;">Provider peta</span><br><strong>OpenStreetMap</strong></div>
                <div><span style="opacity:.7;">Radius validasi bawaan</span><br><strong>{{ config('logitrack.gps.radius') }} m</strong></div>
                <div><span style="opacity:.7;">Akurasi GPS maksimal</span><br><strong>{{ config('logitrack.gps.max_accuracy') }} m</strong></div>
                <div><span style="opacity:.7;">Interval kirim lokasi</span><br><strong>{{ config('logitrack.location_interval_seconds') }} detik</strong></div>
            </div>
            <p style="font-size:.78rem; opacity:.65; margin-top:.75rem;">
                Lokasi driver diperbarui melalui GPS perangkat dan ditampilkan pada peta monitoring.
            </p>
        </x-filament::section>

        <x-filament::section heading="Preferensi Notifikasi" description="Pilihan disimpan sekarang dan mulai berlaku setelah fitur notifikasi dibuat.">
            @foreach ([
                ['notify_status_changed', 'Status pengiriman berubah', 'Kirim notifikasi saat status pengiriman diperbarui'],
                ['notify_late', 'Peringatan pengiriman terlambat', 'Peringatan untuk admin dan staff'],
                ['notify_daily_summary', 'Ringkasan operasional harian', 'Email ringkasan operasional setiap pagi'],
            ] as [$name, $label, $help])
                <label style="display:flex; justify-content:space-between; align-items:center; gap:1rem; padding:.6rem 0; border-top:1px solid rgba(128,128,128,.2);">
                    <span>
                        <strong style="font-size:.9rem;">{{ $label }}</strong><br>
                        <span style="font-size:.8rem; opacity:.7;">{{ $help }}</span>
                    </span>
                    <input type="checkbox" wire:model="data.{{ $name }}" @disabled(! $editable)>
                </label>
            @endforeach
        </x-filament::section>

        @if ($editable)
            <div>
                <x-filament::button type="submit">Simpan Perubahan</x-filament::button>
            </div>
        @endif
    </form>
</x-filament-panels::page>