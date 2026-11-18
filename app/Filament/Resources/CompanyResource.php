<?php

namespace App\Filament\Resources;

use App\Enums\CompanyStatus;
use App\Filament\Resources\CompanyResource\Pages;
use App\Models\Company;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use App\Support\MapLinks;
use Filament\Actions\Action;

class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationLabel = 'Perusahaan Tujuan';

    protected static ?string $modelLabel = 'Perusahaan';

    protected static ?string $pluralModelLabel = 'Perusahaan Tujuan';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Perusahaan')
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Perusahaan')
                        ->required()
                        ->maxLength(255),
                    Select::make('type')
                        ->label('Jenis')
                        ->options(['customer' => 'Perusahaan Tujuan', 'warehouse' => 'Warehouse'])
                        ->default('customer')
                        ->required(),
                    Textarea::make('address')
                        ->label('Alamat')
                        ->rows(3)
                        ->columnSpanFull(),
                    TextInput::make('city')
                        ->label('Kota')
                        ->maxLength(100),
                    TextInput::make('receiver_name')
                        ->label('Penerima / PIC')
                        ->maxLength(255),
                ])
                ->columns(2),

            Section::make('Titik Lokasi dan Validasi GPS')
                ->description('Salin koordinat dari Google Maps (klik kanan pada titik, lalu klik angka koordinatnya). Wajib diisi bila status Aktif.')
                ->schema([
                    TextInput::make('latitude')
                        ->label('Latitude')
                        ->numeric()
                        ->minValue(-90)
                        ->maxValue(90)
                        ->placeholder('-6.126617')
                        ->required(fn (Get $get): bool => $get('status') === CompanyStatus::Active->value),
                    TextInput::make('longitude')
                        ->label('Longitude')
                        ->numeric()
                        ->minValue(-180)
                        ->maxValue(180)
                        ->placeholder('106.798412')
                        ->required(fn (Get $get): bool => $get('status') === CompanyStatus::Active->value),
                    TextInput::make('validation_radius')
                        ->label('Radius Validasi GPS')
                        ->numeric()
                        ->integer()
                        ->minValue(50)
                        ->maxValue(500)
                        ->default(150)
                        ->suffix('meter')
                        ->required(),
                    Select::make('status')
                        ->label('Status')
                        ->options(CompanyStatus::class)
                        ->default(CompanyStatus::NeedsVerification->value)
                        ->required()
                        ->live(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Perusahaan')
                    ->searchable()
                    ->sortable()
                    ->weight(FontWeight::Bold),
                TextColumn::make('city')
                    ->label('Kota')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('address')
                    ->label('Alamat')
                    ->limit(45)
                    ->tooltip(fn (Company $record): ?string => $record->address)
                    ->searchable(),
                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'warehouse' ? 'Warehouse' : 'Tujuan')
                    ->color(fn (string $state): string => $state === 'warehouse' ? 'info' : 'gray'),
                TextColumn::make('coordinates')
                    ->label('Koordinat')
                    ->state(fn (Company $record): string => $record->hasCoordinates()
                        ? number_format($record->latitude, 6).', '.number_format($record->longitude, 6)
                        : 'Belum diatur')
                    ->color(fn (Company $record): ?string => $record->hasCoordinates() ? null : 'warning'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(CompanyStatus::class),
                SelectFilter::make('type')
                    ->label('Jenis')
                    ->options(['customer' => 'Perusahaan Tujuan', 'warehouse' => 'Warehouse']),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                    Action::make('streetView')
                    ->label('Street View')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn (Company $record): ?string => MapLinks::streetView($record->latitude, $record->longitude))
                    ->openUrlInNewTab()
                    ->visible(fn (Company $record): bool => $record->hasCoordinates()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCompanies::route('/'),
            'create' => Pages\CreateCompany::route('/create'),
            'edit' => Pages\EditCompany::route('/{record}/edit'),
        ];
    }
}


