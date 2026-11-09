<?php

namespace App\Filament\Resources\ShipmentResource\Pages;

use App\Filament\Resources\ShipmentResource;
use App\Services\ShipmentService;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use Illuminate\Support\Facades\Auth;


class CreateShipment extends CreateRecord
{
    protected static string $resource = ShipmentResource::class;

    /** Seluruh pembuatan lewat service (nomor, salinan tujuan, riwayat, audit). */
        protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = Auth::user();

        return app(ShipmentService::class)->createDraftByAdmin($user, $data);
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Buat Pengiriman');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Pengiriman berhasil dibuat';
    }
}