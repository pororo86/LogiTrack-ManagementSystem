<?php

namespace App\Console\Commands;

use App\Support\Brand;
use Illuminate\Console\Command;

class BrandCheck extends Command
{
    protected $signature = 'logitrack:brand-check';

    protected $description = 'Memeriksa logo (tema terang dan gelap) dan favicon di public/images';

    public function handle(): int
    {
        $labels = ['light' => 'Logo tema terang', 'dark' => 'Logo tema gelap', 'favicon' => 'Favicon'];

        $rows = [];
        $failed = false;

        foreach (Brand::keys() as $key) {
            $info = Brand::inspect($key);
            $failed = $failed || $info['problems'] !== [];

            $rows[] = [
                $labels[$key],
                $info['path'] !== '' ? $info['path'] : '(belum diatur)',
                $info['exists'] ? round($info['bytes'] / 1024, 1).' KB' : '-',
                $info['problems'] === [] ? 'OK' : implode('; ', $info['problems']),
            ];
        }

        $this->table(['Aset', 'Berkas (relatif ke public/)', 'Ukuran', 'Status'], $rows);

        $candidates = Brand::candidates();
        $this->line('Berkas gambar di public/images: '.($candidates === [] ? '(tidak ada)' : ''));
        foreach ($candidates as $path) {
            $this->line('  - '.$path);
        }

        if ($failed) {
            $this->newLine();
            $this->warn('Beri nama berkas sesuai tabel, atau arahkan lewat .env, mis.: BRAND_LOGO_LIGHT=images/nama-berkas.svg (lalu php artisan config:clear).');
            $this->error('Ada aset merek yang bermasalah.');

            return self::FAILURE;
        }

        $this->info('Semua aset merek siap dipakai.');

        return self::SUCCESS;
    }
}