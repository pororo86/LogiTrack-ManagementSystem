@php
    $roles = [
        'admin' => ['label' => 'Administrator', 'desc' => 'Akses penuh ke seluruh modul sistem', 'badge' => 'Full Access'],
        'staff' => ['label' => 'Staff Operasional', 'desc' => 'Mengelola pengiriman dan data operasional', 'badge' => 'Operational'],
        'driver' => ['label' => 'Driver', 'desc' => 'Melihat tugas dan memperbarui status pengiriman', 'badge' => 'Limited Access'],
    ];
    $editable = $this->isEditable();
@endphp

<x-filament-panels::page>
    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:1rem;">
        @foreach ($roles as $key => $r)
            <button type="button" wire:click="selectRole('{{ $key }}')"
                    style="text-align:left; padding:1rem; border-radius:.75rem; cursor:pointer; background:transparent; color:inherit;
                           border:2px solid {{ $this->role === $key ? '#2563eb' : 'rgba(128,128,128,.3)' }};">
                <div style="font-weight:700;">{{ $r['label'] }}</div>
                <div style="font-size:.8rem; opacity:.7; margin:.2rem 0 .6rem;">{{ $r['desc'] }}</div>
                <div style="display:flex; justify-content:space-between; font-size:.78rem;">
                    <span style="padding:.1rem .55rem; border-radius:9999px; background:rgba(37,99,235,.12);">{{ $r['badge'] }}</span>
                    <span style="opacity:.7;">{{ $this->userCount($key) }} pengguna</span>
                </div>
            </button>
        @endforeach
    </div>

    <x-filament::section
        heading="Matriks Hak Akses"
        description="Peran terpilih: {{ $roles[$this->role]['label'] }}">

        @if ($this->role === 'driver')
            <p style="font-size:.85rem; opacity:.75; margin-bottom:.75rem;">
                Driver tidak memakai panel web. Aksesnya melalui aplikasi mobile (izin <code>driver-app.access</code>) dan dibatasi ke pengiriman miliknya sendiri.
            </p>
        @elseif (! $editable)
            <p style="font-size:.85rem; opacity:.75; margin-bottom:.75rem;">
                Peran Administrator selalu memiliki seluruh akses dan tidak dapat diubah, agar tidak ada yang terkunci dari sistem.
            </p>
        @endif

        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; font-size:.875rem;">
                <thead>
                    <tr style="text-align:left; opacity:.7;">
                        <th style="padding:.5rem;">Modul</th>
                        @foreach (\App\Support\PermissionCatalog::ACTIONS as $label)
                            <th style="padding:.5rem; text-align:center;">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (\App\Support\PermissionCatalog::modules() as $module => $definition)
                        <tr style="border-top:1px solid rgba(128,128,128,.25);">
                            <td style="padding:.55rem .5rem;">{{ $definition['label'] }}</td>
                            @foreach (\App\Support\PermissionCatalog::ACTIONS as $action => $label)
                                <td style="padding:.55rem .5rem; text-align:center;">
                                    @if (in_array($action, $definition['actions'], true))
                                        <input type="checkbox" wire:model="matrix.{{ $module }}.{{ $action }}" @disabled(! $editable)>
                                        @if (\App\Support\PermissionCatalog::isUnused($module.'.'.$action))
                                            <sup title="Belum dipakai fitur mana pun">*</sup>
                                        @endif
                                    @else
                                        <span style="opacity:.4;">&mdash;</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p style="font-size:.75rem; opacity:.65; margin-top:.75rem;">
            * Izin ini belum dipakai oleh fitur mana pun. Perubahan hak akses berlaku pada pengguna dengan peran terkait setelah disimpan.
        </p>

        @if ($editable)
            <div style="margin-top:1rem;">
                <x-filament::button wire:click="save">Simpan Perubahan</x-filament::button>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>