<!DOCTYPE html>
<html lang="id" class="login-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="turbo-visit-control" content="reload">
    <title>Masuk — BITANIC LMS</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak]{display:none!important}
    </style>

    {{-- Inline critical styles for the login page to match the reference exactly --}}
    <style>
        :root {
            --u: min(calc(100vw / 1672), calc(100vh / 941));
            --green-900: #05381a;
            --green-800: #0a4d1c;
            --green-700: #0b6b14;
            --green-600: #0d7a16;
            --lime: #b6f52a;
            --lime-2: #d9ff3d;
            --text: #0e1a12;
            --muted: #4b5a50;
            --line: #dde3e0;
            --bg: #f4f7f6;
        }

        *,*::before,*::after { box-sizing: border-box; }
        html.login-page, body.login-page { margin: 0; height: 100%; background: var(--bg); font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--text); -webkit-font-smoothing: antialiased; }
        body.login-page { overflow: hidden; }

        /* Kanvas desain — mengisi seluruh viewport; --u hanya menskalakan isi */
        .stage {
            position: fixed;
            inset: 0;
            overflow: hidden;
            background: radial-gradient(ellipse at 85% 20%, #ffffff 0%, #f3f6f5 60%, #eef2f1 100%);
        }

        /* ===== HERO (kiri) ===== */
        .hero {
            position: absolute; left: 0; top: 0;
            width: 100%;
            height: 100%;
        }

        .hero-clip {
            position: absolute; inset: 0;
            clip-path: url(#heroClip);
            background: linear-gradient(180deg, #164d1f 0%, #0b3a17 100%);
            overflow: hidden;
        }

        .hero-photo {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            display: block;
            filter: saturate(1.05) contrast(1.02);
        }

        .hero-overlay {
            position: absolute; inset: 0;
            background:
                linear-gradient(90deg,
                    rgba(4, 52, 22, .94) 0%,
                    rgba(6, 62, 26, .84) 22%,
                    rgba(8, 72, 30, .42) 38%,
                    rgba(8, 72, 30, 0) 56%),
                linear-gradient(180deg, rgba(3, 40, 16, .35) 0%, rgba(3, 40, 16, 0) 30%),
                linear-gradient(0deg, rgba(3, 40, 16, .45) 0%, rgba(3, 40, 16, 0) 28%);
        }

        .swoosh {
            position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none;
        }

        /* Teks hero */
        .hero-content {
            position: absolute;
            left: max(40px, 6.2vw);
            top: 50%;
            transform: translateY(-50%);
            width: calc(var(--u) * 520);
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .hero-logo {
            margin-left: calc(var(--u) * -6);
            width: calc(var(--u) * 290);
            height: calc(var(--u) * 105);
            object-fit: contain;
            object-position: left center;
            filter: drop-shadow(0 calc(var(--u) * 4) calc(var(--u) * 8) rgba(0, 0, 0, .25));
        }

        .hero-content h1 {
            margin: calc(var(--u) * 22) 0 0;
            font-size: calc(var(--u) * 48); line-height: 1.09; font-weight: 800;
            letter-spacing: -.01em; color: #fff; white-space: nowrap;
            text-shadow: 0 calc(var(--u) * 2) calc(var(--u) * 12) rgba(0, 0, 0, .25);
        }
        .hero-content h1 .accent {
            background: linear-gradient(90deg, #a6f02a 0%, #d6ff3f 100%);
            -webkit-background-clip: text; background-clip: text; color: transparent;
            text-shadow: none;
        }

        .hero-content p {
            width: calc(var(--u) * 420);
            margin: calc(var(--u) * 22) 0 0;
            font-size: calc(var(--u) * 18.5); line-height: 1.42; font-weight: 500;
            color: rgba(255, 255, 255, .95);
        }

        .bar {
            margin-top: calc(var(--u) * 24);
            width: calc(var(--u) * 76); height: calc(var(--u) * 5);
            border-radius: 99px;
            background: linear-gradient(90deg, #a6f02a, #d6ff3f);
        }

        /* ===== KARTU LOGIN (kanan) ===== */
        .login-card {
            position: absolute;
            right: max(28px, 3.8vw);
            top: 50%;
            transform: translateY(-50%);
            width: calc(var(--u) * 566);
            height: calc(var(--u) * 597);
            padding: 0 calc(var(--u) * 45);
            border-radius: calc(var(--u) * 64);
            background: linear-gradient(180deg, #ffffff 0%, #fbfcfc 100%);
            box-shadow:
                0 calc(var(--u) * 24) calc(var(--u) * 60) rgba(20, 60, 40, .10),
                0 calc(var(--u) * 6) calc(var(--u) * 16) rgba(20, 60, 40, .06),
                inset 0 0 0 1px rgba(255, 255, 255, .9);
        }

        .card-logo {
            position: absolute;
            left: 50%; top: calc(var(--u) * 28);
            transform: translateX(-50%);
            width: calc(var(--u) * 210);
            height: calc(var(--u) * 96);
            object-fit: contain;
            object-position: center center;
        }

        .login-card h2 {
            position: absolute; left: 0; right: 0; top: calc(var(--u) * 146);
            margin: 0; font-size: calc(var(--u) * 36); font-weight: 800;
            letter-spacing: -.01em; color: #121a15; text-align: center;
            line-height: 1.15;
        }

        .login-card .sub {
            position: absolute; left: calc(var(--u) * 45); right: calc(var(--u) * 45);
            top: calc(var(--u) * 196);
            margin: 0; font-size: calc(var(--u) * 16.5); line-height: 1.42; font-weight: 500;
            color: var(--muted); text-align: center;
        }

        .login-card form { position: absolute; inset: 0; }

        .field {
            position: absolute; left: calc(var(--u) * 45);
            width: calc(var(--u) * 476); height: calc(var(--u) * 60);
            display: flex; align-items: center; gap: calc(var(--u) * 14);
            padding: 0 calc(var(--u) * 22);
            border-radius: 999px;
            background: #f8f9fa;
            border: calc(var(--u) * 1.6) solid var(--line);
            color: #2b3a31;
            transition: border-color .2s, box-shadow .2s, background .2s;
        }
        .field:nth-of-type(1) { top: calc(var(--u) * 262); }
        .field:nth-of-type(2) { top: calc(var(--u) * 340); }
        .field:focus-within {
            background: #fff; border-color: var(--green-600);
            box-shadow: 0 0 0 calc(var(--u) * 4) rgba(13, 122, 22, .14);
        }
        .field > svg { width: calc(var(--u) * 26); height: calc(var(--u) * 26); flex: none; }
        .field input {
            flex: 1; min-width: 0; border: 0; outline: 0; background: transparent;
            font: 500 calc(var(--u) * 18) "Plus Jakarta Sans", sans-serif; color: var(--text);
        }
        .field input::placeholder { color: #4d5b52; opacity: 1; }

        .eye {
            border: 0; background: transparent; padding: 0;
            width: calc(var(--u) * 30); height: calc(var(--u) * 30);
            display: grid; place-items: center; cursor: pointer;
            color: #27352c; border-radius: 50%;
        }
        .eye svg { width: calc(var(--u) * 26); height: calc(var(--u) * 26); }
        .eye .eye-on { display: none; }
        .eye[aria-pressed="true"] .eye-on { display: block; }
        .eye[aria-pressed="true"] .eye-off { display: none; }

        .row {
            position: absolute; left: calc(var(--u) * 49); top: calc(var(--u) * 420);
            width: calc(var(--u) * 472); height: calc(var(--u) * 36);
            display: flex; align-items: center; justify-content: space-between;
        }

        .check {
            display: inline-flex; align-items: center; gap: calc(var(--u) * 12);
            font-size: calc(var(--u) * 17); font-weight: 600; cursor: pointer; user-select: none;
        }
        .check input { position: absolute; opacity: 0; pointer-events: none; }
        .check .box {
            width: calc(var(--u) * 27); height: calc(var(--u) * 27);
            border-radius: calc(var(--u) * 7);
            display: grid; place-items: center;
            background: #fff; border: calc(var(--u) * 1.6) solid #c5cdc8;
            transition: background .15s, border-color .15s;
        }
        .check .box svg { width: 72%; height: 72%; opacity: 0; transform: scale(.6); transition: .15s; }
        .check input:checked + .box {
            background: linear-gradient(180deg, #0f8a1d, #0a6a14);
            border-color: #0a6a14;
        }
        .check input:checked + .box svg { opacity: 1; transform: scale(1); }
        .check input:focus-visible + .box { box-shadow: 0 0 0 calc(var(--u) * 4) rgba(13, 122, 22, .2); }

        .forgot {
            font-size: calc(var(--u) * 17); font-weight: 700;
            color: var(--green-700); text-decoration: none;
            background: none; border: none; padding: 0; cursor: pointer;
            font-family: inherit;
        }
        .forgot:hover { text-decoration: underline; }

        /* Aksi form: pesan + tombol ditumpuk supaya pesan tidak pernah menimpa tombol */
        .form-actions {
            position: absolute; left: calc(var(--u) * 45); top: calc(var(--u) * 476);
            width: calc(var(--u) * 478);
            display: flex; flex-direction: column; gap: calc(var(--u) * 8);
        }

        .form-message {
            margin: 0; padding: calc(var(--u) * 6) calc(var(--u) * 14);
            border: 1px solid; border-radius: calc(var(--u) * 12);
            font-size: calc(var(--u) * 14); line-height: 1.35; font-weight: 600;
            text-align: center;
        }
        .form-message.error { color: #a5261a; background: #fff4f2; border-color: #f3c3bd; }
        .form-message.success { color: #166534; background: #f0fdf4; border-color: #bbf7d0; }

        .btn {
            width: 100%; height: calc(var(--u) * 57);
            border: 0; border-radius: 999px;
            display: flex; align-items: center; justify-content: center; gap: calc(var(--u) * 14);
            font: 700 calc(var(--u) * 21) "Plus Jakarta Sans", sans-serif; color: #fff;
            cursor: pointer;
            background: linear-gradient(90deg, #0b7a14 0%, #0a6212 55%, #0a5a12 100%);
            box-shadow:
                0 calc(var(--u) * 10) calc(var(--u) * 22) rgba(10, 98, 18, .28),
                inset 0 1px 0 rgba(255, 255, 255, .18);
            transition: transform .15s, box-shadow .2s, filter .2s;
        }
        .btn svg { width: calc(var(--u) * 26); height: calc(var(--u) * 26); }
        .btn:hover { filter: brightness(1.08); transform: translateY(-1px); }
        .btn:active { transform: translateY(0); }
        .btn:disabled { cursor: progress; filter: saturate(.7) brightness(.95); }

        .login-card-meta {
            position: absolute;
            left: calc(var(--u) * 45);
            right: calc(var(--u) * 45);
            bottom: calc(var(--u) * 22);
            text-align: center;
            font-size: calc(var(--u) * 12.5);
            font-weight: 500;
            color: #7c8980;
            line-height: 1.4;
        }

        /* ===== MOBILE / LAYAR SEMPIT ===== */
        @media (max-width: 900px) {
            body { overflow: auto; display: block; }

            .stage {
                width: 100%; height: auto; min-height: 100vh;
                display: grid; place-items: center;
                padding: 24px 16px;
                background: linear-gradient(160deg, #0a4d1c 0%, #0d7a16 55%, #7fd62b 120%);
            }
            .hero { display: none; }

            .login-card {
                position: relative; left: auto; right: auto; top: auto; transform: none;
                width: min(100%, 440px); height: auto;
                padding: 28px 24px 32px; border-radius: 36px;
                display: flex; flex-direction: column; gap: 14px;
            }
            .card-logo, .login-card h2, .login-card .sub,
            .login-card form, .field, .row, .form-actions, .btn, .login-card-meta { position: static; transform: none; left: auto; top: auto; bottom: auto; }

            .card-logo { width: 180px; height: 72px; object-fit: contain; object-position: center; margin: 0 auto 8px; }
            .login-card h2 { font-size: 28px; }
            .login-card .sub { font-size: 15px; white-space: normal; }
            .login-card form { display: flex; flex-direction: column; gap: 14px; }
            .field { width: 100%; height: 56px; padding: 0 18px; gap: 12px; border-width: 1.5px; }
            .field > svg, .eye svg { width: 24px; height: 24px; }
            .field input { font-size: 16px; }
            .row { width: 100%; height: auto; }
            .check, .forgot { font-size: 15px; }
            .check .box { width: 24px; height: 24px; border-width: 1.5px; border-radius: 7px; }
            .form-actions { width: 100%; gap: 12px; }
            .form-message { font-size: 14px; }
            .btn { width: 100%; height: 54px; font-size: 18px; gap: 12px; }
            .btn svg { width: 24px; height: 24px; }
            .login-card-meta { font-size: 12px; margin-top: 4px; }
        }

        /* ===== MODAL BANTUAN LUPA KATA SANDI ===== */
        .forgot-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 99999;
            background: rgba(10, 26, 17, 0.72);
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            overflow-y: auto;
        }

        .forgot-modal-backdrop[x-cloak] {
            display: none !important;
        }

        .forgot-modal-card {
            background: #ffffff !important;
            border-radius: 28px !important;
            max-width: 480px !important;
            width: 100% !important;
            margin: auto !important;
            padding: 32px !important;
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.35) !important;
            border: 1px solid rgba(226, 232, 240, 0.9) !important;
            position: relative !important;
            color: #1e293b !important;
        }

        @media (max-width: 640px) {
            .forgot-modal-card {
                padding: 24px 18px !important;
                border-radius: 22px !important;
            }
        }
    </style>
</head>
<body class="login-page">
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <clipPath id="heroClip" clipPathUnits="objectBoundingBox">
            <path transform="scale(0.000598086 0.001062699)" d="M0 0 H1182 C1098 118 1006 196 985 376 C966 520 1002 640 904 760 C790 880 520 872 200 941 H0 Z" />
        </clipPath>
    </svg>

    <main class="stage" x-data="{ showForgotModal: false }" @keydown.escape.window="showForgotModal = false">

        {{-- ============ PANEL KIRI (HERO) ============ --}}
        <section class="hero" aria-label="Tentang Bitanic">
            {{-- Foto + overlay, dipotong mengikuti kurva --}}
            <div class="hero-clip">
                <img
                    class="hero-photo"
                    src="{{ asset('bg-login.png') }}"
                    alt="Sensor IoT di dalam greenhouse"
                    width="1536"
                    height="1024"
                    fetchpriority="high"
                >
                <div class="hero-overlay"></div>
            </div>

            {{-- Ornamen gelombang & garis lime --}}
            <svg class="swoosh" viewBox="0 0 1672 941" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <linearGradient id="limeLine" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#d9ff3d" />
                        <stop offset="0.55" stop-color="#8be02a" />
                        <stop offset="1" stop-color="#3fb52a" />
                    </linearGradient>
                    <linearGradient id="greenBlob" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#1c8a2c" />
                        <stop offset="1" stop-color="#0a4d1c" />
                    </linearGradient>
                    <linearGradient id="greenBlob2" x1="0" y1="1" x2="1" y2="0">
                        <stop offset="0" stop-color="#0d6a22" />
                        <stop offset="1" stop-color="#46c52d" />
                    </linearGradient>
                    <filter id="softGlow" x="-10%" y="-10%" width="120%" height="120%">
                        <feGaussianBlur stdDeviation="4" />
                    </filter>
                </defs>

                {{-- sudut kiri atas --}}
                <path d="M0 0 L335 0 C250 62 120 78 0 178 Z" fill="url(#greenBlob)" />
                <path d="M335 0 C250 62 120 78 0 178" fill="none" stroke="url(#limeLine)" stroke-width="5" stroke-linecap="round" />
                <path d="M300 0 C230 42 110 58 0 140" fill="none" stroke="#8be02a" stroke-opacity=".55" stroke-width="2" />

                {{-- sudut kiri bawah --}}
                <path d="M0 941 L0 858 C90 832 160 868 230 941 Z" fill="url(#greenBlob2)" />
                <path d="M0 858 C90 832 160 868 230 941" fill="none" stroke="url(#limeLine)" stroke-width="4" stroke-linecap="round" />

                {{-- garis lime pada tepi kurva utama --}}
                <path id="edge" d="M1182 0 C1098 118 1006 196 985 376 C966 520 1002 640 904 760 C790 880 520 872 200 941"
                      fill="none" stroke="#9bea2b" stroke-opacity=".6" stroke-width="14" filter="url(#softGlow)" />
                <path d="M1182 0 C1098 118 1006 196 985 376 C966 520 1002 640 904 760 C790 880 520 872 200 941"
                      fill="none" stroke="url(#limeLine)" stroke-width="7" stroke-linecap="round" />
            </svg>

            {{-- Konten teks --}}
            <div class="hero-content">
                {{-- Logo (white version for dark hero) --}}
                <img class="hero-logo" src="{{ $platformBranding['logo_light_url'] ?? asset('logo.png') }}" alt="Bitanic">

                <h1>
                    Pembelajaran<br />
                    Vokasi Pertanian<br />
                    <span class="accent">yang Lebih Nyata</span>
                </h1>

                <p>
                    Platform pembelajaran terintegrasi dengan Trainer Kit IoT untuk mendukung praktikum, monitoring sensor, dan penilaian kompetensi siswa SMK.
                </p>

                <span class="bar"></span>
            </div>

                    </section>

        {{-- ============ PANEL KANAN (LOGIN) ============ --}}
        <section class="login-card" aria-labelledby="login-title">
            <img class="card-logo" src="{{ $platformBranding['logo_dark_url'] ?? asset('logo-dark.png') }}" alt="Bitanic">

            <h2 id="login-title">Selamat datang kembali</h2>
            <p class="sub">Masuk dengan akun sekolah untuk melanjutkan pembelajaran.</p>

            <form method="POST" action="{{ route('login.store') }}" id="loginForm"
                  data-turbo="false"
                  x-data="{ submitting: false }"
                  x-on:submit="submitting = true">
                @csrf

                {{-- Email / NIS field for vocational teachers and students --}}
                <label class="field" for="email">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="3" y="5" width="18" height="14" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.7" />
                        <path d="M3.8 7l8.2 6 8.2-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" />
                    </svg>
                    <input
                        id="email" name="email" type="text"
                        value="{{ old('email') }}"
                        autocomplete="username"
                        placeholder="Email sekolah atau NIS siswa"
                        aria-label="Email sekolah atau NIS siswa"
                        required
                        autofocus
                        @error('email') aria-describedby="email-error" aria-invalid="true" @enderror
                    >
                    @error('email')
                        <p id="email-error" class="sr-only">{{ $message }}</p>
                    @enderror
                </label>

                {{-- Password field with reveal toggle --}}
                <label class="field" for="password" x-data="{ show: false }">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="5" y="10.5" width="14" height="10" rx="2.2" fill="none" stroke="currentColor" stroke-width="1.7" />
                        <path d="M8.2 10.5V8a3.8 3.8 0 0 1 7.6 0v2.5" fill="none" stroke="currentColor" stroke-width="1.7" />
                        <circle cx="12" cy="15.5" r="1.2" fill="currentColor" />
                    </svg>
                    <input
                        id="password" name="password" type="password"
                        autocomplete="current-password"
                        placeholder="Kata sandi"
                        aria-label="Kata sandi"
                        required
                        x-bind:type="show ? 'text' : 'password'"
                        @error('password') aria-describedby="password-error" aria-invalid="true" @enderror
                    >
                    @error('password')
                        <p id="password-error" class="sr-only">{{ $message }}</p>
                    @enderror
                    <button
                        type="button"
                        class="eye"
                        x-cloak
                        x-on:click="show = !show"
                        x-bind:aria-label="show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                        x-bind:aria-pressed="show"
                        aria-label="Tampilkan kata sandi"
                    >
                        <svg class="eye-off" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M3 12s3.5-6.5 9-6.5S21 12 21 12s-3.5 6.5-9 6.5S3 12 3 12z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" />
                            <circle cx="12" cy="12" r="2.8" fill="none" stroke="currentColor" stroke-width="1.7" />
                            <path d="M4 4l16 16" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" />
                        </svg>
                        <svg class="eye-on" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M3 12s3.5-6.5 9-6.5S21 12 21 12s-3.5 6.5-9 6.5S3 12 3 12z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" />
                            <circle cx="12" cy="12" r="2.8" fill="none" stroke="currentColor" stroke-width="1.7" />
                        </svg>
                    </button>
                </label>

                {{-- Remember me & Forgot password row --}}
                <div class="row">
                    <label class="check" for="remember">
                        <input id="remember" name="remember" type="checkbox" value="1">
                        <span class="box">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5.5 12.5l4.2 4.2L18.5 7.8" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </span>
                        Ingat saya
                    </label>
                    <button type="button" @click="showForgotModal = true" class="forgot">
                        Lupa kata sandi?
                    </button>
                </div>

                {{-- Tombol submit form --}}
                <div class="form-actions">
                    <button type="submit" class="btn" x-bind:disabled="submitting">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M14 4h4.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                            <path d="M3.5 12H15M11.5 8l4 4-4 4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <span x-show="!submitting">Masuk</span>
                        <span x-cloak x-show="submitting">Memproses…</span>
                    </button>
                </div>
            </form>

            <div class="login-card-meta">
                <span>{{ $platformBranding['copyright'] ?? '© 2026 Bitanic — PT Makerindo' }}</span>
                <span aria-hidden="true"> • </span>
                <span>{{ $platformBranding['version'] ?? 'Versi 2.0 (LMS Edition)' }}</span>
            </div>
        </section>

        {{-- Floating Notification Toast for Flash Messages (e.g. Logout Success) --}}
        @include('components.toast-notifications')

        {{-- Modal Bantuan Lupa Kata Sandi --}}
        <div
            x-cloak
            x-show="showForgotModal"
            class="forgot-modal-backdrop"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            role="dialog"
            aria-modal="true"
            aria-labelledby="forgot-modal-title"
        >
            <div
                class="forgot-modal-card"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
            >
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 20px;">
                    <div style="display: flex; align-items: center; gap: 14px;">
                        <div style="width: 48px; height: 48px; border-radius: 16px; background: #ecfdf5; color: #059669; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path>
                                <line x1="12" y1="17" x2="12.01" y2="17"></line>
                            </svg>
                        </div>
                        <div>
                            <h3 id="forgot-modal-title" style="margin: 0; font-size: 20px; font-weight: 800; color: #0f172a; line-height: 1.25;">Bantuan Lupa Kata Sandi</h3>
                            <p style="margin: 4px 0 0; font-size: 13px; color: #64748b;">Pemulihan akun pembelajaran Bitanic</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showForgotModal = false"
                        style="background: #f1f5f9; border: none; border-radius: 50%; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; cursor: pointer; color: #64748b; transition: background .15s;"
                        aria-label="Tutup jendela bantuan"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>

                <div style="font-size: 14px; line-height: 1.6; color: #334155; margin-bottom: 24px;">
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; padding: 16px; margin-bottom: 14px;">
                        <div style="font-weight: 700; color: #0c3c26; margin-bottom: 4px; display: flex; align-items: center; gap: 8px;">
                            <span>Siswa &amp; Guru Pembimbing</span>
                        </div>
                        <p style="margin: 0; font-size: 13px; color: #475569;">
                            Akun pembelajaran Anda dikelola secara terpusat oleh institusi sekolah. Silakan hubungi <strong>Guru Pembimbing</strong> atau <strong>Administrator Lab IoT</strong> di sekolah Anda untuk mengatur ulang kata sandi melalui menu <em>Master Data</em>.
                        </p>
                    </div>

                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; padding: 16px;">
                        <div style="font-weight: 700; color: #0c3c26; margin-bottom: 4px; display: flex; align-items: center; gap: 8px;">
                            <span>Administrator Sekolah</span>
                        </div>
                        <p style="margin: 0; font-size: 13px; color: #475569;">
                            Jika Anda admin sekolah dan mengalami kendala akses, silakan hubungi <strong>Superuser Platform</strong> atau Helpdesk Bitanic via email: <a href="mailto:support@bitanic.id" style="color: #059669; font-weight: 600; text-decoration: underline;">support@bitanic.id</a>.
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="showForgotModal = false"
                    style="width: 100%; height: 48px; border: none; border-radius: 999px; background: linear-gradient(90deg, #0b7a14 0%, #0a6212 100%); color: #ffffff; font-size: 16px; font-weight: 700; font-family: inherit; cursor: pointer; box-shadow: 0 4px 12px rgba(10, 98, 18, 0.25); transition: opacity .2s;"
                >
                    Saya Mengerti
                </button>
            </div>
        </div>

        @if ($errors->any())
            <div
                x-init="$nextTick(() => window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', title: 'Gagal Masuk', message: @js($errors->first()) } })))"
                class="hidden"
                aria-hidden="true"
            ></div>
        @endif

    </main>
</body>
</html>