<?php

namespace App\Support;

final class PermissionCatalog
{
    public const DRIVER_APP = 'driver-app.access';

    public const ACTIONS = [
        'view' => 'Lihat',
        'create' => 'Tambah',
        'update' => 'Ubah',
        'delete' => 'Hapus',
        'export' => 'Ekspor',
    ];

    /** Izin yang belum dipakai fitur mana pun. Ditandai * di halaman Role & Akses. */
    private const UNUSED = [
        'dashboard.export', 'shipments.delete', 'shipments.export', 'users.delete',
        'companies.export', 'roles.create', 'roles.delete', 'settings.create', 'settings.delete',
    ];

    /** @return array<string, array{label: string, actions: string[]}> */
    public static function modules(): array
    {
        return [
            'dashboard' => ['label' => 'Dashboard', 'actions' => ['view', 'export']],
            'shipments' => ['label' => 'Pengiriman (Daftar & Buat)', 'actions' => ['view', 'create', 'update', 'delete', 'export']],
            'monitoring' => ['label' => 'Monitoring GPS', 'actions' => ['view']],
            'users' => ['label' => 'Manajemen User', 'actions' => ['view', 'create', 'update', 'delete']],
            'roles' => ['label' => 'Role & Akses', 'actions' => ['view', 'create', 'update', 'delete']],
            'companies' => ['label' => 'Perusahaan Tujuan', 'actions' => ['view', 'create', 'update', 'delete', 'export']],
            'vehicles' => ['label' => 'Data Kendaraan', 'actions' => ['view', 'create', 'update', 'delete']],
            'reports' => ['label' => 'Laporan', 'actions' => ['view', 'export']],
            'settings' => ['label' => 'Pengaturan', 'actions' => ['view', 'create', 'update', 'delete']],
        ];
    }

    /** @return string[] semua nama izin, mis. "shipments.view" */
    public static function all(): array
    {
        $names = [];

        foreach (self::modules() as $module => $definition) {
            foreach ($definition['actions'] as $action) {
                $names[] = "$module.$action";
            }
        }

        return $names;
    }

    public static function isUnused(string $permission): bool
    {
        return in_array($permission, self::UNUSED, true);
    }
}