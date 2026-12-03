<?php

namespace Tests\Feature\Admin;

use App\Support\Brand;
use Tests\TestCase;

class BrandAssetsTest extends TestCase
{
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="#1c3a78"/></svg>';

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lt-brand-'.bin2hex(random_bytes(4));
        mkdir($this->base.DIRECTORY_SEPARATOR.'images', 0777, true);

        config([
            'logitrack.brand.base' => $this->base,
            'logitrack.brand.logo_light' => 'images/logo-light.svg',
            'logitrack.brand.logo_dark' => 'images/logo-dark.svg',
            'logitrack.brand.favicon' => 'images/favicon.svg',
            'logitrack.brand.logo_has_name' => true,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->base.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->base.DIRECTORY_SEPARATOR.'images');
        @rmdir($this->base);

        parent::tearDown();
    }

    private function put(string $relative, string $content): void
    {
        file_put_contents($this->base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative), $content);
    }

    // ------------------------------------------------------------ pemeriksaan berkas

    public function test_a_valid_svg_gives_a_root_relative_versioned_url(): void
    {
        $this->put('images/logo-light.svg', self::SVG);

        $this->assertMatchesRegularExpression('#^/images/logo-light\.svg\?v=\d+$#', (string) Brand::url('light'));
        $this->assertSame([], Brand::problems('light'));
    }

    public function test_missing_or_unset_files_give_no_url(): void
    {
        $this->assertNull(Brand::url('dark'));
        $this->assertSame(['berkas tidak ada'], Brand::problems('dark'));

        config(['logitrack.brand.logo_dark' => '']);
        $this->assertSame(['belum diatur'], Brand::problems('dark'));
    }

    public function test_a_bom_and_xml_declaration_from_a_design_tool_are_accepted(): void
    {
        $this->put('images/logo-light.svg', "\xEF\xBB\xBF<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n".self::SVG);

        $this->assertSame([], Brand::problems('light'));
    }

    public function test_unsafe_or_broken_svgs_are_refused(): void
    {
        $cases = [
            'bukan svg' => '<html><body>bukan gambar</body></html>',
            'teks biasa' => 'hanya teks',
            'tanpa ukuran' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>',
            'skrip' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><script>alert(1)</script></svg>',
            'onload' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1" onload="alert(1)"></svg>',
            'foreignObject' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><foreignObject><div/></foreignObject></svg>',
        ];

        foreach ($cases as $label => $content) {
            $this->put('images/logo-light.svg', $content);

            $this->assertNotSame([], Brand::problems('light'), "{$label} seharusnya ditolak");
            $this->assertNull(Brand::url('light'), "{$label} tidak boleh menghasilkan alamat");
        }
    }

    public function test_size_extension_and_path_rules(): void
    {
        $this->put('images/logo-light.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><!--'.str_repeat('x', Brand::MAX_BYTES).'--></svg>');
        $this->assertContains('lebih dari 256 KB', Brand::problems('light'));

        $this->put('images/logo-light.gif', 'GIF89a');
        config(['logitrack.brand.logo_light' => 'images/logo-light.gif']);
        $this->assertContains('ekstensi .gif tidak didukung', Brand::problems('light'));

        config(['logitrack.brand.logo_light' => '../.env']);
        $this->assertSame(['jalur tidak valid'], Brand::problems('light'));
    }

    public function test_raster_logos_and_favicons_are_accepted_by_extension(): void
    {
        $this->put('images/logo-light.png', "\x89PNG\r\n\x1a\n");
        config(['logitrack.brand.logo_light' => 'images/logo-light.png']);
        $this->assertSame([], Brand::problems('light'));

        $this->put('images/favicon.ico', "\x00\x00\x01\x00");
        config(['logitrack.brand.favicon' => 'images/favicon.ico']);
        $this->assertSame([], Brand::problems('favicon'));
    }

    public function test_special_characters_in_the_file_name_are_url_encoded(): void
    {
        $this->put('images/logo baru.svg', self::SVG);
        config(['logitrack.brand.logo_light' => 'images/logo baru.svg']);

        $this->assertStringStartsWith('/images/logo%20baru.svg?v=', (string) Brand::url('light'));
    }

    public function test_height_accepts_only_safe_css_lengths(): void
    {
        foreach (['2rem', '40px', '1.5em'] as $good) {
            config(['logitrack.brand.logo_height' => $good]);
            $this->assertSame($good, Brand::height());
        }

        foreach (['2rem; background:red', 'calc(1px)', 'auto', '', 'url(x)'] as $bad) {
            config(['logitrack.brand.logo_height' => $bad]);
            $this->assertSame('2.25rem', Brand::height(), "'{$bad}' harus ditolak");
        }
    }

    public function test_the_panel_provider_uses_the_helper_and_no_hardcoded_asset_urls(): void
    {
        $provider = (string) file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php'));

        foreach (["Brand::url('light')", "Brand::url('dark')", "Brand::url('favicon')", 'Brand::height()'] as $needle) {
            $this->assertStringContainsString($needle, $provider, "AdminPanelProvider belum memakai {$needle}");
        }

        $this->assertStringNotContainsString("asset('images/", $provider, 'Hapus baris logo/favicon lama yang memakai asset().');
    }

    // ------------------------------------------------------------ perintah pemeriksa

    public function test_brand_check_passes_when_all_assets_are_fine(): void
    {
        foreach (['logo-light', 'logo-dark', 'favicon'] as $name) {
            $this->put("images/{$name}.svg", self::SVG);
        }

        $this->artisan('logitrack:brand-check')
            ->expectsOutputToContain('Semua aset merek siap dipakai')
            ->assertExitCode(0);
    }

    public function test_brand_check_reports_the_problem_and_lists_the_files_that_do_exist(): void
    {
        $this->put('images/logo-light.svg', self::SVG);
        $this->put('images/favicon.svg', self::SVG);
        $this->put('images/LOGITRACK-gelap.svg', self::SVG);   // nama lain di folder yang sama

        $this->artisan('logitrack:brand-check')
            ->expectsOutputToContain('berkas tidak ada')
            ->expectsOutputToContain('LOGITRACK-gelap.svg')
            ->assertExitCode(1);
    }

    // ------------------------------------------------------------ header halaman login

    public function test_the_login_header_uses_the_light_logo_and_no_extra_wordmark_for_a_full_logo(): void
    {
        $this->put('images/logo-light.svg', self::SVG);
        $this->put('images/logo-dark.svg', self::SVG);

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee((string) Brand::url('light'), false)
            ->assertDontSee((string) Brand::url('dark'), false)
            ->assertDontSee('class="lt-wordmark"', false);
    }

    public function test_a_symbol_only_logo_gets_the_wordmark_next_to_it(): void
    {
        $this->put('images/logo-light.svg', self::SVG);
        config(['logitrack.brand.logo_has_name' => false]);

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee((string) Brand::url('light'), false)
            ->assertSee('class="lt-wordmark"', false);
    }

    public function test_without_a_logo_file_the_login_header_falls_back_to_the_built_in_mark(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('class="lt-wordmark"', false)
            ->assertDontSee('/images/logo-light.svg', false);
    }
}