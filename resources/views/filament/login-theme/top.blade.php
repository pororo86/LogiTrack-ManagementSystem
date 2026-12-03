@include('filament.login-theme.styles')

@php
    $logoFile = public_path('images/LOGITRACK-simbol.svg');
    $logo = null;

    if (is_file($logoFile) && filesize($logoFile) <= 262144) {
        $svg = (string) file_get_contents($logoFile);
        $logo = str_contains($svg, '<svg') ? 'data:image/svg+xml;base64,'.base64_encode($svg) : null;
    }
@endphp

<header class="lt-top">
    <span class="lt-brand" aria-label="LogiTrack">
        @if ($logo)
            <img src="{{ $logo }}" alt="">
        @else
            <svg viewBox="0 0 62 34" width="62" height="34" fill="none" aria-hidden="true">
                <path d="M2 28 13 15l7 6L34 7" stroke="#1d3f8f" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M9 30 21 18l6 6 17-17" stroke="#3b6fe0" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M40 22 56 6" stroke="#2557e6" stroke-width="3" stroke-linecap="round"/>
                <path d="M45 5h11v11" stroke="#f59e0b" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        @endif
        <span class="lt-wordmark">LOGITRACK</span>
    </span>

    <span class="lt-pill"><i class="lt-dot"></i>Portal operasional</span>
</header>

<section class="lt-hero" aria-labelledby="lt-headline">
    <span class="lt-badge">Kendali penuh. Satu platform.</span>

    <h1 id="lt-headline" class="lt-h1">
        Setiap pengiriman.<br>
        Dalam kendali Anda.<br>
        <span>Dari awal hingga tiba.</span>
    </h1>

    <p class="lt-lead">
        Pantau perjalanan, kelola armada, dan hubungkan tim Anda dalam satu ruang kerja yang terintegrasi.
    </p>

    <div class="lt-visual" role="img" aria-label="Contoh ilustrasi: pengiriman dari Jakarta ke Surabaya, perjalanan sudah sebagian besar ditempuh">
        <div class="lt-visual-top">
            <strong>Visibilitas di setiap perjalanan</strong>
            <span class="lt-live"><i class="lt-dot"></i>Real-time</span>
        </div>

        <div class="lt-route">
            <div><small>ASAL</small><b>Jakarta</b></div>
            <div><small>TUJUAN</small><b>Surabaya</b></div>
        </div>

        <div class="lt-track" aria-hidden="true">
            <span class="lt-start"></span>
            <span class="lt-done"></span>
            <span class="lt-mid">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
            </span>
            <span class="lt-rest"></span>
            <span class="lt-end"></span>
        </div>

        <p class="lt-caption">Satu pandangan untuk seluruh operasional Anda.</p>
    </div>

    <p class="lt-features">
        <span>Monitoring langsung</span><i>/</i>
        <span>Manajemen armada</span><i>/</i>
        <span>Akses berbasis peran</span>
    </p>
</section>