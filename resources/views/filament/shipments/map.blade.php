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

@include('filament.partials.realtime')

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">

<div wire:ignore>
    <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; flex-wrap:wrap; margin-bottom:.5rem; font-size:.8rem;">
        <span id="{{ $mapId }}-notice" style="opacity:.85;"></span>
        <span id="{{ $mapId }}-rt" style="padding:.15rem .6rem; border-radius:9999px; background:rgba(128,128,128,.15);">Realtime: menunggu...</span>
    </div>
    <div id="{{ $mapId }}" style="height: 400px; width: 100%; border-radius: 12px; z-index: 0;"></div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
    (function () {
        var mapId = @js($mapId);
        var el = document.getElementById(mapId);
        if (!el || el._leaflet_id || typeof L === 'undefined') { return; }

        var shipmentId = @js($shipment->id);
        var data = @js(['destinations' => $destinations, 'warehouse' => $warehouse, 'track' => $track, 'last' => $track->last()]);
        var map = L.map(el);
        var bounds = [];

        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        function badge(color, text) {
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
            L.marker([item.lat, item.lng], { icon: badge(color, text) }).addTo(map).bindPopup(popup);
            bounds.push([item.lat, item.lng]);
        }

        data.destinations.forEach(function (d) {
            place(d, d.seq + '. ' + d.name, d.done ? '#16a34a' : '#2563eb', d.seq);
        });

        if (data.warehouse) { place(data.warehouse, 'Warehouse: ' + data.warehouse.name, '#7c3aed', 'W'); }

        // Selalu dibuat (walau kosong) supaya bisa bertambah saat titik baru masuk.
        var line = L.polyline(data.track, { color: '#2563eb', weight: 4, opacity: 0.8 }).addTo(map);
        data.track.forEach(function (p) { bounds.push(p); });

        var lastMarker = null;
        function setLast(ll) {
            if (lastMarker) { lastMarker.setLatLng(ll); return; }
            var popup = document.createElement('div');
            popup.textContent = 'Posisi terakhir driver';
            lastMarker = L.circleMarker(ll, { radius: 9, color: '#fff', weight: 3, fillColor: '#dc2626', fillOpacity: 1 })
                .addTo(map).bindPopup(popup);
        }

        if (data.last) { setLast(data.last); bounds.push(data.last); }

        if (bounds.length) {
            map.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });
        } else {
            map.setView([-6.2, 106.82], 11);
        }

        setTimeout(function () { map.invalidateSize(); }, 250);

        // ---------- realtime ----------

        function clock(iso) {
            var d = new Date(iso);
            function two(n) { return String(n).padStart(2, '0'); }
            return two(d.getHours()) + ':' + two(d.getMinutes()) + ':' + two(d.getSeconds());
        }

        function notice(text, reloadable) {
            var box = document.getElementById(mapId + '-notice');
            if (!box) { return; }
            box.textContent = text;
            if (reloadable) {
                var link = document.createElement('a');
                link.href = '#';
                link.textContent = 'Muat ulang halaman';
                link.style.textDecoration = 'underline';
                link.addEventListener('click', function (e) { e.preventDefault(); window.location.reload(); });
                box.appendChild(link);
            }
        }

        var RT_TEXT = {
            connected: ['Realtime aktif', '#16a34a'],
            connecting: ['Menyambung realtime...', ''],
            down: ['Realtime terputus', '#d97706'],
            denied: ['Realtime ditolak (tidak ada izin)', '#dc2626'],
            missing: ['Realtime tidak tersedia (berkas pusher tidak termuat)', '#dc2626'],
            unconfigured: ['Realtime belum dikonfigurasi', '#d97706']
        };

        var RT = window.LogiTrackRealtime;
        var rtBadge = document.getElementById(mapId + '-rt');

        function showState(s) {
            var v = RT_TEXT[s] || RT_TEXT.down;
            if (rtBadge) { rtBadge.textContent = v[0]; rtBadge.style.color = v[1]; }
        }

        if (!RT) { showState('missing'); return; }

        RT.onState(showState);

        RT.on('shipments', 'location.updated', function (p) {
            if (p.shipment_id !== shipmentId) { return; }

            var ll = [p.latitude, p.longitude];
            line.addLatLng(ll);
            setLast(ll);
            if (!map.getBounds().contains(ll)) { map.panTo(ll); }
            notice('Posisi terakhir ' + clock(p.recorded_at) + '. ');
        });

        RT.on('shipments', 'shipment.status', function (p) {
            if (p.shipment_id !== shipmentId) { return; }
            notice('Status berubah menjadi "' + p.status_label + '". ', true);
        });

        RT.on('shipments', 'validation.submitted', function (p) {
            if (p.shipment_id !== shipmentId) { return; }
            notice('Bukti validasi baru: ' + p.type_label + (p.gps_valid ? ' (GPS valid). ' : ' (GPS tidak valid). '), true);
        });
    })();
</script>