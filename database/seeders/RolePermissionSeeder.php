<?php

namespace Database\Seeders;

use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = PermissionCatalog::all();
        foreach ($all as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Permission::findOrCreate(PermissionCatalog::DRIVER_APP, 'web');

        // Admin selalu memiliki seluruh izin (izin baru otomatis ikut).
        Role::findOrCreate('admin', 'web')->syncPermissions($all);

        // Staff: bawaan hanya diisi sekali. Setelah itu diatur lewat halaman Role & Akses.
        $staff = Role::findOrCreate('staff', 'web');
        if ($staff->wasRecentlyCreated) {
            $staff->syncPermissions([
                'dashboard.view',
                'shipments.view', 'shipments.create', 'shipments.update', 'shipments.export',
                'monitoring.view',
                'companies.view', 'companies.create', 'companies.update',
                'vehicles.view', 'vehicles.update',
                'reports.view', 'reports.export',
            ]);
        }

        Role::findOrCreate('driver', 'web')->syncPermissions([PermissionCatalog::DRIVER_APP]);
    }
}