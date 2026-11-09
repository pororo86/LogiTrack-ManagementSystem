<?php

namespace Database\Seeders;

use App\Models\Vehicle;
use Illuminate\Database\Seeder;

class VehicleSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            // kode,    merek,        model,    plat,         jenis,              kg,    status
            ['VH-001', 'Mitsubishi', 'Canter', 'B 9213 UCJ', 'Truk Engkel',       5000,  'ready'],
            ['VH-002', 'Mitsubishi', 'Canter', 'B 9123 CRX', 'Truk Engkel',       5000,  'ready'],
            ['VH-003', 'Mitsubishi', 'Fuso',   'B 9648 CRU', 'Truk Fuso Engkel',  20000, 'ready'],
            ['VH-004', 'Mitsubishi', 'Canter', 'B 9128 CRX', 'Truk Engkel',       5000,  'ready'],
            ['VH-005', 'Mitsubishi', 'Canter', 'B 9099 CRX', 'Truk Engkel',       5000,  'ready'],
            ['VH-006', 'Mitsubishi', 'Canter', 'B 9125 CRX', 'Truk Engkel',       5000,  'ready'],
            ['VH-008', 'Mitsubishi', 'Canter', 'B 9124 CRX', 'Truk Dobel',        7000,  'on_duty'],
        ];

        foreach ($rows as [$code, $brand, $model, $plate, $type, $kg, $status]) {
            Vehicle::updateOrCreate(['vehicle_code' => $code], [
                'brand' => $brand, 'model' => $model, 'plate_number' => $plate,
                'type' => $type, 'capacity_kg' => $kg, 'status' => $status,
            ]);
        }
    }
}