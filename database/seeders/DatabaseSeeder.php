<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);

        // Akun demo ("password"), kendaraan, dan pengiriman contoh HANYA untuk pengembangan.
        if (app()->environment('production')) {
            $this->command?->warn('Production: hanya peran dan izin yang diisi.');
            $this->command?->line('Admin pertama : php artisan logitrack:make-admin email@perusahaan.id');
            $this->command?->line('Data perusahaan: php artisan db:seed --class=CompanySeeder --force');

            return;
        }

        $this->call([
            CompanySeeder::class,
            VehicleSeeder::class,   // sebelum DemoDataSeeder
            DemoDataSeeder::class,
        ]);
    }
}