@php
    $shipment = $getRecord();
    $shipment->loadMissing(['destinations', 'warehouse']);

    $destinations = $shipment->destinations->map(fn ($d) => [
        'seq' => $d->sequence,
        'name' => $d->company_name,
        'lat' => $d->latitude,
        'lng' => $d->longitude,
        'radius' => $d->validation_radius,
        'done' => in_array($d->status, [\App\Enums\DestinationStatus::Completed, \App\Enums\DestinationStatus::Skipped], true),
    ])->values();

    $warehouse = $shipment->warehouse?->hasCoordinates() ? [
        'name' => $shipment->warehouse->name,
        'lat' => $shipment->warehouse->latitude,
        'lng' => $shipment->warehouse->longitude,
        'radius' => $shipment->warehouse->validation_radius,
    ] : null;

    $track = \App\Models\DriverLocation::where('shipment_id', $shipment->id)
        ->orderBy('id')->limit(3000)->get(['latitude', 'longitude'])
        ->map(fn ($l) => [$l->latitude, $l->longitude])->values();

    $mapId = 'shipment-map-'.$shipment->id;
@endphp

<div wire:ignore>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
    <div id="{{ $mapId }}" style="height: 400px; width: 100%; border-radius: 12px; z-index: 0;"></div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
    (function () {
        var el = document.getElementById(@js($mapId));
        if (!el || el._leaflet_id || typeof L === 'undefined') { return; }

        var data = @js(['destinations' => $destinations, 'warehouse' => $warehouse, 'track' => $track, 'last' => $track->last()]);
        var map = L.map(el);
        var bounds = [];

        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        function badge(text, color) {
            return L.divIcon({
                className: '', iconSize: [28, 28], iconAnchor: [14, 14],
                html: '<div style="width:28px;height:28px;border-radius:50%;background:' + color +
                    ';color:#fff;font:600 12px sans-serif;display:flex;align-items:center;justify-content:center;' +
                    'border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4)">' + text + '</div>'
            });
        }

        function place(item, label, color, text) {
            var popup = document.createElement('div');
            popup.textContent = label;
            L.circle([item.lat, item.lng], { radius: item.radius, color: color, weight: 1, fillOpacity: 0.08 }).addTo(map);
            L.marker([item.lat, item.lng], { icon: badge(text, color) }).addTo(map).bindPopup(popup);
            bounds.push([item.lat, item.lng]);
        }

        data.destinations.forEach(function (d) {
            place(d, d.seq + '. ' + d.name, d.done ? '#16a34a' : '#2563eb', d.seq);
        });

        if (data.warehouse) { place(data.warehouse, 'Warehouse: ' + data.warehouse.name, '#7c3aed', 'W'); }

        if (data.track.length > 1) {
            L.polyline(data.track, { color: '#2563eb', weight: 4, opacity: 0.8 }).addTo(map);
            data.track.forEach(function (p) { bounds.push(p); });
        }

        if (data.last) {
            var popup = document.createElement('div');
            popup.textContent = 'Posisi terakhir driver';
            L.circleMarker(data.last, { radius: 9, color: '#fff', weight: 3, fillColor: '#dc2626', fillOpacity: 1 })
                .addTo(map).bindPopup(popup);
            bounds.push(data.last);
        }

        if (bounds.length) {
            map.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });
        } else {
            map.setView([-6.2, 106.82], 11);
        }

        setTimeout(function () { map.invalidateSize(); }, 250);
    })();
</script>