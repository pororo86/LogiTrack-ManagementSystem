@php
    $uid = 'fleetmap';
    $interval = max(5, (int) config('logitrack.location_interval_seconds')) * 1000;
    $withList = $withList ?? false;
    $height = $height ?? 440;
@endphp

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">

<div wire:ignore style="display:flex; gap:1rem; flex-wrap:wrap; align-items:stretch;">
    <div style="flex:2 1 420px; min-width:0;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; flex-wrap:wrap; margin-bottom:.5rem;">
            <div id="{{ $uid }}-legend" style="display:flex; gap:.9rem; flex-wrap:wrap; font-size:.8rem;"></div>
            <span id="{{ $uid }}-live" style="font-size:.75rem; padding:.15rem .6rem; border-radius:9999px; background:rgba(128,128,128,.15);">Menunggu skrip...</span>
        </div>
        <div id="{{ $uid }}-map" style="height:{{ $height }}px; width:100%; border-radius:12px; z-index:0;"></div>
    </div>

    <div style="flex:1 1 280px; min-width:0; display:flex; flex-direction:column; gap:.75rem;">
        @if ($withList)
            <input id="{{ $uid }}-search" type="search" placeholder="Cari driver / plat nomor..."
                   style="width:100%; padding:.5rem .75rem; border:1px solid rgba(128,128,128,.4); border-radius:.5rem; background:transparent; color:inherit;">
            <div id="{{ $uid }}-list" style="overflow-y:auto; max-height:{{ max(160, $height - 230) }}px;"></div>
        @endif
        <div id="{{ $uid }}-detail" style="border:1px solid rgba(128,128,128,.3); border-radius:.75rem; padding:.9rem;"></div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
(function () {
    var uid = @js($uid);
    var url = @js(route('monitoring.fleet', [], false));
    var withList = @js($withList);
    var every = @js($interval);

    function status(text, color) {
        var el = document.getElementById(uid + '-live');
        if (!el) { return; }
        el.textContent = text;
        el.style.color = color || '';
    }

    try {
        status('Skrip berjalan...');

        var mapEl = document.getElementById(uid + '-map');
        if (!mapEl) { return; }
        if (mapEl._leaflet_id) { return; }
        if (typeof L === 'undefined') {
            status('Leaflet tidak termuat (cek internet atau pemblokir)', '#dc2626');
            return;
        }

        var COLORS = { moving: '#2563eb', waiting: '#f59e0b', late: '#dc2626', done: '#16a34a' };
        var LEGEND = [['moving', 'Dalam Perjalanan'], ['waiting', 'Menunggu'], ['late', 'Terlambat'], ['done', 'Terkirim']];

        function h(tag, attrs, kids) {
            var el = document.createElement(tag);
            Object.keys(attrs || {}).forEach(function (k) {
                if (k === 'style') { el.style.cssText = attrs[k]; }
                else if (k === 'text') { el.textContent = attrs[k]; }
                else if (k === 'onclick') { el.addEventListener('click', attrs[k]); }
                else { el.setAttribute(k, attrs[k]); }
            });
            (kids || []).forEach(function (c) { if (c) { el.appendChild(c); } });
            return el;
        }

        var map = L.map(mapEl).setView([-6.2, 106.82], 11);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);
        setTimeout(function () { map.invalidateSize(); }, 250);

        var legend = document.getElementById(uid + '-legend');
        LEGEND.forEach(function (l) {
            legend.appendChild(h('span', { style: 'display:inline-flex; align-items:center; gap:.35rem;' }, [
                h('span', { style: 'width:.7rem; height:.7rem; border-radius:50%; background:' + COLORS[l[0]] }),
                h('span', { text: l[1] })
            ]));
        });
        legend.appendChild(h('span', { text: 'Pudar = tidak ada kabar', style: 'opacity:.6;' }));

        var markers = {};
        var items = {};
        var order = [];
        var selected = null;
        var fitted = false;
        var query = '';
        var timer = null;

        function icon(it) {
            var dot = '<div style="width:26px;height:26px;border-radius:50%;background:' + (COLORS[it.state] || '#6b7280') +
                ';border:3px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.45);' + (it.stale ? 'opacity:.45;' : '') + '"></div>';
            return L.divIcon({ className: '', html: dot, iconSize: [26, 26], iconAnchor: [13, 13] });
        }

        function chip(it) {
            return h('span', {
                text: it.state_label,
                style: 'font-size:.72rem; padding:.15rem .55rem; border-radius:9999px; color:#fff; white-space:nowrap; background:' + (COLORS[it.state] || '#6b7280')
            });
        }

        function popupNode(it) {
            var speed = it.speed_kmh !== null ? it.speed_kmh + ' km/j' : 'Kecepatan: -';
            var acc = it.accuracy !== null ? ' · ±' + Math.round(it.accuracy) + ' m' : '';
            return h('div', { style: 'min-width:170px;' }, [
                h('strong', { text: it.plate + ' · ' + it.name }),
                h('div', { text: it.state_label + (it.stale ? ' (tidak ada kabar)' : '') }),
                it.shipment_number ? h('div', { text: it.shipment_number }) : null,
                h('div', { text: speed + acc }),
                h('div', { text: it.updated_label || 'Belum ada lokasi', style: 'opacity:.7; font-size:.8rem;' })
            ]);
        }

        function select(id, pan) {
            selected = id;
            if (pan && markers[id]) {
                map.setView(markers[id].getLatLng(), Math.max(map.getZoom(), 15));
                markers[id].openPopup();
            }
            renderList();
            renderDetail();
        }

        function renderList() {
            if (!withList) { return; }
            var box = document.getElementById(uid + '-list');
            box.textContent = '';
            var q = query.toLowerCase();
            var shown = order.filter(function (it) {
                return !q || (it.name + ' ' + it.plate + ' ' + (it.shipment_number || '')).toLowerCase().indexOf(q) !== -1;
            });
            if (!shown.length) {
                box.appendChild(h('div', { text: 'Tidak ada armada.', style: 'opacity:.7; font-size:.85rem; padding:.5rem;' }));
                return;
            }
            shown.forEach(function (it) {
                box.appendChild(h('div', {
                    style: 'display:flex; justify-content:space-between; align-items:center; gap:.5rem; padding:.5rem .6rem; border-radius:.5rem; cursor:pointer;' +
                        (it.id === selected ? ' background:rgba(37,99,235,.12);' : ''),
                    onclick: function () { select(it.id, true); }
                }, [
                    h('div', { style: 'min-width:0;' }, [
                        h('div', { text: it.plate, style: 'font-weight:600;' }),
                        h('div', { text: it.name + (it.stale ? ' · tidak ada kabar' : ''), style: 'font-size:.78rem; opacity:.7;' })
                    ]),
                    chip(it)
                ]));
            });
        }

        function row(label, value) {
            return h('div', { style: 'display:flex; justify-content:space-between; gap:.75rem; font-size:.85rem; padding:.2rem 0;' }, [
                h('span', { text: label, style: 'opacity:.7;' }),
                value
            ]);
        }

        function renderDetail() {
            var box = document.getElementById(uid + '-detail');
            box.textContent = '';
            var it = items[selected];

            if (!it) {
                box.appendChild(h('div', {
                    text: 'Pilih kendaraan pada peta' + (withList ? ' atau daftar' : '') + ' untuk melihat detail pengiriman.',
                    style: 'opacity:.7; font-size:.85rem;'
                }));
                return;
            }

            var number = it.shipment_number
                ? (it.shipment_url
                    ? h('a', { href: it.shipment_url, text: it.shipment_number, style: 'text-decoration:underline; font-weight:600;' })
                    : h('span', { text: it.shipment_number }))
                : h('span', { text: '-' });

            box.appendChild(h('div', { style: 'display:flex; justify-content:space-between; align-items:center; margin-bottom:.4rem;' }, [
                h('strong', { text: 'Detail Pengiriman' }),
                chip(it)
            ]));
            box.appendChild(row('No. Pengiriman', number));
            box.appendChild(row('Plat Kendaraan', h('span', { text: it.plate })));
            box.appendChild(row('Driver', h('span', { text: it.name })));
            box.appendChild(row('Tujuan', h('span', { text: it.destination || '-' })));
            box.appendChild(row('Estimasi Tiba', h('span', { text: it.eta || '-' })));
            box.appendChild(row('Kecepatan', h('span', { text: it.speed_kmh !== null ? it.speed_kmh + ' km/j' : '-' })));
            box.appendChild(row('Update terakhir', h('span', { text: it.updated_label || 'Belum ada lokasi' })));

            if (it.progress !== null) {
                var bar = h('div', { style: 'height:.5rem; border-radius:9999px; background:rgba(128,128,128,.25); overflow:hidden; margin-top:.35rem;' }, [
                    h('div', { style: 'height:100%; background:#2563eb; width:' + Math.max(0, Math.min(100, it.progress)) + '%;' })
                ]);
                box.appendChild(row('Progress', h('strong', { text: it.progress + '%' })));
                box.appendChild(bar);
            }
        }

        function render(data) {
            var seen = {};
            items = {};
            order = data.items;

            data.items.forEach(function (it) {
                items[it.id] = it;
                if (it.lat === null || it.lng === null) { return; }
                seen[it.id] = true;
                var ll = [it.lat, it.lng];

                if (markers[it.id]) {
                    markers[it.id].setLatLng(ll);
                    markers[it.id].setIcon(icon(it));
                    markers[it.id].setPopupContent(popupNode(it));
                } else {
                    markers[it.id] = L.marker(ll, { icon: icon(it) }).addTo(map).bindPopup(popupNode(it));
                    markers[it.id].on('click', function () { select(it.id, false); });
                }
            });

            Object.keys(markers).forEach(function (id) {
                if (!seen[id]) { map.removeLayer(markers[id]); delete markers[id]; }
            });

            if (!fitted) {
                var pts = Object.keys(markers).map(function (k) { return markers[k].getLatLng(); });
                if (pts.length) { map.fitBounds(pts, { padding: [40, 40], maxZoom: 14 }); fitted = true; }
            }

            renderList();
            renderDetail();
        }

        function tick() {
            if (!document.body.contains(mapEl)) { clearInterval(timer); return; }
            if (document.hidden) { return; }

            fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
                .then(function (data) { render(data); status('Diperbarui ' + data.generated_at_label + ' WIB', '#16a34a'); })
                .catch(function (e) { status('Terputus (' + e.message + '), mencoba lagi...', '#dc2626'); });
        }

        if (withList) {
            document.getElementById(uid + '-search').addEventListener('input', function (e) {
                query = e.target.value || '';
                renderList();
            });
        }

        document.addEventListener('visibilitychange', function () { if (!document.hidden) { tick(); } });
        renderDetail();
        status('Mengambil data...');
        tick();
        timer = setInterval(tick, every);
    } catch (e) {
        status('Gagal: ' + e.message, '#dc2626');
    }
})();
</script>