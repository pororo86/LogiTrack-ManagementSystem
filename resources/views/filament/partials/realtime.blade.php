@once
    <script src="{{ asset('vendor/pusher/pusher.min.js') }}"></script>
    <script>
        (function () {
            if (window.LogiTrackRealtime) { return; }

            var cfg = @js([
                'enabled' => (bool) config('logitrack.realtime.enabled'),
                'key' => (string) config('broadcasting.connections.reverb.key'),
                'host' => (string) config('logitrack.realtime.host'),
                'port' => (int) config('logitrack.realtime.port'),
                'scheme' => (string) config('logitrack.realtime.scheme'),
                'csrf' => csrf_token(),
            ]);

            // connecting | connected | down | denied | missing | unconfigured
            var state = 'connecting';
            var stateFns = [];
            var pusher = null;
            var channels = {};

            function setState(next) {
                if (state === next) { return; }
                state = next;
                stateFns.slice().forEach(function (fn) { try { fn(next); } catch (e) {} });
            }

            function connect() {
                if (pusher) { return true; }
                if (!cfg.enabled || !cfg.key) { state = 'unconfigured'; return false; }
                if (typeof window.Pusher === 'undefined') { state = 'missing'; return false; }

                pusher = new window.Pusher(cfg.key, {
                    cluster: 'mt1',
                    wsHost: cfg.host,
                    wsPort: cfg.port,
                    wssPort: cfg.port,
                    forceTLS: cfg.scheme === 'https',
                    enabledTransports: ['ws', 'wss'],
                    disableStats: true,
                    channelAuthorization: {
                        endpoint: '/broadcasting/auth',
                        headers: { 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                    }
                });

                pusher.connection.bind('state_change', function (s) {
                    var cur = s.current;
                    if (cur === 'connected') { setState('connected'); }
                    else if (cur === 'connecting' || cur === 'initialized') { setState('connecting'); }
                    else { setState('down'); }
                });

                return true;
            }

            window.LogiTrackRealtime = {
                state: function () { return state; },

                /** Dipanggil saat keadaan berubah, dan langsung sekali dengan keadaan sekarang. */
                onState: function (fn) {
                    stateFns.push(fn);
                    connect();
                    fn(state);
                },

                /** Berlangganan event pada saluran privat (mis. 'fleet', 'location.updated'). */
                on: function (name, event, fn) {
                    if (!connect()) { return; }

                    var channel = channels[name];
                    if (!channel) {
                        channel = pusher.subscribe('private-' + name);
                        channel.bind('pusher:subscription_error', function () { setState('denied'); });
                        channels[name] = channel;
                    }
                    channel.bind(event, fn);
                }
            };
        })();
    </script>
@endonce