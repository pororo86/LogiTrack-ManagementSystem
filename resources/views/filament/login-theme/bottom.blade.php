<footer class="lt-foot">
    <span>&copy; {{ now()->year }} LogiTrack. Seluruh hak dilindungi.</span>
    <span>Butuh bantuan? <strong>Hubungi administrator</strong></span>
</footer>

@verbatim
<script>
    (function () {
        var root = document.documentElement;
        var placeholders = { 'form.email': 'nama@perusahaan.com', 'form.password': 'Masukkan kata sandi' };

        // Placeholder tidak bisa diisi lewat CSS. Dipasang ulang bila Livewire memperbarui isian.
        function prepare() {
            if (root.classList.contains('dark')) { root.classList.remove('dark'); }
            if (root.getAttribute('lang') !== 'id') { root.setAttribute('lang', 'id'); }

            Object.keys(placeholders).forEach(function (id) {
                var el = document.getElementById(id);
                if (el && el.getAttribute('placeholder') !== placeholders[id]) {
                    el.setAttribute('placeholder', placeholders[id]);
                }
            });
        }

        prepare();
        document.addEventListener('livewire:initialized', prepare);

        var observer = new MutationObserver(prepare);
        observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['placeholder'] });
        observer.observe(root, { attributes: true, attributeFilter: ['class'] });
    })();
</script>
@endverbatim