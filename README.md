# Bitanic — Smart Precision Agriculture LMS & IoT Workstation
### Platform Edukasi Pertanian Presisi & Stasiun Praktikum IoT Vokasi SMK Pertanian / ATPH 4.0

[![Laravel 12](https://img.shields.io/badge/Laravel-12.x-FF2D20?style=flat&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP 8.3+ / CI 8.4](https://img.shields.io/badge/PHP-8.3%2B%20%7C%20CI%208.4-777BB4?style=flat&logo=php&logoColor=white)](https://php.net)
[![PostgreSQL 17](https://img.shields.io/badge/PostgreSQL-17.x-336791?style=flat&logo=postgresql&logoColor=white)](https://postgresql.org)
[![Tailwind CSS v4](https://img.shields.io/badge/Tailwind_CSS-v4.x-38B2AC?style=flat&logo=tailwind-css&logoColor=white)](https://tailwindcss.com)
[![CI](https://github.com/makerindo-repository/lms-bitanic/actions/workflows/ci.yml/badge.svg)](https://github.com/makerindo-repository/lms-bitanic/actions/workflows/ci.yml)
[![Security](https://github.com/makerindo-repository/lms-bitanic/actions/workflows/security.yml/badge.svg)](https://github.com/makerindo-repository/lms-bitanic/actions/workflows/security.yml)
[![Code Style: Pint](https://img.shields.io/badge/code%20style-Pint-success?style=flat&logo=php&logoColor=white)](CONTRIBUTING.md)

---

## 1. Tentang Bitanic

**Bitanic** (`makerindo-repository/lms-bitanic`) adalah platform terpadu yang menjembatani kurikulum vokasi pertanian modern (**Agribisnis Tanaman Pangan dan Hortikultura / ATPH 4.0**) dengan otomasi **Internet of Things (IoT)** untuk stasiun praktikum sekolah.

Sistem ini memiliki dua peran utama:
1. **Learning Management System (LMS) Praktikum:** Mengelola 12 Modul Praktikum Kurikulum Merdeka, penjadwalan stasiun laboratorium anti-bentrok, pengumpulan Lembar Kerja Siswa (LKS) digital dengan bukti snapshot sensor, serta penilaian rubrik 4-skala dan rapor siswa.
2. **Workstation IoT & Kiosk Lab:** Terhubung dengan armada meja praktikum (**Trainer Kit** `BITANIC-TK-*`) untuk pemantauan sensor tanah 7-in-1 (pH, Kelembapan Tanah, EC, Suhu, N, P, K), pengelolaan 3 laci media tanam, registrasi QR unit, serta tampilan layar Kiosk lab.

---

## 2. Indeks Dokumentasi Proyek

| No | Berkas Dokumentasi | Fokus & Isi Pembahasan |
|:---:|---|---|
| **01** | [**01_ARSITEKTUR_SISTEM.md**](docs/01_ARSITEKTUR_SISTEM.md) | Arsitektur 3-Tier Modular (Controller–Action–Service), batas platform vs tenant, aliran data telemetri, dan *fail-closed multi-tenancy*. |
| **02** | [**02_SKEMA_DATABASE_DAN_ERD.md**](docs/02_SKEMA_DATABASE_DAN_ERD.md) | Diagram Relasi Entitas (ERD), kamus data PostgreSQL, dan *composite indexing* telemetri. |
| **03** | [**03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md**](docs/03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md) | Matriks hak akses peran (`superuser`/`admin`, `super_admin_sekolah`/`admin_sekolah`, `guru`, `siswa`, publik kiosk/QR) dan pencegahan IDOR. |
| **04** | [**04_ALUR_BISNIS_DAN_WORKFLOW_EDUKASI.md**](docs/04_ALUR_BISNIS_DAN_WORKFLOW_EDUKASI.md) | Onboarding sekolah, manajemen kelas & kelompok, jadwal praktikum, LKS, dan rubrik 4-skala. |
| **05** | [**05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md**](docs/05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md) | Spesifikasi Trainer Kit, register Modbus RS485 RTU sensor 7-in-1, aktuator relai, kalibrasi linear, dan REST Ingestion API. |
| **06** | [**06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md**](docs/06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md) | Panduan instalasi lokal, perintah artisan, test suite PHPUnit, Pint, dan konfigurasi server produksi. |

---

## 3. Kondisi & Fitur Utama Saat Ini

- **12 Modul Praktikum & LKS Digital:** Materi teori, wiring, form LKS digital dengan bukti telemetri sesi, serta penilaian rubrik 4-skala oleh guru.
- **Monitoring IoT & Isolasi Sesi Praktikum:** Grafik tren 30 titik dan tabel pembacaan real-time dalam zona waktu **WIB (`Asia/Jakarta`)**. Untuk role **Guru & Siswa**, akses monitoring dan riwayat telemetri dibatasi khusus pada jendela jadwal praktikum yang aktif.
- **Mode Kiosk & Pengaturan Laci Media Tanam:** Layar Kiosk (`/display/{device}`) dilindungi token dan **PIN sekolah** (`kiosk_pin_hash`), mendukung pengelolaan 3 laci media tanam, tampilan grafik flip per parameter, serta isolasi sesi praktikum aktif.
- **QR Registration & Scanner PWA:** Manajemen inventaris Trainer Kit lengkap dengan halaman scanner QR (`/master/trainer-kits/scanner`) untuk aktivasi dan pengaitan unit ke sekolah.
- **Telemetry Provenance & Kejujuran Data:**
  - Setiap pembacaan ditandai asalnya: `hardware` (device key terotentikasi), `simulation`, atau `fixture`. Hanya `hardware` yang memperbarui `last_seen_at` (*heartbeat*).
  - Perangkat offline menampilkan tanda strip (`—`) tanpa data palsu.
  - **Mode Simulasi Global:** Menghasilkan pembacaan simulasi bertahap yang mengikuti rentang ideal komoditas aktif (`SimulationPayloadGenerator`) melalui `bitanic:tick-simulation` maupun polling monitoring.
  - **Batasan Aktuator Saat Ini:** Kontrol relai, reboot, dan kalibrasi downlink masih berstatus **simulation-only** sampai protokol firmware dan verifikasi ACK perangkat selesai diintegrasikan.
- **Penegakan Lisensi & Multi-Tenancy Fail-Closed:**
  - Membedakan status lisensi sekolah yang **belum diinisialisasi** (terkunci) dan **kedaluwarsa** (*read-only*, riwayat tetap dapat dilihat).
  - Seluruh query terisolasi per `school_id`; metadata sensitif jaringan (IP internal, MAC, API key) disembunyikan dari publik/kiosk/siswa.

---

## 4. Panduan Singkat Memulai (Quick Start)

### 4.1 Instalasi & Menjalankan Lokal
```bash
# 1. Klon & masuk ke direktori
git clone https://github.com/makerindo-repository/lms-bitanic.git
cd lms-bitanic

# 2. Pasang dependensi (produksi PHP 8.3 pakai --no-dev -o; dev/CI memakai PHP 8.4)
composer install
npm ci

# 3. Konfigurasi environment
cp .env.example .env
php artisan key:generate

# 4. Atur koneksi PostgreSQL di .env (DB_DATABASE=bitanic_db, DB_PASSWORD=...), lalu migrasi & seed
php artisan migrate --seed
```

Menjalankan seluruh service lokal sekaligus (web server, queue, pail logs, Vite, dan `schedule:work`):
```bash
composer dev
```
Atau untuk akses lokal + jaringan WiFi/LAN melalui skrip bawaan:
```bash
./scripts/start-bitanic-lokal.sh
```
> **Catatan:** Jika menjalankan `php artisan serve` secara manual, pastikan `php artisan schedule:work` juga dijalankan agar simulasi berkala (`bitanic:tick-simulation`) dan jadwal irigasi otomatis tetap berjalan.

### 4.2 Pengujian & Linter
```bash
# Full suite (SQLite in-memory)
php artisan test --exclude-group=external-asset

# Pengujian tenancy/race pada PostgreSQL terisolasi (database: bitanic_test)
php artisan test --env=pgsql_testing

# Linter kode (Laravel Pint / PSR-12)
./vendor/bin/pint --test

# Build produksi frontend (Vite + Tailwind v4)
npm run build
```
> **Penting:** Jangan pernah mengarahkan test ke database development (`bitanic_db`); gunakan `--env=pgsql_testing` (`bitanic_test`) atau SQLite in-memory.

---

## 5. Alur Branch, CI/CD & Keamanan

### 5.1 Alur Pengembangan
- Branch utama: **`main`** (produksi/rilis, default) dan **`development`** (integrasi).
- Untuk pengembangan solo, perubahan dapat di-push langsung ke `development` atau `main` (maupun melalui Pull Request jika dibutuhkan review tim).
- Hook lokal menjaga agar file terlarang (`.env`, kunci SSH, dump DB) tidak ter-commit dan kode PHP tetap rapi sesuai Pint.

### 5.2 Daftar Workflow GitHub Actions
| Workflow | Pemicu | Isi |
|---|---|---|
| [`ci.yml`](.github/workflows/ci.yml) | push & PR (`main`, `development`) | `composer validate`, Pint, build Vite, `migrate:fresh --seed`, PHPUnit (PostgreSQL 17), verifikasi aset baseline |
| [`security.yml`](.github/workflows/security.yml) | push (`main`, `development`) & manual | `gitleaks` (pemindaian secret agar kredensial tidak bocor ke repo) |
| [`deploy-production.yml`](.github/workflows/deploy-production.yml) | manual (*Run workflow*) | Deploy `main` ke server produksi via SSH (`storage:link`, `migrate --force`, `npm run build`, cache Laravel) |

Kebijakan pelaporan kerentanan: [SECURITY.md](SECURITY.md). Panduan kolaborasi: [CONTRIBUTING.md](CONTRIBUTING.md).

---

## 6. Lisensi & Kepemilikan

Repository internal **PT Makerindo Prima Solusi (`makerindo-repository/lms-bitanic`)** — dikembangkan untuk ekosistem pendidikan vokasi Bitanic (*All Rights Reserved*).
