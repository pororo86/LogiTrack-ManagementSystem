<?php

namespace Database\Seeders;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    public function run(): void
    {
        $companies = [
            [
                'name' => 'PT Anggana Catur Prima',
                'city' => 'Jakarta Utara',
                'address' => 'Jl. Pluit Raya No.20-21, RT.3/RW.8, Penjaringan, Kecamatan Penjaringan, Jakarta Utara, DKI Jakarta 14440',
                'latitude' => -6.126617668840849,
                'longitude' => 106.79841220816907,
            ],
            [
                'name' => 'PT Sahabat Nusantara Logistik',
                'city' => 'Jakarta Utara',
                'address' => 'Blok B, Jl. Pluit Karang Karya 3 Selatan No.6 dan 8, RT.7/RW.16, Pejagalan, Kecamatan Penjaringan, Jakarta Utara, DKI Jakarta 14440',
                'latitude' => -6.12697063059923,
                'longitude' => 106.78281038093692,
            ],
            [
                'name' => 'PT Wahana Logistindo Abadi',
                'city' => 'Jakarta Utara',
                'address' => 'Pergudangan Muara Karang Utara, Jl. Pluit Karang Karya 3 No.30 7, RT.7/RW.16, Pejagalan, Kecamatan Penjaringan, Jakarta Utara, DKI Jakarta 14440',
                'latitude' => -6.126601881659512,
                'longitude' => 106.77965714033448,
            ],
            [
                'name' => 'PT Lautan Abadi Pratama',
                'city' => 'Jakarta Utara',
                'address' => 'Pergudangan Pluit, Jl. Jembatan Tiga No.1 Blk E, RT.23/RW.8, Penjaringan, Kecamatan Penjaringan, Jakarta Utara, DKI Jakarta 14440',
                'latitude' => -6.129871856199938,
                'longitude' => 106.78525912949343,
            ],
            [
                'name' => 'PT Pralaba Prakarsa Laju Bahari',
                'city' => 'Jakarta Utara',
                'address' => 'Jl. Jembatan Tiga Barat Blok C5-A, Pluit, RT.3/RW.11, Pejagalan, Kecamatan Penjaringan, Jakarta Utara, DKI Jakarta 14450',
                'latitude' => -6.129553733375557,
                'longitude' => 106.79005726483332,
            ],
            [
                'name' => 'CV Jasa Prima Mustika',
                'city' => 'Jakarta Utara',
                'address' => 'Kawasan Industri Pluit Jembatan 3 Barat, Jl. Pluit Raya Karang Raya Timur No.5b Blk. D, RT.23/RW.8, Penjaringan, Jakarta Utara 14440',
                'latitude' => -6.13138598661289,
                'longitude' => 106.7904512193911,
            ],
            [
                'name' => 'PT Garuda Jaya Sumbar Indah',
                'city' => 'Jakarta Utara',
                'address' => 'Komplek Duta Harapan Indah Blok K.48, Jl. Kapuk Muara Raya No.7, RT.10/RW.4, Kapuk Muara, Kecamatan Penjaringan, Jakarta Utara, DKI Jakarta 14460',
                'latitude' => -6.139142096917154,
                'longitude' => 106.77332768548219,
            ],
            [
                'name' => 'Expedisi Globalindo Permai',
                'city' => 'Jakarta Utara',
                'address' => 'Jl. Duta Harapan Indah, Jl. Teluk Gong Raya Blok MM27, RT.8/RW.2, Kapuk Muara, Kecamatan Penjaringan, Jakarta Utara, DKI Jakarta 14460',
                'latitude' => -6.137716116081495,
                'longitude' => 106.77218708130411,
            ],
            [
                'name' => 'PT Bimaruna Jaya',
                'city' => 'Jakarta Timur',
                'address' => 'Jl. Cakung Cilincing Raya Km 1.5, RT.11/RW.7, Cakung Barat, Kec. Cilincing, Jakarta Timur, DKI Jakarta 13910',
                'latitude' => -6.174270649117878,
                'longitude' => 106.94234356285779,
            ],
            [
                'name' => 'PT MBP',
                'city' => 'Jakarta Utara',
                'address' => 'Jl. Komp. Kawasan, RT.1/RW.5, Rorotan, Kec. Cilincing, Jakarta Utara, DKI Jakarta 14140 (Plus Code: VW3R+8RG)',
                'latitude' => -6.146670669624008,
                'longitude' => 106.9420821083461,
                'status' => CompanyStatus::NeedsVerification, // alamat masih berupa Plus Code
            ],
            [
                'name' => 'PT Bangka Jaya Line',
                'city' => 'Jakarta Utara',
                'address' => 'Jl. Raya Baruna No.1 11, RT.11/RW.8, Ancol, Kec. Pademangan, Jakarta Utara, DKI Jakarta 14430',
                'latitude' => -6.123021487424152,
                'longitude' => 106.81000483082387,
            ],
            [
                'name' => 'PT Kota Djawai',
                'city' => 'Jakarta Utara',
                'address' => 'Gudang 04, Jl. Maritim Raya No.2 No.8 Pintu 1, RT.8/RW.11, Ancol, Kec. Pademangan, Jakarta Utara, DKI Jakarta 14430',
                'latitude' => -6.119412884177463,
                'longitude' => 106.80928417297784,
            ],
        ];

        foreach ($companies as $data) {
            Company::updateOrCreate(
                ['name' => $data['name']],
                $data + [
                    'type' => 'customer',
                    'validation_radius' => 200,
                    'status' => CompanyStatus::Active,
                ],
            );
        }
    }
}