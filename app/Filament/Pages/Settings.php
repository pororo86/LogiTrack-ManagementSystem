<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AppSettings;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Pengaturan';

    protected static ?string $title = 'Pengaturan Sistem';

    protected static ?int $navigationSort = 8;

    protected string $view = 'filament.pages.settings';

    public array $data = [];

    public static function canAccess(): bool
    {
        return self::can('settings.view');
    }

    public function mount(): void
    {
        $s = AppSettings::all();

        $this->data = [
            'company_name' => $s['company.name'],
            'company_email' => $s['company.email'],
            'company_phone' => $s['company.phone'],
            'company_address' => $s['company.address'],
            'notify_status_changed' => (bool) $s['notify.status_changed'],
            'notify_late' => (bool) $s['notify.late'],
            'notify_daily_summary' => (bool) $s['notify.daily_summary'],
        ];
    }

    public function getSubheading(): ?string
    {
        return 'Konfigurasi profil perusahaan, notifikasi, dan keamanan akun';
    }

    public function canEdit(): bool
    {
        return self::can('settings.update');
    }

    public function save(): void
    {
        abort_unless($this->canEdit(), 403);

        $valid = $this->validate([
            'data.company_name' => ['required', 'string', 'max:150'],
            'data.company_email' => ['nullable', 'email', 'max:255'],
            'data.company_phone' => ['nullable', 'string', 'max:30'],
            'data.company_address' => ['nullable', 'string', 'max:255'],
            'data.notify_status_changed' => ['boolean'],
            'data.notify_late' => ['boolean'],
            'data.notify_daily_summary' => ['boolean'],
        ], [], [
            'data.company_name' => 'nama perusahaan',
            'data.company_email' => 'email perusahaan',
            'data.company_phone' => 'nomor telepon',
            'data.company_address' => 'alamat operasional',
        ])['data'];

        AppSettings::setMany([
            'company.name' => $valid['company_name'],
            'company.email' => $valid['company_email'] ?? '',
            'company.phone' => $valid['company_phone'] ?? '',
            'company.address' => $valid['company_address'] ?? '',
            'notify.status_changed' => (bool) ($valid['notify_status_changed'] ?? false),
            'notify.late' => (bool) ($valid['notify_late'] ?? false),
            'notify.daily_summary' => (bool) ($valid['notify_daily_summary'] ?? false),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'settings.updated',
            'new_values' => $valid,
            'ip_address' => request()->ip(),
        ]);

        Notification::make()->title('Pengaturan disimpan')->success()->send();
    }

    private static function can(string $permission): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can($permission);
    }
}