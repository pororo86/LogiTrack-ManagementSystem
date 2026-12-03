<link rel="preconnect" href="https://fonts.bunny.net">
<link rel="stylesheet" href="https://fonts.bunny.net/css?family=cormorant-garamond:500,600&display=swap">

@verbatim
<style data-lt-login>
    :root {
        --lt-ink: #0f1b3d;
        --lt-ink-2: #1e293b;
        --lt-muted: #64748b;
        --lt-line: #e2e8f0;
        --lt-blue: #2557e6;
        --lt-blue-soft: #e3eafc;
        --lt-brand: #1c3a78;
        --lt-mail: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='3' y='5' width='18' height='14' rx='3'/%3E%3Cpath d='m4 8 8 5.5L20 8'/%3E%3C/svg%3E");
        --lt-lock: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='5' y='10.5' width='14' height='10' rx='2.5'/%3E%3Cpath d='M8 10.5V8a4 4 0 0 1 8 0v2.5'/%3E%3Ccircle cx='12' cy='15.5' r='1.1' fill='%2364748b' stroke='none'/%3E%3C/svg%3E");
        --lt-arrow: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23ffffff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 12h14'/%3E%3Cpath d='m13 6 6 6-6 6'/%3E%3C/svg%3E");
    }

    /* ---------- Latar ---------- */
    html.fi,
    html.fi.dark {
        background: #f6f8fd !important;
        color-scheme: light;
    }

    body.fi-body {
        min-height: 100vh;
        min-height: 100dvh;
        color: var(--lt-ink);
        background:
            radial-gradient(900px 520px at 38% -6%, rgba(147, 170, 240, .42), transparent 62%),
            radial-gradient(640px 520px at 88% 40%, rgba(125, 150, 235, .40), transparent 62%),
            radial-gradient(560px 420px at -4% 86%, rgba(240, 224, 205, .55), transparent 62%),
            radial-gradient(560px 440px at 96% 98%, rgba(190, 230, 214, .55), transparent 62%),
            #f6f8fd !important;
        background-attachment: fixed;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
    }

    /* ---------- Susunan dua kolom ---------- */
    .fi-simple-layout {
        background: transparent !important;
        min-height: 100vh;
        min-height: 100dvh;
        color: var(--lt-ink);
    }

    .fi-simple-layout:has(> .lt-top) {
        display: grid !important;
        grid-template-columns: minmax(0, 1fr) minmax(0, 500px);
        grid-template-rows: auto 1fr auto;
        grid-template-areas: "top top" "hero card" "foot foot";
        column-gap: clamp(32px, 6vw, 96px);
        align-items: center;
        width: 100%;
        max-width: 1440px;
        margin-inline: auto;
        padding-inline: clamp(20px, 4.5vw, 65px);
    }

    .fi-simple-layout:has(> .lt-top) > .fi-simple-main-ctn {
        grid-area: card;
        display: block;
        flex: none;
        width: 100%;
        max-width: 500px;
        justify-self: end;
        margin: 0;
        padding: 0;
    }

    /* ---------- Header ---------- */
    .lt-top {
        grid-area: top;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        padding-top: clamp(20px, 3.4vw, 48px);
    }

    .lt-brand {
        display: inline-flex;
        align-items: center;
        gap: 12px;
        color: var(--lt-brand);
    }

    .lt-brand img,
    .lt-brand svg {
        height: 34px;
        width: auto;
        display: block;
    }

    .lt-wordmark {
        font-family: "Cormorant Garamond", "Playfair Display", Georgia, "Times New Roman", serif;
        font-size: 1.75rem;
        font-weight: 600;
        letter-spacing: .015em;
        line-height: 1;
    }

    .lt-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        height: 38px;
        padding: 0 16px;
        font-size: .8125rem;
        color: var(--lt-ink-2);
        background: rgba(255, 255, 255, .82);
        border: 1px solid #e6ebf5;
        border-radius: 999px;
        white-space: nowrap;
    }

    .lt-dot {
        display: inline-block;
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #16a34a;
    }

    /* ---------- Kolom kiri ---------- */
    .lt-hero {
        grid-area: hero;
        padding-block: clamp(24px, 4vw, 56px);
        padding-left: clamp(0px, 2.2vw, 32px);
    }

    .lt-badge {
        display: inline-block;
        padding: 8px 14px;
        font-size: .6875rem;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
        color: #2346b5;
        background: var(--lt-blue-soft);
        border-radius: 999px;
    }

    .lt-h1 {
        margin: 22px 0 0;
        font-size: clamp(2.1rem, 3.9vw, 3.5rem);
        line-height: 1.14;
        font-weight: 700;
        letter-spacing: -.025em;
        color: var(--lt-ink);
    }

    .lt-h1 span {
        color: var(--lt-blue);
    }

    .lt-lead {
        margin: 22px 0 0;
        max-width: 30rem;
        font-size: 1.0625rem;
        line-height: 1.65;
        color: var(--lt-muted);
    }

    .lt-visual {
        max-width: 585px;
        margin-top: 44px;
        padding: 24px 24px 22px;
        background: linear-gradient(165deg, rgba(255, 255, 255, .78), rgba(255, 255, 255, .52));
        -webkit-backdrop-filter: blur(18px) saturate(140%);
        backdrop-filter: blur(18px) saturate(140%);
        border: 1px solid rgba(255, 255, 255, .92);
        border-radius: 24px;
        box-shadow: 0 24px 60px -26px rgba(37, 87, 230, .25), inset 0 1px 0 rgba(255, 255, 255, .9);
    }

    .lt-visual-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .lt-visual-top strong {
        font-size: .95rem;
        font-weight: 600;
        color: var(--lt-ink);
    }

    .lt-live {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 14px;
        font-size: .6875rem;
        font-weight: 600;
        color: #15803d;
        background: #e4f3ec;
        border-radius: 999px;
        white-space: nowrap;
    }

    .lt-route {
        display: grid;
        grid-template-columns: 3fr 1fr;
        margin-top: 26px;
    }

    .lt-route small {
        display: block;
        font-size: .625rem;
        font-weight: 500;
        letter-spacing: .07em;
        color: var(--lt-muted);
    }

    .lt-route b {
        display: block;
        margin-top: 6px;
        font-size: 1.375rem;
        font-weight: 600;
        color: var(--lt-ink);
    }

    .lt-track {
        display: flex;
        align-items: center;
        margin-top: 18px;
    }

    .lt-start {
        flex: none;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: var(--lt-blue);
    }

    .lt-done {
        flex: 6;
        height: 2px;
        background: var(--lt-blue);
    }

    .lt-mid {
        flex: none;
        width: 22px;
        height: 22px;
        display: grid;
        place-items: center;
        border-radius: 50%;
        background: var(--lt-blue);
        box-shadow: 0 0 0 4px rgba(37, 87, 230, .14);
    }

    .lt-rest {
        flex: 4;
        height: 2px;
        background: repeating-linear-gradient(90deg, #cbd5e1 0 6px, transparent 6px 12px);
    }

    .lt-end {
        flex: none;
        width: 13px;
        height: 13px;
        border: 2px solid #cbd5e1;
        border-radius: 50%;
        background: #fff;
    }

    .lt-caption {
        margin: 20px 0 0;
        font-size: .75rem;
        color: var(--lt-muted);
    }

    .lt-features {
        display: flex;
        flex-wrap: wrap;
        gap: 6px 12px;
        margin: 26px 0 0;
        font-size: .78rem;
        color: var(--lt-muted);
    }

    .lt-features i {
        font-style: normal;
        opacity: .6;
    }

    /* ---------- Kartu login (kartu Filament) ---------- */
    .fi-simple-layout .fi-simple-main {
        position: relative;
        width: 100% !important;
        max-width: 500px !important;
        margin: 0 !important;
        padding: clamp(24px, 3.2vw, 44px) !important;
        color: var(--lt-ink);
        background: linear-gradient(165deg, rgba(255, 255, 255, .78), rgba(255, 255, 255, .52)) !important;
        -webkit-backdrop-filter: blur(18px) saturate(140%);
        backdrop-filter: blur(18px) saturate(140%);
        border: 1px solid rgba(255, 255, 255, .92) !important;
        border-radius: 32px !important;
        box-shadow: 0 24px 60px -26px rgba(37, 87, 230, .25), inset 0 1px 0 rgba(255, 255, 255, .9) !important;
        --tw-ring-shadow: 0 0 #0000;
    }

    @supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
        .fi-simple-layout .fi-simple-main {
            background: rgba(255, 255, 255, .94) !important;
        }

        .lt-visual {
            background: rgba(255, 255, 255, .94);
        }
    }

    .fi-simple-layout .fi-simple-page-content {
        display: block;
    }

    /* Judul bawaan Filament (logo + "Sign in") diganti kepala kartu buatan kita */
    .fi-simple-page-content:has(.lt-card-top) > .fi-simple-header {
        display: none !important;
    }

    .lt-card-top {
        margin-bottom: 8px;
    }

    .lt-card-head {
        display: flex;
        align-items: center;
        gap: 14px;
    }

    .lt-shield {
        flex: none;
        width: 48px;
        height: 48px;
        display: grid;
        place-items: center;
        color: var(--lt-blue);
        background: #dbe5fb;
        border-radius: 14px;
    }

    .lt-eyebrow {
        margin: 0;
        font-size: .6875rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: var(--lt-blue);
    }

    .lt-eyebrow-sub {
        margin: 3px 0 0;
        font-size: .75rem;
        color: var(--lt-muted);
    }

    .lt-title {
        margin: 32px 0 0;
        font-size: 1.875rem;
        line-height: 1.2;
        font-weight: 700;
        letter-spacing: -.02em;
        color: var(--lt-ink);
    }

    .lt-sub {
        margin: 12px 0 0;
        font-size: .9rem;
        color: var(--lt-muted);
    }

    /* ---------- Formulir ---------- */
    .fi-simple-main .fi-sc-has-gap {
        gap: 0 !important;
        row-gap: 0 !important;
        column-gap: 0 !important;
    }

    .fi-simple-main .fi-sc-form {
        display: block;
    }

    .fi-simple-main .fi-fo-field {
        display: grid;
        row-gap: 8px;
        margin-top: 22px;
    }

    .fi-simple-main .fi-fo-field-label-ctn {
        display: flex;
        align-items: center;
    }

    .fi-simple-main .fi-fo-field-label {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        margin: 0;
        font-size: .8125rem;
        font-weight: 600;
        color: var(--lt-ink-2) !important;
    }

    .fi-simple-main .fi-fo-field-label-content {
        font-size: .8125rem;
        font-weight: inherit;
        color: inherit !important;
    }

    .fi-simple-main .fi-fo-field-label-required-mark {
        display: none !important;
    }

    .fi-simple-main .fi-fo-field-label:has(.fi-checkbox-input) {
        font-weight: 500;
        cursor: pointer;
    }

    .fi-simple-main .fi-input-wrp {
        height: 52px;
        display: flex;
        align-items: center;
        background: #fff !important;
        border: 1px solid var(--lt-line);
        border-radius: 12px !important;
        box-shadow: none !important;
        --tw-ring-shadow: 0 0 #0000;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .fi-simple-main .fi-input-wrp:focus-within {
        border-color: var(--lt-blue);
        box-shadow: 0 0 0 4px rgba(37, 87, 230, .16) !important;
    }

    .fi-simple-main .fi-input-wrp.fi-invalid {
        border-color: #f87171;
    }

    .fi-simple-main .fi-input-wrp-content-ctn {
        display: flex;
        align-items: center;
        flex: 1;
        min-width: 0;
        height: 100%;
    }

    /* Ikon di dalam kolom isian */
    .fi-simple-main .fi-input-wrp:has(input[type="email"]) .fi-input-wrp-content-ctn::before,
    .fi-simple-main .fi-input-wrp:has(input[autocomplete="current-password"]) .fi-input-wrp-content-ctn::before {
        content: "";
        flex: none;
        width: 20px;
        height: 20px;
        margin-left: 16px;
        background-position: center;
        background-repeat: no-repeat;
        background-size: contain;
    }

    .fi-simple-main .fi-input-wrp:has(input[type="email"]) .fi-input-wrp-content-ctn::before {
        background-image: var(--lt-mail);
    }

    .fi-simple-main .fi-input-wrp:has(input[autocomplete="current-password"]) .fi-input-wrp-content-ctn::before {
        background-image: var(--lt-lock);
    }

    .fi-simple-main .fi-input {
        flex: 1;
        width: auto;
        min-width: 0;
        height: 100%;
        padding: 0 14px !important;
        font-size: .9rem;
        color: var(--lt-ink) !important;
        background: transparent !important;
        border: 0;
        box-shadow: none !important;
        outline: 0;
    }

    .fi-simple-main .fi-input::placeholder {
        color: var(--lt-muted);
        opacity: 1;
    }

    .fi-simple-main .fi-input:-webkit-autofill {
        -webkit-text-fill-color: var(--lt-ink);
        -webkit-box-shadow: 0 0 0 1000px #fff inset;
    }

    .fi-simple-main .fi-input-wrp-suffix {
        display: flex;
        align-items: center;
        padding-right: 10px;
        background: transparent;
        border: 0;
    }

    .fi-simple-main .fi-input-wrp-actions {
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .fi-simple-main .fi-icon-btn {
        color: #475569 !important;
        border-radius: 10px;
    }

    .fi-simple-main .fi-icon-btn:hover {
        background: #f1f5f9 !important;
    }

    .fi-simple-main .fi-fo-field-wrp-error-message,
    .fi-simple-main [class*="error-message"] {
        margin-top: 6px;
        font-size: .78rem;
        color: #b91c1c !important;
    }

    /* Kotak "Ingat saya" */
    .fi-simple-main .fi-checkbox-input {
        flex: none;
        width: 18px;
        height: 18px;
        margin: 0;
        border: 1.5px solid #94a3b8;
        border-radius: 5px;
        background-color: #fff;
        box-shadow: none !important;
    }

    .fi-simple-main .fi-checkbox-input:checked,
    .fi-simple-main .fi-checkbox-input:indeterminate {
        background-color: var(--lt-blue);
        border-color: var(--lt-blue);
    }

    .fi-simple-main .fi-checkbox-input:focus-visible {
        outline: 3px solid rgba(37, 87, 230, .5);
        outline-offset: 2px;
    }

    /* Tombol masuk */
    .fi-simple-main .fi-sc-actions {
        margin-top: 28px;
    }

    .fi-simple-main .fi-ac {
        display: block !important;
    }

    .fi-simple-main .fi-btn {
        width: 100%;
        height: 52px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 0 24px !important;
        font-size: .9375rem;
        font-weight: 600;
        color: #fff !important;
        background: var(--lt-blue) !important;
        border: 0;
        border-radius: 10px !important;
        box-shadow: 0 12px 26px -10px rgba(37, 87, 230, .65) !important;
        transition: transform .15s ease, filter .15s ease;
    }

    .fi-simple-main .fi-btn::after {
        content: "";
        flex: none;
        width: 20px;
        height: 20px;
        background: var(--lt-arrow) center / contain no-repeat;
    }

    .fi-simple-main .fi-btn:hover {
        filter: brightness(1.07);
        transform: translateY(-1px);
    }

    .fi-simple-main .fi-btn:active {
        filter: brightness(.97);
        transform: none;
    }

    .fi-simple-main .fi-btn:focus-visible,
    .fi-simple-main .fi-icon-btn:focus-visible {
        outline: 3px solid rgba(37, 87, 230, .5);
        outline-offset: 2px;
    }

    .fi-simple-main .fi-btn[disabled],
    .fi-simple-main .fi-btn.fi-disabled {
        opacity: .75;
    }

    /* Bagian bawah kartu */
    .lt-info {
        display: flex;
        gap: 12px;
        margin-top: 22px;
        padding: 14px 16px;
        font-size: .78rem;
        line-height: 1.5;
        color: var(--lt-muted);
        background: rgba(226, 232, 240, .55);
        border-radius: 10px;
    }

    .lt-info svg {
        flex: none;
        margin-top: 1px;
        color: var(--lt-blue);
    }

    .lt-info p {
        margin: 0;
    }

    .lt-secure {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        margin: 20px 0 0;
        font-size: .72rem;
        color: var(--lt-muted);
    }

    /* ---------- Footer ---------- */
    .lt-foot {
        grid-area: foot;
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 8px 16px;
        padding-bottom: 28px;
        font-size: .75rem;
        color: var(--lt-muted);
    }

    .lt-foot strong {
        font-weight: 500;
        color: #475569;
    }

    /* ---------- Layar kecil ---------- */
    @media (max-width: 1023px) {
        .fi-simple-layout:has(> .lt-top) {
            grid-template-columns: minmax(0, 1fr);
            grid-template-rows: auto;
            grid-template-areas: "top" "card" "hero" "foot";
            row-gap: 32px;
        }

        .fi-simple-layout:has(> .lt-top) > .fi-simple-main-ctn {
            justify-self: center;
        }

        .lt-hero {
            padding-left: 0;
        }

        .lt-visual {
            max-width: none;
        }
    }

    @media (max-width: 520px) {
        .fi-simple-layout .fi-simple-main {
            padding: 28px 22px !important;
            border-radius: 24px !important;
        }

        .lt-title {
            font-size: 1.6rem;
        }

        .lt-pill {
            display: none;
        }

        .lt-wordmark {
            font-size: 1.5rem;
        }

        .lt-visual {
            padding: 20px 18px;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .fi-simple-layout *,
        .fi-simple-layout *::before,
        .fi-simple-layout *::after {
            transition: none !important;
            animation: none !important;
        }
    }
</style>
@endverbatim