@php
    $uid = 'fleetmap';
    $withList = $withList ?? false;
    $height = $height ?? 440;
    $fallbackMs = max(5, (int) config('logitrack.location_interval_seconds')) * 1000;
@endphp

@include('filament.partials.realtime')

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">

<div wire:ignore style="display:flex; gap:1rem; flex-wrap:wrap; align-items:stretch;">
    <div style="flex:2 1 420px; min-width:0;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; flex-wrap:wrap; margin-bottom:.5rem;">
            <div id="{{ $uid }}-legend" style="display:flex; gap:.9rem; flex-wrap:wrap; font-size:.8rem;"></div>
            <div style="display:flex; gap:.4rem; flex-wrap:wrap;">
                <span id="{{ $uid }}-rt" style="font-size:.75rem; padding:.15rem .6rem; border-radius:9999px; background:rgba(128,128,128,.15);">Realtime: menunggu...</span>
                <span id="{{ $uid }}-live" style="font-size:.75rem; padding:.15rem .6rem; border-radius:9999px; background:rgba(128,128,128,.15);">Menunggu skrip...</span>
            </div>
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
    var fallbackMs = @js($fallbackMs);
    var connectedMs = 30000;

    function badge(id, text, color) {
        var el = document.getElementById(uid + '-' + id);
        if (!el) { return; }
        el.textContent = text;
        el.style.color = color || '';
    }

    function status(text, color) { badge('live', text, color); }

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
        var routeLine = null;
        var fitted = false;
        var query = '';

        var RT = window.LogiTrackRealtime || null;
        var rtState = 'connecting';
        var pollTimer = null;
        var refreshTimer = null;
        var fetching = false;
        var again = false;

        /** "5 detik lalu", dihitung di browser dari waktu titik terakhir. */
        function agoText(it) {
            if (!it.recorded_at) { return it.updated_label || 'Belum ada lokasi'; }

            var s = Math.max(0, Math.round((Date.now() - Date.parse(it.recorded_at)) / 1000));
            if (s < 5) { return 'baru saja'; }
            if (s < 60) { return s + ' detik lalu'; }
            if (s < 3600) { return Math.round(s / 60) + ' menit lalu'; }
            return Math.round(s / 3600) + ' jam lalu';
        }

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

                /** Tautan Street View: gratis, tanpa kunci API (Google Maps URLs), dibuka di tab baru. */
        function svUrl(lat, lng, heading) {
            if (lat === null || lat === undefined || lng === null || lng === undefined) { return null; }
            lat = Number(lat); lng = Number(lng);
            if (!isFinite(lat) || !isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) { return null; }

            var u = 'https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=' +
                encodeURIComponent(lat.toFixed(6) + ',' + lng.toFixed(6));

            var hd = Number(heading);
            if (heading !== null && heading !== undefined && isFinite(hd) && hd >= 0) {
                u += '&heading=' + (Math.round(hd) % 360);
            }
            return u;
        }

        function streetViewRow(it) {
            var kids = [];
            var here = svUrl(it.lat, it.lng, it.heading);
            var dest = svUrl(it.destination_lat, it.destination_lng, null);

            if (here) { kids.push(h('a', { href: here, text: 'Street View posisi driver', target: '_blank', rel: 'noopener noreferrer', style: 'text-decoration:underline;' })); }
            if (dest) { kids.push(h('a', { href: dest, text: 'Street View tujuan', target: '_blank', rel: 'noopener noreferrer', style: 'text-decoration:underline;' })); }

            return kids.length ? h('div', { style: 'display:flex; gap:.9rem; flex-wrap:wrap; margin-top:.4rem; font-size:.8rem;' }, kids) : null;
        }

        function popupNode(it) {
            var speed = it.speed_kmh !== null ? it.speed_kmh + ' km/j' : 'Kecepatan: -';
            var acc = it.accuracy !== null ? ' · ±' + Math.round(it.accuracy) + ' m' : '';
            return h('div', { style: 'min-width:170px;' }, [
                h('strong', { text: it.plate + ' · ' + it.name }),
                h('div', { text: it.state_label + (it.stale ? ' (tidak ada kabar)' : '') }),
                it.shipment_number ? h('div', { text: it.shipment_number }) : null,
                h('div', { text: speed + acc }),
                h('div', { text: agoText(it), style: 'opacity:.7; font-size:.8rem;' }),
                h('div', { text: agoText(it), style: 'opacity:.7; font-size:.8rem;' }),
                streetViewRow(it)
            ]);
        }

        function fitOnce() {
            if (fitted) { return; }
            var pts = Object.keys(markers).map(function (k) { return markers[k].getLatLng(); });
            if (pts.length) { map.fitBounds(pts, { padding: [40, 40], maxZoom: 14 }); fitted = true; }
        }

        function ensureMarker(it) {
            if (it.lat === null || it.lng === null) { return; }
            var ll = [it.lat, it.lng];

            if (markers[it.id]) {
                markers[it.id].setLatLng(ll);
                markers[it.id].setIcon(icon(it));
                markers[it.id].setPopupContent(popupNode(it));
            } else {
                markers[it.id] = L.marker(ll, { icon: icon(it) }).addTo(map).bindPopup(popupNode(it));
                markers[it.id].on('click', function () { select(it.id, false); });
                fitOnce();
            }
        }

                function renderRoute() {
            var it = items[selected];

            if (routeLine) {
                map.removeLayer(routeLine);
                routeLine = null;
            }

            if (!it || !Array.isArray(it.route_points) || it.route_points.length < 2) {
                return;
            }

            var points = it.route_points
                .filter(function (point) {
                    return point.lat !== null &&
                        point.lng !== null &&
                        isFinite(Number(point.lat)) &&
                        isFinite(Number(point.lng));
                })
                .map(function (point) {
                    return [Number(point.lat), Number(point.lng)];
                });

            if (points.length < 2) {
                return;
            }

            routeLine = L.polyline(points, {
                color: '#2563eb',
                weight: 5,
                opacity: 0.8,
                lineCap: 'round',
                lineJoin: 'round'
            }).addTo(map);

            routeLine.bringToBack();
        }

        function select(id, pan) {
            selected = id;
            if (pan && markers[id]) {
                map.setView(markers[id].getLatLng(), Math.max(map.getZoom(), 15));
                markers[id].openPopup();
            }
            renderRoute();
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
            box.appendChild(row('Update terakhir', h('span', { text: agoText(it) })));
            var sv = streetViewRow(it);
            if (sv) { box.appendChild(sv); }

            if (it.progress !== null) {
                var bar = h('div', { style: 'height:.5rem; border-radius:9999px; background:rgba(128,128,128,.25); overflow:hidden; margin-top:.35rem;' }, [
                    h('div', { style: 'height:100%; background:#2563eb; width:' + Math.max(0, Math.min(100, it.progress)) + '%;' })
                ]);
                box.appendChild(row('Progress', h('strong', { text: it.progress + '%' })));
                box.appendChild(bar);
            }
        }

        /** Data lengkap dari server (nama, status, tujuan, progres). */
        function render(data) {
            var seen = {};
            items = {};
            order = data.items;

            data.items.forEach(function (it) {
                items[it.id] = it;
                if (it.lat === null || it.lng === null) { return; }
                seen[it.id] = true;
                ensureMarker(it);
            });

            Object.keys(markers).forEach(function (id) {
                if (!seen[id]) { map.removeLayer(markers[id]); delete markers[id]; }
            });

            fitOnce();
            renderRoute();
            renderList();
            renderDetail();
        }

        function schedule() {
            clearTimeout(pollTimer);
            pollTimer = setTimeout(tick, rtState === 'connected' ? connectedMs : fallbackMs);
        }

        function tick() {
            clearTimeout(pollTimer);
            if (!document.body.contains(mapEl)) { return; }

            if (fetching) { again = true; return; }
            if (document.hidden) { schedule(); return; }

            fetching = true;
            fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
                .then(function (data) { render(data); status('Diperbarui ' + data.generated_at_label + ' WIB', '#16a34a'); })
                .catch(function (e) { status('Terputus (' + e.message + '), mencoba lagi...', '#dc2626'); })
                .then(function () {
                    fetching = false;
                    if (again) { again = false; tick(); return; }
                    schedule();
                });
        }

        /** Banyak event berdekatan cukup satu pengambilan data. */
        function refreshSoon() {
            clearTimeout(refreshTimer);
            refreshTimer = setTimeout(tick, 400);
        }

        // ---------- realtime ----------

        var RT_TEXT = {
            connected: ['Realtime aktif', '#16a34a'],
            connecting: ['Menyambung realtime...', ''],
            down: ['Realtime terputus, memakai polling', '#d97706'],
            denied: ['Realtime ditolak (tidak ada izin)', '#dc2626'],
            missing: ['Realtime tidak tersedia (berkas pusher tidak termuat)', '#dc2626'],
            unconfigured: ['Realtime belum dikonfigurasi', '#d97706']
        };

        function renderRt(s) {
            var v = RT_TEXT[s] || RT_TEXT.down;
            badge('rt', v[0], v[1]);
        }

        function onLocation(p) {
            var it = items[p.driver_id];
            if (!it) { refreshSoon(); return; }   // driver belum dikenal: ambil data lengkap

            it.lat = p.latitude;
            it.lng = p.longitude;
            it.speed_kmh = p.speed_kmh;
            it.accuracy = p.accuracy;
            it.recorded_at = p.recorded_at;
            it.heading = p.heading;
            it.stale = false;

            ensureMarker(it);
            renderList();
            if (it.id === selected) { renderDetail(); }
        }

        if (withList) {
            document.getElementById(uid + '-search').addEventListener('input', function (e) {
                query = e.target.value || '';
                renderList();
            });
        }

        document.addEventListener('visibilitychange', function () { if (!document.hidden) { tick(); } });

        // Teks "x detik lalu" tetap segar walau tidak ada data baru.
        setInterval(function () {
            if (!document.body.contains(mapEl)) { return; }
            renderList();
            renderDetail();
        }, 15000);

        renderDetail();
        status('Mengambil data...');

        if (RT) {
            RT.onState(function (s) {
                var before = rtState;
                rtState = s;
                renderRt(s);
                // Tersambung (kembali): ambil ulang supaya tidak ada yang terlewat selama terputus.
                if (s === 'connected' && before !== 'connected') { refreshSoon(); }
                schedule();
            });
            RT.on('fleet', 'location.updated', onLocation);
            RT.on('fleet', 'shipment.status', function () { refreshSoon(); });
        } else {
            rtState = 'missing';
            renderRt('missing');
        }

        tick();
    } catch (e) {
        status('Gagal: ' + e.message, '#dc2626');
    }
})();
</script>