# Dokumen Arsitektur Sistem Bitanic (System Architecture Specification)

Dokumen ini menjelaskan arsitektur perangkat lunak, topologi perangkat IoT, pola desain (*design patterns*), serta interaksi antar-komponen platform **Bitanic (Smart Precision Agriculture LMS & IoT Workstation)** untuk SMK Pertanian / ATPH 4.0.

---

## 1. Ringkasan Tingkat Tinggi (High-Level Overview)

Bitanic mengombinasikan platform **Learning Management System (LMS) Vokasi** dengan **IoT Workstation Industri**. Platform dirancang menggunakan arsitektur **3-Tier Modular**, memisahkan secara ketat antarmuka presentasi, orkestrasi logika bisnis, dan lapisan penyimpanan data terisolasi multi-tenant.

```mermaid
flowchart TB
    subgraph Edge["1. Hardware / IoT Edge Tier"]
        Sensors["Sensor Tanah 7-in-1 Modbus RS485<br/>(pH, EC, Lengas, Suhu, N, P, K)"]
        Actuators["4 Relai Aktuator<br/>(Pompa, Mist, Solenoid A/B)"]
        MCU["ESP32 / Industrial Gateway<br/>(Bitanic Firmware)"]
        Sensors -->|RS485 RTU| MCU
        Actuators --- MCU
    end

    subgraph Transport["2. Ingress & Ingestion Gateway"]
        HTTPS_API["HTTPS Ingestion API<br/>POST /api/v1/telemetry/ingest"]
        AuthMiddleware["AuthenticateDeviceApiKey<br/>(SHA-256 X-Device-Key)"]
        MCU -->|TLS 1.3 JSON| HTTPS_API
        HTTPS_API --> AuthMiddleware
    end

    subgraph App["3. Bitanic Application Server (Laravel 12 / PHP 8.3+ & CI 8.4)"]
        Controllers["Thin Controllers<br/>(HTTP Routing & Request Validation)"]
        Actions["Single-Responsibility Actions<br/>(IngestTelemetry, CreateSchedule, GradeReport)"]
        Services["Domain Services<br/>(AgronomicThreshold, DeviceAvailability, Licensing)"]
        Events["Event System & Real-Time<br/>(SensorData, AuditLogTrigger)"]

        AuthMiddleware --> Controllers
        Controllers --> Actions
        Actions --> Services
        Actions --> Events
    end

    subgraph Data["4. Persistence & Storage Tier"]
        PG[("PostgreSQL 17+ Multi-Tenant<br/>(Composite Indexes, JSONB, Triggers)")]
        RedisQueue[("Queue & Cache Store<br/>(License Reminders, Rate Limiting)")]
        Services --> PG
        Actions --> PG
        Services --> RedisQueue
    end

    subgraph Presentation["5. Presentation & UI Tier"]
        Blade["Blade Views (Pages & Atomic Components)"]
        Tailwind["Tailwind CSS v4 (Industrial Theme & Leaf Greens)"]
        Alpine["Alpine.js (Reactive UI, Modals, Dynamic Tables)"]
        Apex["ApexCharts (Real-Time Sensor Visualizer)"]
        Users(("Aktor:<br/>Superuser | Admin Sekolah | Guru | Siswa | Guest"))
        Users <--> Blade
        Blade --- Tailwind
        Blade --- Alpine
        Blade --- Apex
    end

    App --> Presentation
```

---

## 2. Pemisahan Lingkup Sistem: Platform vs. Tenant

Arsitektur Bitanic dirancang secara tegas membedakan operasi tingkat **Platform** (multi-sekolah) dan operasi tingkat **Tenant** (dalam sekolah):

```mermaid
graph TD
    PlatformLevel["Lingkup Platform (Multi-Sekolah)<br/>Aktor: Superuser"]
    TenantBoundary{Toleransi Nol IDOR<br/>school_id Scoping}
    TenantLevel["Lingkup Tenant (Satu Sekolah)<br/>Aktor: Admin Sekolah, Guru, Siswa"]

    PlatformLevel -->|Kelola Master Sekolah & GIS| M1[Direktori Master Sekolah]
    PlatformLevel -->|Kelola Inventaris Global Kit| M2[Katalog Serial Hardware & Aktivasi]
    PlatformLevel -->|Kelola Lisensi Institusi| M3[Lisensi & Penegakan Grace Period]
    PlatformLevel -->|Audit Trail Global| M4[Audit Log Seluruh Sekolah]

    PlatformLevel --> TenantBoundary
    TenantBoundary --> TenantLevel

    TenantLevel -->|Pengaturan Akademik| T1[Tahun Ajaran, Semester, Ambang Batas Sensor]
    TenantLevel -->|Manajemen Kelas & Kelompok| T2[Rombel, Kelompok Siswa & Alokasi Meja Kit]
    TenantLevel -->|Kurikulum Merdeka ATPH| T3[12 Modul Praktikum, Jadwal & LKS Digital]
    TenantLevel -->|Monitoring & Analitik IoT| T4[Dashboard 7-in-1 Sensor & Korelasi Bivariat]
    TenantLevel -->|Penilaian Vokasi| T5[Rubrik 4-Skala & Rapor Kompetensi Siswa]
```

### 2.1 Aturan Isolasi Multi-Tenant (*Fail-Closed Tenancy*)
1. **Query Terikat Sekolah**: Setiap entitas data tenant (`users`, `classrooms`, `student_groups`, `devices`, `activity_schedules`, `student_reports`, `school_settings`) memiliki kolom `school_id`.
2. **Fail-Closed Execution**: Setiap mutasi dan query dari pengguna non-superuser wajib disaring berdasarkan `Auth::user()->school_id`. Jika sesi pengguna tidak memiliki `school_id` yang valid, sistem langsung melempar respon `HTTP 403 Forbidden`.
3. **Pencegahan Insecure Direct Object Reference (IDOR)**:
   - Guru atau Admin Sekolah A tidak dapat melihat, mengubah, menjadwalkan, atau menghapus entitas milik Sekolah B.
   - Pengecekan dilakukan berlapis pada tingkat Form Request Validation, Eloquent Model Global Scope / Action Transaction, dan Policy Authorization (`ClassroomPolicy`, `StudentReportPolicy`, `ActivitySchedulePolicy`).

---

## 3. Pola Desain Perangkat Lunak (Design Patterns)

### 3.1 Pola 3-Tier Modular (Thin Controllers → Actions → Services → Models)
- **Thin Controllers**: Controller hanya bertugas memvalidasi *request payload* HTTP, mengesahkan *policy authorization*, lalu meneruskan pemrosesan ke *Action Class*. Controller tidak memuat logika bisnis rumit (*no fat controllers*).
  - Contoh: `app/Http/Controllers/Academic/ClassroomController.php`
  - Contoh: `app/Http/Controllers/Api/TelemetryIngestController.php`
- **Single-Responsibility Actions**: Setiap mutasi state bisnis dienkapsulasi dalam satu kelas aksi independen yang terbungkus transaksi database (`DB::transaction`).
  - `app/Actions/Telemetry/IngestTelemetryAction.php`: Mengurai payload telemetri, menghitung offset kalibrasi, mengevaluasi ambang batas, dan menyimpan data.
  - `app/Actions/Schedule/CreateScheduleAction.php`: Memverifikasi ketersediaan meja kit, guru pembimbing, dan kelompok siswa dengan *pessimistic locking* (`lockForUpdate`) guna mencegah *double-booking*.
  - `app/Actions/Practicum/GradeStudentReportAction.php`: Menghitung skor terbobot rubrik kompetensi 4-skala dan mencatat riwayat nilai secara *immutable*.
- **Domain Services**:
  - `app/Services/DeviceAvailabilityResolver.php`: Menentukan status online/offline meja kit secara jujur berdasarkan batas waktu *heartbeat* (default 900 detik / 15 menit).
  - `app/Services/Tenancy/SchoolContextResolver.php`: Menyelesaikan konteks sekolah aktif untuk antarmuka pengguna, baik untuk pengguna tunggal maupun penjelajahan Superuser.
  - `app/Services/Agronomy/AgronomicThresholdResolver.php`: Menyediakan acuan ambang batas aman untuk ke-7 parameter sensor tanah (pH, EC, lengas, suhu, N, P, K).

---

## 4. Alur Integrasi IoT & Kejujuran Data (*Telemetry Provenance*)

Bitanic menerapkan prinsip ketat mengenai integritas data telemetri: **Data fisik nyata tidak boleh dipalsukan**.

```mermaid
sequenceDiagram
    autonumber
    participant Sensor as Probe 7-in-1 RS485
    participant Kit as Trainer Kit (ESP32)
    participant API as Ingestion API (/api/v1/telemetry/ingest)
    participant Auth as AuthenticateDeviceApiKey
    participant Action as IngestTelemetryAction
    participant DB as PostgreSQL (telemetry_readings)
    participant UI as Dashboard Realtime

    Sensor->>Kit: Modbus RTU Frame (Hex)
    Kit->>Kit: Parse Register & Format JSON
    Kit->>API: HTTP POST {soilrs485: {...}} + Header [X-Device-Key]
    API->>Auth: Validasi SHA-256 Key Hash
    alt Kunci Tidak Valid / Dicabut
        Auth-->>Kit: 401 Unauthorized (Ditolak)
    else Kunci Valid & Perangkat Aktif
        Auth->>Action: Eksekusi Ingest (provenance: hardware)
        Action->>DB: Simpan Telemetri + Update last_seen_at Perangkat
        Action->>UI: Broadcast Event SensorData
        Action-->>Kit: 201 Created (Success & Threshold Flags)
    end
```

### 4.1 Hierarki Provenance Data
Sistem mengategorikan setiap baris pembacaan telemetri ke dalam tiga tingkatan sumber (*provenance*):
1. **`hardware`**: Data riil yang ditransmisikan oleh mikrokontroler Trainer Kit fisik yang terotentikasi via API Key. **Hanya provenance ini yang boleh memperbarui status `last_seen_at` perangkat.**
2. **`simulation`**: Data pengujian laboratorium yang diinjeksi melalui perintah terminal `bitanic:simulate-telemetry` atau debugger frame raw Modbus. Status ini **tidak pernah** memperbarui *heartbeat* perangkat keras asli.
3. **`fixture`**: Data seeder awal atau rekaman historis dari dump upi-edge.

---

## 5. Komponen Keamanan Sistem (Security Architecture)

1. **Autentikasi Perangkat Berbasis Kriptografi**:
   - Meja Trainer Kit menggunakan kunci rahasia (*plain API key*) berpanjang 48+ karakter acak.
   - Database hanya menyimpan nilai hash `SHA-256` (`key_hash`) dan awalan 8-karakter (`prefix`) untuk keperluan tampilan audit.
   - Rotasi kunci tersedia sewaktu-waktu oleh Superuser melalui rute aman `POST /trainer-kits/{device}/api-key/rotate`.
2. **Gerbang Ganti Kata Sandi Awal (*First-Login Gate*)**:
   - Akun baru yang diimpor atau dibuat memiliki nilai `must_change_password = true`.
   - Middleware `EnsurePasswordIsChanged` mencegat seluruh akses rute fungsional dan mengarahkan pengguna ke form ganti kata sandi.
   - Aturan kata sandi baru mewajibkan standar tinggi: minimal 12 karakter, mengandung huruf besar, huruf kecil, angka, dan karakter khusus/simbol.
3. **Pembersihan Metadata Sensitif (*Sensitive Metadata Stripping*)**:
   - Ketika tamu (*guest*) atau siswa membuka daftar meja kit (`/trainer-kits`), sistem secara otomatis menghapus informasi infrastruktur internal seperti IP Address, MAC Address, Firmware Build, dan API Key demi mencegah ancaman pemindaian jaringan lokal lab.
4. **Audit Trail Append-Only**:
   - Tabel `device_audit_trails` mencatat setiap aksi konfigurasi perangkat, perubahan offset kalibrasi, reboot, dan perubahan status relai.
   - Dilindungi aturan database PostgreSQL sehingga rekaman log tidak dapat diubah maupun dihapus (*immutable*).

---

## 6. Antarmuka Pengguna & Rendering Responsif

- **Tailwind CSS v4 Engine**: Menggunakan konfigurasi modern `@theme` berbasis palet hijau agrikultur (*leaf-50* s/d *leaf-900*) dan permukaan slate industri (*slate-50* s/d *slate-900*).
- **Tipografi Tabular Anti-Layout-Shift**: Seluruh angka telemetri sensor wajib menggunakan utility `.font-tabular` (`font-variant-numeric: tabular-nums`) dan font monospace JetBrains Mono agar antarmuka tidak bergeser saat angka diperbarui secara cepat.
- **Responsif 4 Breakpoint**:
  - `Mobile` (390px): Sidebar menjadi off-canvas drawer dengan pemicu hamburger bar di bagian atas.
  - `Tablet` (768px): Penataan kartu ringkas 2 kolom.
  - `Desktop` (1440px): Sidebar permanen di sisi kiri, navigasi terstruktur, tabel lebar dengan scrolling horizontal aman.
  - `Ultra-wide` (1920px): Grid analitik multi-panel terdistribusi seimbang.
