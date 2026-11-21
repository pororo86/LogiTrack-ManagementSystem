<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\UserService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = 'User';

    protected static ?string $navigationLabel = 'Daftar User';

    protected static ?string $modelLabel = 'User';

    protected static ?string $pluralModelLabel = 'Pengguna Sistem';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 4;

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return false; // akun dinonaktifkan, tidak dihapus
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['roles', 'driver']);
    }

    private static function actor(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    private static function allows(string $permission): bool
    {
        return static::actor()->can($permission);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Akun Pengguna')
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Lengkap')
                        ->required()
                        ->maxLength(100),
                    TextInput::make('email')
                        ->label('Email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(User::class, 'email', ignoreRecord: true),
                    TextInput::make('phone')
                        ->label('No. Telepon')
                        ->tel()
                        ->maxLength(30)
                        ->regex('/^\+?[0-9][0-9\s\-]{5,28}$/'),
                    Select::make('role')
                        ->label('Peran')
                        ->options(UserService::ROLES)
                        ->required()
                        ->live()
                        ->disabled(fn (?User $record): bool => $record !== null
                            && ($record->hasRole('driver') || $record->id === Auth::id()))
                        ->helperText('Peran driver dan peran akun sendiri tidak dapat diubah.'),
                    TextInput::make('password')
                        ->label('Password')
                        ->password()
                        ->revealable()
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->rule(Password::min(8)->letters()->numbers())
                        ->maxLength(100)
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->helperText(fn (string $operation): ?string => $operation === 'edit'
                            ? 'Kosongkan bila tidak ingin mengubah password. Minimal 10 karakter, huruf dan angka. Mengganti password mengeluarkan akun dari semua perangkat.'
                            : null),
                    Toggle::make('is_active')
                        ->label('Akun aktif')
                        ->default(true),
                ])
                ->columns(2),

            Section::make('Data Driver')
                ->description('Profil ini wajib agar akun dapat masuk ke aplikasi mobile.')
                ->schema([
                    TextInput::make('driver_code')
                        ->label('Kode Driver')
                        ->maxLength(30)
                        ->placeholder('Otomatis (DRV-001, DRV-002, ...)')
                        ->unique(Driver::class, 'driver_code', ignorable: fn (?User $record) => $record?->driver),
                    TextInput::make('company_name')
                        ->label('Perusahaan')
                        ->maxLength(150),
                    Select::make('vehicle_id')
                        ->label('Kendaraan Bawaan')
                        ->options(fn (): array => Vehicle::orderBy('vehicle_code')->pluck('plate_number', 'id')->all())
                        ->searchable()
                        ->placeholder('Belum ditentukan'),
                ])
                ->columns(2)
                ->visible(fn (Get $get): bool => $get('role') === 'driver'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Pengguna')
                    ->searchable(['name', 'email'])
                    ->sortable()
                    ->weight(FontWeight::Bold)
                    ->description(fn (User $record): string => $record->email),
                TextColumn::make('role')
                    ->label('Peran')
                    ->badge()
                    ->state(fn (User $record): string => UserService::ROLES[$record->getRoleNames()->first()] ?? '-')
                    ->color(fn (string $state): string => match ($state) {
                        'Admin' => 'primary',
                        'Staff' => 'warning',
                        'Driver' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('phone')
                    ->label('No. Telepon')
                    ->placeholder('-'),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                TextColumn::make('last_login_at')
                    ->label('Terakhir Aktif')
                    ->since()
                    ->placeholder('Belum pernah')
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('role')
                    ->label('Peran')
                    ->options(UserService::ROLES)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->role($data['value'])
                        : $query),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where('is_active', $data['value'] === 'active')
                        : $query),
            ])
            ->recordActions([
                EditAction::make(),

                Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (User $record): string => $record->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                    ->color(fn (User $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $record): string => $record->is_active
                        ? 'Akun tidak dapat masuk lagi dan semua sesi aplikasi dicabut.'
                        : 'Akun dapat masuk kembali.')
                    ->visible(fn (): bool => static::allows('users.update'))
                    ->action(function (User $record): void {
                        try {
                            app(UserService::class)->setActive(static::actor(), $record, ! $record->is_active);
                        } catch (ValidationException $e) {
                            Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Status akun diperbarui')->success()->send();
                    }),

                Action::make('resetPassword')
                    ->label('Atur Ulang Password')
                    ->icon('heroicon-o-key')
                    ->color('gray')
                    ->visible(fn (): bool => static::allows('users.update'))
                    ->form([
                        TextInput::make('password')
                            ->label('Password baru')
                            ->password()
                            ->revealable()
                            ->required()
                            ->rule(Password::min(8)->letters()->numbers())
                            ->maxLength(100),
                    ])
                    ->modalDescription('Semua sesi aplikasi akun ini akan dikeluarkan.')
                    ->action(function (array $data, User $record): void {
                        app(UserService::class)->resetPassword(static::actor(), $record, $data['password']);

                        Notification::make()->title('Password diperbarui')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}