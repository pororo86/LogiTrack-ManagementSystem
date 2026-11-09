<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ShipmentResource;
use App\Models\Shipment;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestShipments extends TableWidget
{
    protected int|string|array $columnSpan = 2;

    protected static ?int $sort = 3;

    public function table(Table $table): Table
    {
        return $table
            ->heading('Daftar Pengiriman Terbaru')
            ->query(
                Shipment::query()
                    ->with(['driver.user', 'vehicle', 'destinations'])
                    ->latest()
                    ->limit(5)
            )
            ->paginated(false)
            ->columns([
                TextColumn::make('shipment_number')
                    ->label('No. Pengiriman')
                    ->weight(FontWeight::Bold),
                TextColumn::make('destinations_summary')
                    ->label('Tujuan')
                    ->state(function (Shipment $record): string {
                        $names = $record->destinations->pluck('company_name');

                        return $names->isEmpty()
                            ? '-'
                            : $names->first().($names->count() > 1 ? ' +'.($names->count() - 1) : '');
                    }),
                TextColumn::make('driver.user.name')
                    ->label('Driver')
                    ->placeholder('Belum ditugaskan'),
                TextColumn::make('vehicle.plate_number')
                    ->label('Kendaraan')
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (Shipment $record): string => $record->is_late ? 'Terlambat' : $record->status->getLabel())
                    ->color(fn (Shipment $record): string => $record->is_late ? 'danger' : $record->status->getColor()),
                TextColumn::make('eta_at')
                    ->label('Estimasi Tiba')
                    ->dateTime('H:i')
                    ->placeholder('-'),
            ])
            ->recordUrl(fn (Shipment $record): string => ShipmentResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                Action::make('all')
                    ->label('Lihat Semua')
                    ->url(ShipmentResource::getUrl('index'))
                    ->link(),
            ]);
    }
}