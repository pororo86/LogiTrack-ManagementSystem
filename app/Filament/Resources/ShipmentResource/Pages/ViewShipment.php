<?php

namespace App\Filament\Resources\ShipmentResource\Pages;

use App\Enums\FailureCategory;
use App\Filament\Resources\ShipmentResource;
use App\Models\Company;
use App\Models\Shipment;
use App\Services\ShipmentService;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class ViewShipment extends ViewRecord
{
        private function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    protected static string $resource = ShipmentResource::class;

    protected function getHeaderActions(): array
    {
        $canChange = fn (Shipment $record): bool => ! $record->status->isFinal()
            && $this->currentUser()->can('shipments.update');

        return [
            Action::make('details')
                ->label('Ubah Muatan & Estimasi')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->visible($canChange)
                ->fillForm(fn (Shipment $record): array => [
                    'eta_at' => $record->eta_at,
                    'cargo_type' => $record->cargo_type,
                    'package_count' => $record->package_count,
                    'total_weight_kg' => $record->total_weight_kg,
                    'warehouse_id' => $record->warehouse_id,
                    'return_to_warehouse' => $record->return_to_warehouse,
                ])
                ->form([
                    DateTimePicker::make('eta_at')->label('Estimasi Tiba (WIB)')->seconds(false),
                    TextInput::make('cargo_type')->label('Jenis Barang')->maxLength(255),
                    TextInput::make('package_count')->label('Jumlah Paket')->numeric()->integer()->minValue(0),
                    TextInput::make('total_weight_kg')->label('Berat Total (kg)')->numeric()->minValue(0),
                    Select::make('warehouse_id')->label('Warehouse')
                        ->options(fn (): array => Company::where('type', 'warehouse')->orderBy('name')->pluck('name', 'id')->all()),
                    Toggle::make('return_to_warehouse')->label('Kembali ke warehouse setelah selesai'),
                ])
                ->action(function (array $data, Shipment $record): void {
                    app(ShipmentService::class)->adminUpdate($record, $this->currentUser(), $data);
                    $record->refresh();

                    Notification::make()->title('Pengiriman diperbarui')->success()->send();
                }),

            Action::make('cancel')
                ->label('Batalkan Pengiriman')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible($canChange)
                ->requiresConfirmation()
                ->modalHeading('Batalkan pengiriman?')
                ->modalDescription('Pengiriman ditandai gagal. Driver dan kendaraan dibebaskan. Tindakan ini tidak dapat dibatalkan.')
                ->form([
                    Select::make('failure_category')
                        ->label('Kategori')
                        ->options(FailureCategory::class)
                        ->required(),
                    Textarea::make('reason')
                        ->label('Alasan')
                        ->required()
                        ->maxLength(500),
                ])
                ->action(function (array $data, Shipment $record): void {
    $failureCategory = $data['failure_category'] instanceof FailureCategory
        ? $data['failure_category']
        : FailureCategory::from($data['failure_category']);

    app(ShipmentService::class)->cancel(
        $record,
        $this->currentUser(),
        $failureCategory,
        $data['reason'],
    );

    $record->refresh();

    Notification::make()
        ->title('Pengiriman dibatalkan')
        ->success()
        ->send();
}),
        ];
    }
}