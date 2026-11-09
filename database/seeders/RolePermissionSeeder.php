<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $modules = [
            'dashboard' => ['view', 'export'],
            'shipments' => ['view', 'create', 'update', 'delete', 'export'],
            'monitoring' => ['view'],
            'users' => ['view', 'create', 'update', 'delete'],
            'roles' => ['view', 'create', 'update', 'delete'],
            'companies' => ['view', 'create', 'update', 'delete', 'export'],
            'vehicles' => ['view', 'create', 'update', 'delete'],
            'reports' => ['view', 'export'],
            'settings' => ['view', 'create', 'update', 'delete'],
        ];

        $all = [];
        foreach ($modules as $module => $actions) {
            foreach ($actions as $action) {
                $all[] = Permission::findOrCreate("$module.$action", 'web')->name;
            }
        }
        $driverApp = Permission::findOrCreate('driver-app.access', 'web')->name;

        Role::findOrCreate('admin', 'web')->syncPermissions($all);

        Role::findOrCreate('staff', 'web')->syncPermissions([
            'dashboard.view',
            'shipments.view', 'shipments.create', 'shipments.update', 'shipments.export',
            'monitoring.view',
            'companies.view', 'companies.create', 'companies.update',
            'vehicles.view', 'vehicles.update',
            'reports.view', 'reports.export',
        ]);

        Role::findOrCreate('driver', 'web')->syncPermissions([$driverApp]);
    }
}