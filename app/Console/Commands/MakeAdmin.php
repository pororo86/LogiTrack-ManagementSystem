<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class MakeAdmin extends Command
{
    public const PROMPT_PASSWORD = 'Password (minimal 10 karakter, huruf dan angka)';

    public const PROMPT_CONFIRM = 'Ulangi password';

    protected $signature = 'logitrack:make-admin
        {email : Email admin baru}
        {--name= : Nama lengkap (bawaan: bagian email sebelum @)}';

    protected $description = 'Membuat akun admin dengan password yang diketik (tidak tersimpan di riwayat terminal)';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('name')) ?: Str::before($email, '@');

        $identity = Validator::make(
            ['email' => $email, 'name' => $name],
            ['email' => ['required', 'email', 'max:255', 'unique:users,email'], 'name' => ['required', 'string', 'max:100']]
        );
        if ($identity->fails()) {
            foreach ($identity->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        if (! Role::where('name', 'admin')->where('guard_name', 'web')->exists()) {
            $this->error('Peran admin belum ada. Jalankan dulu: php artisan db:seed --class=RolePermissionSeeder --force');

            return self::FAILURE;
        }

        $password = (string) $this->secret(self::PROMPT_PASSWORD);
        $confirm = (string) $this->secret(self::PROMPT_CONFIRM);

        if ($password !== $confirm) {
            $this->error('Password dan pengulangannya tidak sama.');

            return self::FAILURE;
        }

        $strength = Validator::make(
            ['password' => $password],
            ['password' => ['required', Password::min(10)->letters()->numbers()]]
        );
        if ($strength->fails()) {
            foreach ($strength->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_active' => true,
        ]);
        $user->assignRole('admin');

        AuditLog::create([
            'action' => 'user.created_by_cli',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'new_values' => ['email' => $email, 'role' => 'admin'],
        ]);

        $this->info("Admin {$email} dibuat. Login di /admin.");

        return self::SUCCESS;
    }
}