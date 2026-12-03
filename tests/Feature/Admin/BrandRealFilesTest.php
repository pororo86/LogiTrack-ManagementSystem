<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\Brand;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandRealFilesTest extends TestCase
{
    use RefreshDatabase;

    private function adminPage(): string
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $this->actingAs($admin)->get('/admin')->assertOk()->getContent();
    }

    public function test_the_configured_brand_files_exist_and_are_safe(): void
    {
        foreach (Brand::keys() as $key) {
            $problems = Brand::problems($key);

            $this->assertSame(
                [],
                $problems,
                "Aset '{$key}' (".Brand::relativePath($key).') bermasalah: '.implode('; ', $problems).'. Jalankan: php artisan logitrack:brand-check'
            );
        }
    }

    public function test_the_panel_shows_the_light_and_dark_logos_and_the_favicon(): void
    {
        $html = $this->adminPage();

        foreach (Brand::keys() as $key) {
            $url = Brand::url($key);

            $this->assertNotNull($url, "Aset '{$key}' tidak bisa dipakai (jalankan logitrack:brand-check).");
            $this->assertStringContainsString($url, $html, "Aset '{$key}' tidak muncul di halaman panel. Periksa AdminPanelProvider.");
        }
    }

    public function test_brand_assets_never_use_absolute_urls(): void
    {
        $html = $this->adminPage();

        foreach (Brand::keys() as $key) {
            $path = Brand::relativePath($key);

            $this->assertDoesNotMatchRegularExpression(
                '#https?://[^"\'\s]+/'.preg_quote($path, '#').'#',
                $html,
                "Aset '{$key}' memakai alamat absolut (rentan salah skema atau host)."
            );
        }
    }
}