# Dokumentasi Teknis Platform Bitanic

Selamat datang di pusat dokumentasi resmi **Bitanic (Smart Precision Agriculture LMS & IoT Workstation)** untuk SMK Pertanian / ATPH 4.0.

Dokumentasi ini disusun secara terstruktur ke dalam 6 modul dokumen teknis yang komprehensif, mencakup seluruh arsitektur, skema basis data, matriks otorisasi peran, proses bisnis vokasi, integrasi perangkat keras IoT, serta panduan pengembang dan deployment.

---

## Peta Modul Dokumentasi

```mermaid
graph LR
    Root[Pusat Dokumentasi Bitanic] --> D1[01. Arsitektur Sistem]
    Root --> D2[02. Skema Basis Data & ERD]
    Root --> D3[03. Matriks RBAC & Hak Akses]
    Root --> D4[04. Alur Bisnis & Workflow]
    Root --> D5[05. Spesifikasi IoT & Hardware]
    Root --> D6[06. Panduan Dev & Deployment]

    D1 -.-> D2
    D2 -.-> D3
    D3 -.-> D4
    D4 -.-> D5
    D5 -.-> D6
```

---

## Ringkasan & Navigasi Modul

### 1. [01_ARSITEKTUR_SISTEM.md](file:///docs/01_ARSITEKTUR_SISTEM.md)
- **Fokus**: Gambaran arsitektur sistem tingkat tinggi, topologi multi-tier, batasan Platform vs. Tenant.
- **Topik Utama**:
  - Arsitektur 3-Tier Modular (Thin Controllers, Single-Responsibility Actions, Domain Services, Models).
  - Isolasi Multi-Tenant (*Fail-Closed Tenancy Boundary* & proteksi IDOR).
  - Alur integrasi IoT Edge ke Cloud Ingestion Gateway.
  - Doktrin kejujuran telemetri (*Telemetry Provenance: hardware, simulation, fixture*).
  - Komponen antarmuka (Tailwind CSS v4, Alpine.js, ApexCharts, dan tipografi tabular anti-layout-shift).

### 2. [02_SKEMA_DATABASE_DAN_ERD.md](file:///docs/02_SKEMA_DATABASE_DAN_ERD.md)
- **Fokus**: Skema relasional PostgreSQL 17/18, diagram relasi entitas, kamus data lengkap, dan strategi pengindeksan.
- **Topik Utama**:
  - Diagram ERD relasional lengkap antar-tabel.
  - Kamus data 5 klaster tabel utama: Tenancy & Lisensi, Pengguna & Autentikasi, Akademik & Rombel, Kurikulum & LKS, IoT & Telemetri.
  - Strategi *composite indexing* pada time-series telemetri `(device_id, recorded_at DESC)`.
  - Indeks konkurensi untuk *pessimistic row locking*.

### 3. [03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md](file:///docs/03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md)
- **Fokus**: Model otorisasi berbasis peran (*Role-Based Access Control*), tabel matriks akses per-rute, dan mekanisme keamanan.
- **Topik Utama**:
  - Definisi 5 peran pengguna: `superuser`, `admin_sekolah`, `guru`, `siswa`, dan `guest`.
  - Matriks perbandingan hak akses (CRUD) untuk seluruh rute web dan API.
  - Lapisan penegakan otorisasi: Middleware HTTP, Laravel Policies, dan Database Scopes.
  - Gerbang ganti password awal (*First-Login Gate*) dan standar password berkekuatan tinggi.
  - Pembersihan metadata sensitif (*Sensitive Metadata Stripping*) pada antarmuka publik dan siswa.

### 4. [04_ALUR_BISNIS_DAN_WORKFLOW_EDUKASI.md](file:///docs/04_ALUR_BISNIS_DAN_WORKFLOW_EDUKASI.md)
- **Fokus**: Siklus hidup bisnis dari pendaftaran institusi sekolah hingga pelaksanaan praktikum vokasi Kurikulum Merdeka.
- **Topik Utama**:
  - Fase 1: Onboarding sekolah, provisioning admin, dan aktivasi lisensi kuota.
  - Fase 2: Konfigurasi tahun ajaran, kelas (rombel), kelompok siswa, alokasi meja kit, dan penanganan siswa belum berkelompok (*unassigned tray*).
  - Fase 3: Kurikulum 12 Modul Praktikum Kurikulum Merdeka ATPH 4.0 dan modul kustom lokal guru.
  - Algoritma pencegahan bentrok jadwal praktikum (*collision-free scheduling*).
  - Pengumpulan LKS digital dengan bukti snapshot telemetri otentik.
  - Penilaian rubrik 4-skala, umpan balik guru, permintaan revisi, dan rapor portofolio kompetensi.

### 5. [05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md](file:///docs/05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md)
- **Fokus**: Arsitektur fisik Trainer Kit, bus komunikasi Modbus RS485 RTU, spesifikasi sensor 7-in-1, kontrol relai aktuator, dan API Ingestion.
- **Topik Utama**:
  - Spesifikasi armada meja kit `BITANIC-TK-01` s/d `BITANIC-TK-06` dan media tanamnya.
  - Peta register Modbus RTU (Holding Registers 0x0000 - 0x0006) dan faktor pengali.
  - Ambang batas ideal parameter agronomi (pH, EC, lengas, suhu, N, P, K).
  - 4 Relai aktuator (pompa irigasi, kipas misting, solenoid pupuk A & B) dan doktrin keamanan hardware tanpa ACK palsu.
  - Kontrak API Ingestion HTTP REST (`POST /api/v1/telemetry/ingest`) dengan otentikasi SHA-256 `X-Device-Key`.
  - Algoritma kalibrasi software kompensasi offset linear.

### 6. [06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md](file:///docs/06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md)
- **Fokus**: Panduan praktis bagi tim pengembang perangkat lunak, instruksi pengujian kualitas (QC), dan deployment ke peladen produksi.
- **Topik Utama**:
  - Prasyarat sistem (PHP 8.3+ runtime produksi / PHP 8.4 CI, PostgreSQL 17+, Node.js 20+, Composer 2.x).
  - Langkah setup lokal dan migrasi database.
  - Perintah pengujian test suite otomatis (631+ tests, SQLite in-memory dan PostgreSQL `pgsql_testing`).
  - Linter PSR-12 dengan Laravel Pint.
  - Perintah kustom Bitanic (simulasi telemetri sensor dan penegakan siklus lisensi).
  - Konfigurasi server produksi (Nginx, PHP-FPM, Supervisor daemon queue worker, dan Linux crontab scheduler).

---

## Dokumentasi Per Fitur (`docs/features/`)

Setiap rancangan fitur spesifik (flowchart, state diagram, sequence diagram, kontrak teknis, dan skenario uji) dipisahkan per dokumen di folder `docs/features/`:

- [trainer-kit-qr-registration-pwa.md](file:///docs/features/trainer-kit-qr-registration-pwa.md) — Alur registrasi unit Trainer Kit berbasis QR Code & Web PWA Scanner (`pending_registration` → `registered` → Penjualan & BAST).

