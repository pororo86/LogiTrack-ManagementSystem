<?php

namespace App\Jobs;

use App\Filament\Resources\ShipmentResource;
use App\Models\Shipment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Notifikasi ke admin dan staff aktif (ikon lonceng di panel). */
class SendShipmentNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @param  string  $event  assigned | arrived | completed
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $event,
        public int $shipmentId,
        public array $context = [],
    ) {
        $this->onQueue('high');
    }

    /** @return int[] */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(): void
    {
        $shipment = Shipment::with(['driver.user', 'destinations'])->find($this->shipmentId);
        if ($shipment === null) {
            return;
        }

        $message = $this->message($shipment);
        if ($message === null) {
            return;
        }

        $recipients = User::query()->where('is_active', true)->role(['admin', 'staff'])->get();
        if ($recipients->isEmpty()) {
            return;
        }

        [$title, $body, $icon, $color] = $message;

        Notification::make()
            ->title($title)
            ->body($body)
            ->icon($icon)
            ->iconColor($color)
            ->actions([
                Action::make('view')
                    ->label('Lihat')
                    ->button()
                    ->url(ShipmentResource::getUrl('view', ['record' => $shipment->id], isAbsolute: false, panel: 'admin')),
            ])
            ->sendToDatabase($recipients);
    }

    /** @return array{0: string, 1: string, 2: string, 3: string}|null */
    private function message(Shipment $shipment): ?array
    {
        $driver = $shipment->driver?->user?->name ?? 'Driver';
        $number = $shipment->shipment_number;

        return match ($this->event) {
            'assigned' => [
                'Pengiriman diambil driver',
                "{$driver} mengambil pengiriman {$number} ({$shipment->destinations->count()} tujuan).",
                'heroicon-o-truck',
                'info',
            ],
            'arrived' => [
                'Driver tiba di tujuan',
                "{$driver} tiba di ".($this->context['destination'] ?? 'tujuan')." (pengiriman {$number}).",
                'heroicon-o-map-pin',
                'primary',
            ],
            'completed' => [
                'Pengiriman selesai',
                "Pengiriman {$number} telah diselesaikan oleh {$driver}.",
                'heroicon-o-check-circle',
                'success',
            ],
            default => null,
        };
    }

        /** @return string[] */
    public function tags(): array
    {
        return ['shipment:'.$this->shipmentId, 'event:'.$this->event];
    }
}