<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\LoginTheme;
use Database\Seeders\RolePermissionSeeder;
use Filament\Auth\Pages\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginThemeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'KataSandi123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $user->assignRole('admin');

        return $user;
    }

    private function css(): string
    {
        return (string) file_get_contents(resource_path('views/filament/login-theme/styles.blade.php'));
    }

    // ------------------------------------------------------------ tampilan terpasang

    public function test_the_login_page_carries_the_design(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('data-lt-login', false)
            ->assertSee('Setiap pengiriman.')
            ->assertSee('Dalam kendali Anda.')
            ->assertSee('Dari awal hingga tiba.')
            ->assertSee('Visibilitas di setiap perjalanan')
            ->assertSee('Jakarta')
            ->assertSee('Surabaya')
            ->assertSee('Selamat datang kembali')
            ->assertSee('Ruang kerja Anda')
            ->assertSee('Belum memiliki akses?')
            ->assertSee('Akses sesuai peran Anda')
            ->assertSee('Seluruh hak dilindungi');
    }

    public function test_the_texts_come_from_the_translation_override(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Alamat email')
            ->assertSee('Kata sandi')
            ->assertSee('Ingat saya')
            ->assertSee('Masuk ke dashboard');

        $this->assertSame('Email atau kata sandi salah.', trans('filament-panels::auth/pages/login.messages.failed'));
        $this->assertSame('Masuk ke dashboard', trans('filament-panels::auth/pages/login.form.actions.authenticate.label'));
    }

    public function test_the_filament_markup_the_stylesheet_depends_on_is_still_there(): void
    {
        $response = $this->get('/admin/login')->assertOk();

        foreach ([
            'fi-simple-layout', 'fi-simple-main-ctn', 'fi-simple-main', 'fi-simple-page-content', 'fi-simple-header',
            'fi-sc-form', 'fi-sc-actions', 'fi-fo-field', 'fi-fo-field-label', 'fi-input-wrp', 'fi-input-wrp-content-ctn',
            'fi-input', 'fi-checkbox-input', 'fi-btn',
        ] as $class) {
            $response->assertSee($class, false);
        }

        // Dipakai skrip placeholder dan selektor ikon.
        $response->assertSee('id="form.email"', false)
            ->assertSee('id="form.password"', false)
            ->assertSee('type="email"', false)
            ->assertSee('autocomplete="current-password"', false);

        foreach (['fi-simple-main', 'fi-input-wrp', 'fi-btn', 'fi-checkbox-input', 'fi-simple-header'] as $class) {
            $this->assertStringContainsString($class, $this->css(), "Stylesheet tidak lagi menarget .{$class}");
        }
    }

    public function test_other_panel_pages_are_untouched(): void
    {
        $this->actingAs($this->admin())
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('data-lt-login', false)
            ->assertDontSee('Setiap pengiriman.');
    }

    public function test_only_one_login_page_exists(): void
    {
        $this->assertSame(1, collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('GET', $route->methods(), true) && str_ends_with($route->uri(), 'login'))
            ->count());

        $this->get('/masuk')->assertNotFound();
    }

    // ------------------------------------------------------------ logika login tidak berubah

    public function test_logging_in_still_works_through_filaments_own_form(): void
    {
        $admin = $this->admin();

        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => self::PASSWORD])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_wrong_password_is_still_rejected(): void
    {
        $admin = $this->admin();

        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => 'salah-banget'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    // ------------------------------------------------------------ keamanan dan kualitas tampilan

    public function test_the_stylesheet_is_accessible_self_contained_and_has_fallbacks(): void
    {
        $css = $this->css();

        $this->assertStringContainsString(':focus-visible', $css, 'Fokus keyboard harus terlihat.');
        $this->assertStringContainsString('prefers-reduced-motion', $css);
        $this->assertStringContainsString('@supports not', $css, 'Harus ada cadangan untuk peramban tanpa backdrop-filter.');
        $this->assertStringContainsString('-webkit-backdrop-filter', $css, 'Safari membutuhkan awalan -webkit-.');
        $this->assertStringContainsString('@verbatim', $css, 'CSS harus dibungkus @verbatim agar tidak diproses Blade.');
        $this->assertDoesNotMatchRegularExpression('#@import#i', $css);

        preg_match_all('#https?://[^\s"\')]+#', $css.$this->css(), $matches);
        foreach (array_unique($matches[0]) as $url) {
            $host = (string) parse_url($url, PHP_URL_HOST);
            $this->assertContains($host, ['fonts.bunny.net', 'www.w3.org'], "Sumber luar tidak diizinkan: {$url}");
        }
    }

    public function test_registering_the_theme_is_safe_to_repeat_and_to_disable(): void
    {
        LoginTheme::register();
        LoginTheme::register();

        config(['logitrack.login_theme' => false]);
        LoginTheme::register();

        $this->assertTrue(true);   // tidak ada pengecualian
    }

    public function test_the_translation_file_only_contains_known_shapes(): void
    {
        $lines = require base_path('lang/vendor/filament-panels/en/auth/pages/login.php');

        foreach (['title', 'heading', 'form', 'messages', 'notifications'] as $key) {
            $this->assertArrayHasKey($key, $lines);
        }

        $this->assertStringContainsString(':seconds', $lines['notifications']['throttled']['body']);
    }
}