<?php

namespace App\Filament\Resources;

use App\Enums\ShipmentStatus;
use App\Filament\Resources\ShipmentResource\Pages;
use App\Models\Company;
use App\Models\Shipment;
use App\Services\ShipmentNumberGenerator;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use App\Models\User;
use Illuminate\Support\Facades\Auth;


class ShipmentResource extends Resource
{
    protected static ?string $model = Shipment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Pengiriman';

    protected static ?string $modelLabel = 'Pengiriman';

    protected static ?string $pluralModelLabel = 'Pengiriman';

    protected static ?string $recordTitleAttribute = 'shipment_number';

    protected static ?int $navigationSort = 2;

    // ---- Hak akses: dari izin Spatie, terpisah dari ShipmentPolicy milik API driver.

    private static function allows(string $permission): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can($permission);
    }

    public static function canViewAny(): bool
    {
        return static::allows('shipments.view');
    }

    public static function canView(Model $record): bool
    {
        return static::allows('shipments.view');
    }

    public static function canCreate(): bool
    {
        return static::allows('shipments.create');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // perubahan lewat aksi di halaman detail
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['driver.user', 'vehicle', 'destinations']);
    }

    // ---- Form Buat Pengiriman

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Dasar Pengiriman')
                ->description('Isi nomor pengiriman dan perusahaan tujuan. Driver dan kendaraan dilengkapi dari aplikasi mobile.')
                ->schema([
                    TextInput::make('shipment_number')
                        ->label('Nomor Pengiriman')
                        ->required()
                        ->maxLength(40)
                        ->default(fn (): string => app(ShipmentNumberGenerator::class)->next())
                        ->unique(Shipment::class, 'shipment_number')
                        ->helperText('Dibuat otomatis dan boleh diubah. Driver memasukkan nomor ini di aplikasi mobile untuk mengambil pengiriman.')
                        ->columnSpanFull(),
                    Repeater::make('destinations')
                        ->label('Tujuan Pengiriman')
                        ->schema([
                            Select::make('company_id')
                                ->label('Perusahaan tujuan')
                                ->options(fn (): array => static::companyOptions())
                                ->searchable()
                                ->required()
                                ->distinct()
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                        ])
                        ->defaultItems(1)
                        ->minItems(1)
                        ->maxItems(20)
                        ->addActionLabel('Tambah Tujuan')
                        ->reorderable()
                        ->columnSpanFull(),
                ]),

            Section::make('Muatan dan Estimasi (opsional)')
                ->schema([
                    TextInput::make('cargo_type')->label('Jenis Barang')->maxLength(255),
                    TextInput::make('package_count')->label('Jumlah Paket')->numeric()->integer()->minValue(0)->suffix('koli'),
                    TextInput::make('total_weight_kg')->label('Berat Total')->numeric()->minValue(0)->suffix('kg'),
                    DateTimePicker::make('eta_at')->label('Estimasi Tiba (WIB)')->seconds(false),
                    Select::make('warehouse_id')
                        ->label('Warehouse')
                        ->options(fn (): array => Company::where('type', 'warehouse')
                            ->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('Warehouse bawaan'),
                    Toggle::make('return_to_warehouse')->label('Kembali ke warehouse setelah selesai'),
                ])
                ->columns(2)
                ->collapsed(),
        ]);
    }

    /** Hanya perusahaan aktif dengan koordinat yang boleh dijadikan tujuan. */
    public static function companyOptions(): array
    {
        return Company::where('type', 'customer')
            ->where('status', 'active')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    // ---- Tabel Daftar Pengiriman

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('shipment_number')
                    ->label('No. Pengiriman')
                    ->searchable()
                    ->sortable()
                    ->weight(FontWeight::Bold),
                TextColumn::make('destinations_summary')
                    ->label('Tujuan')
                    ->state(function (Shipment $record): string {
                        $names = $record->destinations->pluck('company_name');
                        if ($names->isEmpty()) {
                            return '-';
                        }

                        return $names->take(2)->implode(', ')
                            .($names->count() > 2 ? ' +'.($names->count() - 2) : '');
                    })
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'destinations',
                        fn (Builder $q) => $q->whereRaw('LOWER(company_name) LIKE ?', ['%'.mb_strtolower($search).'%'])
                    )),
                TextColumn::make('driver.user.name')
                    ->label('Driver (Mobile)')
                    ->placeholder('Belum ditugaskan'),
                TextColumn::make('vehicle.plate_number')
                    ->label('Kendaraan (Mobile)')
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Status (Mobile)')
                    ->badge()
                    ->formatStateUsing(fn (Shipment $record): string => $record->is_late ? 'Terlambat' : $record->status->getLabel())
                    ->color(fn (Shipment $record): string => $record->is_late ? 'danger' : $record->status->getColor()),
                TextColumn::make('eta_at')
                    ->label('Estimasi (Mobile)')
                    ->dateTime('d M, H:i')
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(ShipmentStatus::class),
                SelectFilter::make('period')
                    ->label('Periode')
                    ->options(fn (): array => static::monthOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }

                        $start = Carbon::createFromFormat('Y-m-d', $data['value'].'-01', 'Asia/Jakarta')->startOfDay();

                        return $query->whereBetween('created_at', [
                            $start->copy()->utc(),
                            $start->copy()->endOfMonth()->utc(),
                        ]);
                    }),
            ])
            ->recordActions([
                ViewAction::make()->label('Detail'),
            ]);
    }

    /** 12 bulan terakhir: "2026-11" => "November 2026". */
    public static function monthOptions(): array
    {
        $options = [];

        for ($i = 0; $i < 12; $i++) {
            $month = now('Asia/Jakarta')->startOfMonth()->subMonths($i);
            $options[$month->format('Y-m')] = $month->copy()->locale('id')->translatedFormat('F Y');
        }

        return $options;
    }

    // ---- Halaman Detail

    public static function infolist(Schema $schema): Schema
    {
        $statusText = fn (Shipment $record): string => $record->is_late ? 'Terlambat' : $record->status->getLabel();
        $statusColor = fn (Shipment $record): string => $record->is_late ? 'danger' : $record->status->getColor();

        return $schema->components([
            Section::make('Informasi Pengiriman')
                ->schema([
                    TextEntry::make('shipment_number')->label('No. Pengiriman')->weight(FontWeight::Bold)->copyable(),
                    TextEntry::make('status')->label('Status')->badge()
                        ->formatStateUsing($statusText)->color($statusColor),
                    TextEntry::make('eta_at')->label('Estimasi Tiba')->dateTime('d M Y, H:i')->placeholder('Belum diatur'),
                    TextEntry::make('company_name')->label('Perusahaan Pengirim')->placeholder('-'),
                    TextEntry::make('created_at')->label('Dibuat')->dateTime('d M Y, H:i'),
                    TextEntry::make('start_time')->label('Berangkat')->dateTime('d M Y, H:i')->placeholder('-'),
                    TextEntry::make('completed_at')->label('Selesai')->dateTime('d M Y, H:i')->placeholder('-'),
                    TextEntry::make('cancelled_reason')->label('Alasan Pembatalan')->placeholder('-')
                        ->visible(fn (Shipment $record): bool => $record->status === ShipmentStatus::Cancelled),
                    TextEntry::make('failure_category')->label('Kategori Gagal')->placeholder('-')
                        ->visible(fn (Shipment $record): bool => $record->status === ShipmentStatus::Cancelled),
                ])
                ->columns(3),

            Section::make('Driver dan Muatan')
                ->schema([
                    TextEntry::make('driver.user.name')->label('Driver')->placeholder('Belum ditugaskan'),
                    TextEntry::make('driver.phone')->label('Telepon')->placeholder('-'),
                    TextEntry::make('vehicle.plate_number')->label('Kendaraan')->placeholder('-'),
                    TextEntry::make('cargo_type')->label('Jenis Barang')->placeholder('-'),
                    TextEntry::make('package_count')->label('Jumlah Paket')->placeholder('-'),
                    TextEntry::make('total_weight_kg')->label('Berat Total')->suffix(' kg')->placeholder('-'),
                ])
                ->columns(3),

            Section::make('Peta Perjalanan')
                ->description('Tujuan beserta radius validasi, jejak GPS, dan posisi terakhir driver.')
                ->schema([
                    ViewEntry::make('map')->view('filament.shipments.map')->hiddenLabel(),
                ]),

            Section::make('Tujuan Pengiriman')
                ->schema([
                    ViewEntry::make('destinations_list')->view('filament.shipments.destinations')->hiddenLabel(),
                ])
                ->columnSpanFull(),

            Section::make('Riwayat Perjalanan')
                ->description('Pembaruan status pengiriman.')
                ->schema([
                    ViewEntry::make('timeline')->view('filament.shipments.timeline')->hiddenLabel(),
                ]),

            Section::make('Bukti Validasi')
                ->description('Foto dan koordinat GPS dari driver. Jarak dihitung ulang oleh server.')
                ->schema([
                    ViewEntry::make('proofs')->view('filament.shipments.validations')->hiddenLabel(),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListShipments::route('/'),
            'create' => Pages\CreateShipment::route('/create'),
            'view' => Pages\ViewShipment::route('/{record}'),
        ];
    }
}