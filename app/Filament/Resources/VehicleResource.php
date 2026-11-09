<?php

namespace App\Filament\Resources;

use App\Enums\VehicleStatus;
use App\Filament\Resources\VehicleResource\Pages;
use App\Models\Vehicle;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class VehicleResource extends Resource
{
    protected static ?string $model = Vehicle::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationLabel = 'Kendaraan';

    protected static ?string $modelLabel = 'Kendaraan';

    protected static ?string $pluralModelLabel = 'Kendaraan';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Data Kendaraan')
                ->schema([
                    TextInput::make('vehicle_code')
                        ->label('Kode Kendaraan')
                        ->required()
                        ->maxLength(30)
                        ->unique(ignoreRecord: true)
                        ->placeholder('VH-009'),
                    TextInput::make('plate_number')
                        ->label('Plat Nomor')
                        ->required()
                        ->maxLength(20)
                        ->unique(ignoreRecord: true)
                        ->placeholder('B 9213 UCJ'),
                    TextInput::make('type')
                        ->label('Jenis')
                        ->required()
                        ->maxLength(30)
                        ->datalist(['Truk Engkel', 'Truk Fuso Engkel', 'Truk Dobel', 'Pickup']),
                    TextInput::make('capacity_kg')
                        ->label('Kapasitas')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->suffix('kg'),
                    TextInput::make('brand')
                        ->label('Merek')
                        ->maxLength(100)
                        ->placeholder('Mitsubishi'),
                    TextInput::make('model')
                        ->label('Model')
                        ->maxLength(100)
                        ->placeholder('Canter'),
                    Select::make('status')
                        ->label('Status')
                        ->options(VehicleStatus::class)
                        ->default(VehicleStatus::Ready->value)
                        ->required(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('plate_number')
                    ->label('Kendaraan')
                    ->searchable()
                    ->sortable()
                    ->weight(FontWeight::Bold)
                    ->description(fn (Vehicle $record): string => $record->name),
                TextColumn::make('type')
                    ->label('Jenis')
                    ->searchable(),
                TextColumn::make('capacity_label')
                    ->label('Kapasitas')
                    ->sortable(query: fn ($query, string $direction) => $query->orderBy('capacity_kg', $direction)),
                TextColumn::make('driver.user.name')
                    ->label('Driver')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
            ])
            ->defaultSort('vehicle_code')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(VehicleStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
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
            'index' => Pages\ListVehicles::route('/'),
            'create' => Pages\CreateVehicle::route('/create'),
            'edit' => Pages\EditVehicle::route('/{record}/edit'),
        ];
    }
}