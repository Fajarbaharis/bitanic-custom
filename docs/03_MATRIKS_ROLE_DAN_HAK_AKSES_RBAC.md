# Matriks Hak Akses & Role-Based Access Control (RBAC) Bitanic

Dokumen ini menjelaskan model otorisasi, hierarki peran (*role hierarchy*), matriks izin per-fitur, prinsip *fail-closed multi-tenancy*, serta mekanisme penegakan keamanan pada platform **Bitanic**.

---

## 1. Definisi Peran Pengguna (User Roles)

Sistem Bitanic mengimplementasikan hierarki peran pengguna dengan batas kewenangan (*boundaries*) yang jelas (portal LMS mewajibkan login; akses publik tanpa login dibatasi ke layar kiosk `/display/{device:code}` dan kartu spesifikasi QR `/unit/{serial}`):

```mermaid
graph TD
    Superuser["1. Superuser / Legacy Admin<br/>(Platform Administrator)"]
    AdminSekolah["2. Admin Sekolah / Super Admin Sekolah<br/>(Head of Lab / School IT)"]
    Guru["3. Guru<br/>(Vocational Instructor ATPH)"]
    Siswa["4. Siswa<br/>(Practicum Student)"]
    Publik["5. Publik Terbatas<br/>(Kiosk Display & QR Spec Only)"]

    Superuser -.->|Otoritas Platform Global| AdminSekolah
    AdminSekolah -->|Kelola Rombel, User & Meja| Guru
    Guru -->|Jadwal, Modul & Penilaian LKS| Siswa
```

1. **`superuser`** *(serta kompatibilitas legacy `admin`)*: Administrator utama platform Bitanic. Bertanggung jawab atas pengelolaan multi-sekolah, master wilayah, inventaris serial hardware, lisensi institusi, dan audit global. Superuser tidak terikat pada satu sekolah tunggal (`school_id = NULL`), namun dapat memilih konteks sekolah melalui parameter eksplisit.
2. **`admin_sekolah`** *(termasuk `super_admin_sekolah`)*: Administrator tingkat tenant (sekolah). Bertanggung jawab atas manajemen pengguna sekolah (import/export guru dan siswa), rombongan belajar (kelas), kelompok siswa, pengaturan tahun ajaran, dan status armada kit sekolahnya. **Tidak memiliki hak akses mutasi katalog master global atau lisensi.**
3. **`guru`**: Pengajar vokasi bidang keahlian Agribisnis Tanaman Pangan dan Hortikultura (ATPH). Bertanggung jawab atas pembuatan modul praktikum kustom, penjadwalan meja kit di laboratorium, pemantauan telemetri waktu-nyata, dan penilaian LKS siswa dengan rubrik 4-skala.
4. **`siswa`**: Peserta didik praktikum. Berhak melihat materi praktikum, mengoperasikan meja kit yang dialokasikan, mengumpulkan lembar kerja digital (LKS) beserta bukti telemetri sensor, dan meninjau portofolio rapor kompetensinya sendiri.
5. **Publik tanpa login**: Terbatas read-only pada layar kiosk Mini PC (`/display/{device:code}` bertoken) dan kartu spesifikasi fisik QR (`/unit/{serial}`), tanpa eksposur data sensitif jaringan.

---

## 2. Matriks Hak Akses Fitur & Rute (Feature-Level RBAC Matrix)

Keterangan simbol:
- `FULL`: Akses penuh (Create, Read, Update, Delete).
- `SCOPED`: Akses penuh namun terisolasi ketat pada `school_id` pengguna saja.
- `READ`: Hanya dapat melihat data.
- `DENIED`: Dilarang mengakses (*HTTP 403 Forbidden* atau dialihkan).

| Modul & Rute Fitur | Superuser | Admin Sekolah | Guru | Siswa | Guest |
|---|:---:|:---:|:---:|:---:|:---:|
| **Pusat Kendali / Dashboard (`/`)** | FULL (All) | SCOPED | SCOPED | SCOPED (Own) | READ (Public) |
| **Master Sekolah (`/master/schools/*`)** | FULL | DENIED | DENIED | DENIED | DENIED |
| **Master Wilayah GIS (`/master/regions/*`)** | FULL | DENIED | DENIED | DENIED | DENIED |
| **Inventaris Global Kit (`/master/trainer-kits/*`)** | FULL | DENIED | DENIED | DENIED | DENIED |
| **Lisensi Institusi (`/school/license`)** | FULL | READ (Own) | DENIED | DENIED | DENIED |
| **Manajemen Kelas & Kelompok (`/classes/*`)** | FULL | SCOPED | SCOPED | DENIED | DENIED |
| **Alokasi Siswa ke Meja (`/students/{id}/allocate`)**| FULL | SCOPED | SCOPED | DENIED | DENIED |
| **Direktori Pengguna (`/users-data`)** | FULL (All) | SCOPED | SCOPED (View)| DENIED | DENIED |
| **Import Siswa & Guru (`/users-data/import`)** | FULL | SCOPED | DENIED | DENIED | DENIED |
| **Katalog 12 Modul Kurikulum (`/modules`)** | FULL | READ | READ | READ | READ |
| **Buat Modul Kustom (`POST /modules`)** | FULL | DENIED | SCOPED | DENIED | DENIED |
| **Pemesanan Jadwal Meja (`/schedules/*`)** | FULL | SCOPED | SCOPED | DENIED | DENIED |
| **Pengumpulan LKS Digital (`POST /modules/reports`)**| DENIED | DENIED | DENIED | SCOPED (Own) | DENIED |
| **Penilaian Rubrik 4-Skala (`POST .../grade`)** | FULL | SCOPED | SCOPED | DENIED | DENIED |
| **Monitoring IoT Stasiun (`/iot-monitoring`)** | FULL | SCOPED | SCOPED | SCOPED (No IP)| READ (No IP) |
| **Analitik & Korelasi Bivariat (`/analytics`)** | FULL | SCOPED | SCOPED | SCOPED | READ |
| **Riwayat Telemetri (`/telemetry/history`)** | FULL | SCOPED | SCOPED | SCOPED | READ |
| **Kalibrasi Sensor Software (`POST .../calibration`)**| FULL | SCOPED | SCOPED | DENIED | DENIED |
| **Rotasi API Key Perangkat (`POST .../api-key/rotate`)**| FULL | DENIED | DENIED | DENIED | DENIED |
| **Raw Modbus Hex Debugger (`/raw-logs`)** | FULL | READ | READ | READ | READ |
| **Injeksi Frame Simulasi (`POST /raw-logs/inject`)** | FULL | DENIED | DENIED | DENIED | DENIED |
| **Pengaturan & Audit Trail (`/settings`)** | FULL | SCOPED | DENIED | DENIED | DENIED |

---

## 3. Mekanisme Penegakan Keamanan (Security Enforcement Layers)

### 3.1 Lapisan Middleware HTTP (`routes/web.php` & `routes/api.php`)
1. `auth`: Memastikan sesi login pengguna terverifikasi sebelum mengakses rute privat.
2. `role:superuser,admin_sekolah,admin,guru`: Memeriksa kolom `role` pada model `User`. Jika peran pengguna tidak ada dalam daftar yang diizinkan, request langsung diputus dengan `abort(403)`.
3. `EnsurePasswordIsChanged`: Memeriksa apakah `user.must_change_password === true`. Jika aktif, seluruh rute dialihkan paksa ke `GET /password/change-initial` untuk meremajakan kata sandi default.
4. `AuthenticateDeviceApiKey`: Mengamankan jalur masuk data perangkat mikrokontroler (`POST /api/v1/telemetry/ingest`). Header `X-Device-Key` dicocokkan dengan hash SHA-256 pada tabel `device_api_keys`.

### 3.2 Lapisan Kebijakan Otorisasi (Laravel Policies)
Otorisasi detail pada tingkat *record* dievaluasi oleh kelas Policy:
- `app/Policies/ClassroomPolicy.php`: Memastikan guru atau admin sekolah hanya dapat mengedit kelas yang memiliki nilai `classroom.school_id === auth()->user()->school_id`.
- `app/Policies/StudentReportPolicy.php`: Memastikan guru hanya dapat menilai laporan LKS dari siswa sekolahnya sendiri, serta siswa hanya dapat melihat laporannya sendiri.
- `app/Policies/ActivitySchedulePolicy.php`: Mencegah guru menghapus jadwal praktikum milik sekolah lain.

### 3.3 Pembersihan Metadata Sensitif (*Sensitive Metadata Stripping*)
Ketika pengguna publik (*guest*) atau siswa membuka daftar meja Trainer Kit melalui `TrainerKitManagerController`:
```php
if (! $user || $user->isSiswa()) {
    $devices->transform(function ($device) {
        unset($device->ip_address, $device->mac_address, $device->firmware_version);
        return $device;
    });
}
```
Informasi alamat IP lokal (`192.168.x.x`), MAC address mikrokontroler, dan kunci API **tidak pernah dikirimkan ke peramban** pengguna non-staf guna mencegah eksploitasi pemetaan jaringan lab sekolah.
