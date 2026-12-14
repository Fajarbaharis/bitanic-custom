# Skema Database & Entity-Relationship Diagram (ERD) Bitanic

Dokumen ini menjelaskan struktur data lengkap, definisi tabel, kamus atribut, indeks performa, serta relasi relasional PostgreSQL 17/18 pada platform **Bitanic**.

---

## 1. Diagram Relasi Entitas (Entity-Relationship Diagram)

```mermaid
erDiagram
    %% TENANCY & GEOGRAFI
    provinces ||--o{ regencies : "memiliki"
    regencies ||--o{ schools : "lokasi"
    schools ||--o{ school_licenses : "memiliki lisensi"
    schools ||--o{ school_settings : "konfigurasi"
    schools ||--o{ users : "menaungi"
    schools ||--o{ classrooms : "memiliki kelas"
    schools ||--o{ devices : "memiliki armada kit"
    schools ||--o{ module_practicums : "membuat modul kustom"
    schools ||--o{ activity_schedules : "menjadwalkan praktikum"

    %% PENGGUNA & AKADEMIK
    users ||--|| user_profiles : "memiliki profil"
    users ||--o{ classrooms : "wali kelas (homeroom)"
    users ||--o{ student_groups : "ketua kelompok"
    classrooms ||--o{ student_groups : "terbagi atas"
    classrooms ||--o{ user_profiles : "siswa terdaftar"
    student_groups ||--o{ user_profiles : "alokasi anggota"

    %% PRAKTIKUM & PENJADWALAN
    module_practicums ||--o{ activity_schedules : "dijadwalkan pada"
    activity_schedules ||--o{ schedule_participants : "dihadiri oleh"
    activity_schedules ||--o{ student_reports : "menghasilkan laporan"
    users ||--o{ student_reports : "siswa pengumpul"
    module_practicums ||--o{ student_reports : "berdasarkan materi"
    student_reports ||--o{ student_report_attempts : "arsip riwayat submit"
    student_reports ||--o{ grade_histories : "riwayat revisi nilai"

    %% IOT & TELEMETRI
    devices ||--o{ device_api_keys : "kredensial ingress"
    devices ||--o{ student_groups : "ditempatkan pada"
    devices ||--o{ activity_schedules : "dipesan pada jadwal"
    devices ||--o{ telemetry_readings : "transmisi sensor"
    devices ||--o{ raw_data_logs : "stream hex modbus"
    devices ||--o{ device_audit_trails : "rekaman audit log"
    devices ||--o| device_inventories : "terpasang dari serial"
```

---

## 2. Kamus Data & Spesifikasi Tabel Relasional

### 2.1 Klaster Tenancy, Lisensi & Geografi

#### Tabel `schools` (Institusi Sekolah Tenant)
Menyimpan identitas entitas sekolah vokasi peserta platform Bitanic.
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | Identifikator unik sekolah. |
| `npsn` | `VARCHAR(20) UNIQUE` | Nomor Pokok Sekolah Nasional resmi Kemendikbud. |
| `name` | `VARCHAR(255)` | Nama resmi institusi sekolah (contoh: *SMK Negeri 1 Agritech*). |
| `status` | `VARCHAR(20)` | Status operasional: `active`, `suspended`, `pending`. |
| `province_code` | `VARCHAR(10) (FK)` | Relasi ke tabel `provinces.code`. |
| `regency_code` | `VARCHAR(10) (FK)` | Relasi ke tabel `regencies.code`. |
| `address` | `TEXT` | Alamat fisik lengkap lokasi sekolah. |
| `phone` | `VARCHAR(30)` | Nomor telepon perwakilan/kantor sekolah. |
| `latitude` | `DECIMAL(10, 7)` | Koordinat garis lintang untuk peta GIS platform. |
| `longitude` | `DECIMAL(10, 7)` | Koordinat garis bujur untuk peta GIS platform. |
| `coordinates_verified`| `BOOLEAN` | Status verifikasi lokasi oleh tim operasi Superuser. |
| `default_thresholds` | `JSONB` | Nilai bawaan parameter batas aman tanah sekolah. |

#### Tabel `school_licenses` (Lisensi Institusi Komersial)
Menegakkan hak akses institusi dan batas kuota armada kit.
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID lisensi. |
| `school_id` | `BIGINT (FK)` | Relasi ke `schools.id` (Constraint: 1 sekolah = 1 lisensi aktif). |
| `license_number` | `VARCHAR(100) UNIQUE` | Kode nomor unik lisensi (contoh: `BITANIC-LIC-2026-001`). |
| `entitlement_type`| `VARCHAR(50)` | Paket langganan: `standard`, `enterprise`, `pilot`. |
| `status` | `VARCHAR(20)` | Status: `active`, `grace_period`, `expired`. |
| `start_date` | `DATE` | Tanggal awal aktif berlakunya lisensi. |
| `expiration_date`| `DATE` | Tanggal kedaluwarsa lisensi. |
| `max_trainer_kits`| `INT` | Batas maksimum perangkat kit yang boleh diaktifkan. |
| `max_students` | `INT` | Batas kuota akun siswa aktif. |
| `max_teachers` | `INT` | Batas kuota akun guru aktif. |

#### Tabel `school_settings` (Konfigurasi Akademik Sekolah)
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID konfigurasi. |
| `school_id` | `BIGINT (FK)` | Relasi ke `schools.id`. |
| `academic_year` | `VARCHAR(20)` | Tahun ajaran aktif sekolah (contoh: `2026/2027`). |
| `semester` | `VARCHAR(10)` | Semester berjalan: `Ganjil` atau `Genap`. |
| `notification_channels` | `JSONB` | Konfigurasi saluran notifikasi (Email, WhatsApp gateway). |
| `custom_thresholds` | `JSONB` | Override ambang batas agronomi spesifik sekolah. |

---

### 2.2 Klaster Pengguna, Hak Akses & Profil

#### Tabel `users` (Akun Pengguna Sistem)
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | Identifikator unik user. |
| `school_id` | `BIGINT (FK, NULLABLE)`| Terisi ID sekolah untuk guru, admin sekolah, dan siswa; `NULL` khusus superuser independen platform. |
| `name` | `VARCHAR(255)` | Nama lengkap pengguna beserta gelar akademik. |
| `email` | `VARCHAR(255) UNIQUE` | Alamat surel login pengguna. |
| `role` | `VARCHAR(30)` | Peran otoritas: `superuser`, `admin_sekolah`, `admin`, `guru`, `siswa`. |
| `password` | `VARCHAR(255)` | Hash kata sandi menggunakan algoritma Bcrypt (cost 12). |
| `must_change_password`| `BOOLEAN` | Menandai akun baru wajib mengganti password awal pada login pertama. |
| `password_changed_at` | `TIMESTAMP` | Waktu terakhir pengguna melakukan pembaharuan password. |
| `is_active` | `BOOLEAN` | Saklar pengaktifan akun pengguna. |

#### Tabel `user_profiles` (Biodata & Alokasi Akademik)
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID profil. |
| `user_id` | `BIGINT (FK) UNIQUE` | Relasi satu-ke-satu ke `users.id`. |
| `type` | `VARCHAR(20)` | Tipe profil: `guru`, `siswa`. |
| `nisn` | `VARCHAR(20)` | Nomor Induk Siswa Nasional (khusus siswa). |
| `nip` | `VARCHAR(30)` | Nomor Induk Pegawai (khusus guru). |
| `classroom_id` | `BIGINT (FK, NULLABLE)`| Kelas tempat siswa terdaftar. |
| `class_grade` | `VARCHAR(100)` | Label nama kelas terdenormalisasi (contoh: *XII ATPH 1*). |
| `student_group_id`| `BIGINT (FK, NULLABLE)`| Kelompok praktikum tempat siswa dialokasikan. |
| `group_name` | `VARCHAR(100)` | Nama kelompok terdenormalisasi. |
| `assigned_kit_id`| `VARCHAR(50)` | Kode meja kit yang biasa digunakan (contoh: `BITANIC-TK-01`). |

---

### 2.3 Klaster Akademik, Kelas & Kelompok Siswa

#### Tabel `classrooms` (Rombongan Belajar / Rombel)
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID kelas. |
| `school_id` | `BIGINT (FK)` | Relasi ke `schools.id`. |
| `name` | `VARCHAR(100)` | Nama kelas (contoh: *XI ATPH Unggulan*). |
| `department` | `VARCHAR(100)` | Program keahlian (contoh: *Agribisnis Tanaman Pangan*). |
| `academic_year` | `VARCHAR(20)` | Tahun ajaran (contoh: *2026/2027*). |
| `homeroom_teacher_id` | `BIGINT (FK, NULLABLE)` | Wali kelas (relasi ke `users.id` dengan role `guru`). |

#### Tabel `student_groups` (Kelompok Praktikum Laboratorium)
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID kelompok praktikum. |
| `classroom_id` | `BIGINT (FK)` | Relasi ke `classrooms.id`. |
| `school_id` | `BIGINT (FK)` | Relasi ke `schools.id`. |
| `name` | `VARCHAR(100)` | Nama kelompok (contoh: *Kelompok 1 (Melon Fertigasi)*). |
| `device_id` | `BIGINT (FK, NULLABLE)`| Alokasi Meja Trainer Kit utama untuk kelompok ini. |
| `leader_id` | `BIGINT (FK, NULLABLE)`| Siswa ketua kelompok praktikum (relasi ke `users.id`). |
| `notes` | `TEXT` | Catatan fokus praktikum atau komoditas budidaya. |

---

### 2.4 Klaster Kurikulum, Penjadwalan & LKS Digital

#### Tabel `module_practicums` (Modul Praktikum Kurikulum Merdeka)
Menyimpan 12 modul standar kurikulum serta modul kustom buatan guru sekolah.
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID modul. |
| `meeting_number` | `INT` | Urutan pertemuan praktikum (1 s/d 12, atau 13+ untuk kustom). |
| `title` | `VARCHAR(255)` | Judul modul praktikum. |
| `subtitle` | `VARCHAR(500)` | Deskripsi ringkas topik praktikum. |
| `duration_minutes`| `INT` | Durasi standar pembelajaran (default: 90 s/d 180 menit). |
| `badge` | `VARCHAR(50)` | Label klasifikasi kompetensi (contoh: `ATPH`, `Hardware K3`). |
| `theory_summary` | `TEXT` | Ringkasan materi dasar agronomi presisi. |
| `steps` | `JSONB` | Langkah-langkah pelaksanaan praktikum laboratorium. |
| `rubric` | `JSONB` | Kriteria rubrik 4-skala dan persentase bobot penilaian. |
| `lks_questions` | `JSONB` | Daftar instrumen pertanyaan kerja digital untuk siswa. |
| `school_id` | `BIGINT (FK, NULLABLE)`| `NULL` untuk 12 modul global Kemendikbud; terisi ID sekolah untuk modul kustom lokal. |
| `is_global` | `BOOLEAN` | Menandai modul bawaan sistem yang tersedia untuk semua sekolah. |

#### Tabel `activity_schedules` (Jadwal Penggunaan Meja Laboratorium)
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID jadwal praktikum. |
| `school_id` | `BIGINT (FK)` | Relasi ke `schools.id`. |
| `classroom_id` | `BIGINT (FK, NULLABLE)`| Kelas yang melaksanakan praktikum. |
| `student_group_id`| `BIGINT (FK, NULLABLE)`| Kelompok siswa terjadwal. |
| `device_id` | `BIGINT (FK, NULLABLE)`| Meja Trainer Kit yang dialokasikan (meja praktikum). |
| `module_practicum_id`| `BIGINT (FK, NULLABLE)`| Modul materi yang dipraktikkan. |
| `title` | `VARCHAR(255)` | Nama sesi praktikum. |
| `activity_date` | `DATE` | Tanggal pelaksanaan praktikum. |
| `start_time` | `TIME` | Waktu sesi dimulai (format `HH:MM`). |
| `end_time` | `TIME` | Waktu sesi selesai (format `HH:MM`). |
| `agenda` | `TEXT` | Agenda spesifik instruksi pengajar. |

#### Tabel `student_reports` (Laporan Lembar Kerja Siswa / LKS)
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID laporan LKS. |
| `user_id` | `BIGINT (FK)` | Siswa yang mengerjakan (relasi ke `users.id`). |
| `module_id` | `BIGINT (FK)` | Relasi ke `module_practicums.id`. |
| `activity_schedule_id`| `BIGINT (FK, NULLABLE)`| Relasi ke jadwal kegiatan praktikum. |
| `device_id` | `BIGINT (FK, NULLABLE)`| Meja Trainer Kit tempat eksperimen dijalankan. |
| `lks_answers` | `JSONB` | Jawaban isian instrumen kerja siswa. |
| `observation_notes` | `TEXT` | Catatan narasi hasil observasi lapangan siswa. |
| `telemetry_snapshot`| `JSONB` | Bukti rekaman telemetri sensor saat eksperimen berlangsung. |
| `status` | `VARCHAR(20)` | Siklus: `draft`, `submitted`, `graded`, `revision`. |
| `rubric_scores` | `JSONB` | Detail skor per kriteria rubrik (1 s/d 4). |
| `final_grade` | `DECIMAL(5, 2)` | Nilai akhir skala 0–100 hasil kalkulasi terbobot. |
| `teacher_feedback`| `TEXT` | Umpan balik korektif dan evaluasi dari guru. |
| `graded_by` | `BIGINT (FK, NULLABLE)`| Guru penilai (relasi ke `users.id`). |

#### Tabel `student_report_attempts` & `grade_histories` (Integritas Audit Akademik)
- `student_report_attempts`: Menyimpan jejak pengumpulan LKS yang bersifat *append-only* setiap kali siswa mengunggah revisi, mencatat *timestamp* penyerahan dan nomor percobaan (*attempt*).
- `grade_histories`: Menyimpan riwayat perubahan nilai oleh guru secara transparan (mencatat nilai lama, nilai baru, tanggal perubahan, dan alasan penyesuaian nilai).

---

### 2.5 Klaster IoT, Perangkat & Telemetri

#### Tabel `devices` (Stasiun Meja Praktik Trainer Kit)
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID perangkat. |
| `school_id` | `BIGINT (FK)` | Relasi ke `schools.id`. |
| `code` | `VARCHAR(50) UNIQUE` | Kode meja stasiun (contoh: `BITANIC-TK-01`). |
| `name` | `VARCHAR(100)` | Nama meja laboratorium (contoh: *Meja Praktik Tomat Ceri*). |
| `description` | `TEXT` | Media tanam dan konfigurasi aktuator pada meja. |
| `ip_address` | `VARCHAR(45)` | Alamat IP lokal pada jaringan lab (metadata internal). |
| `mac_address` | `VARCHAR(20)` | Alamat fisik MAC antarmuka mikrokontroler. |
| `firmware_version`| `VARCHAR(20)` | Versi firmware mikro (contoh: `v2.4.1-esp32`). |
| `is_active` | `BOOLEAN` | Saklar aktivasi meja stasiun. |
| `calibration_offsets` | `JSONB` | Nilai offset kalibrasi linear per parameter sensor. |
| `last_seen_at` | `TIMESTAMP` | Waktu paket hardware terakhir diterima dari kit ini. |

#### Tabel `device_api_keys` (Kredensial Keamanan Ingress IoT)
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID kunci API. |
| `device_id` | `BIGINT (FK)` | Relasi ke `devices.id`. |
| `school_id` | `BIGINT (FK)` | Relasi ke `schools.id`. |
| `key_hash` | `CHAR(64) UNIQUE`| Nilai hash `SHA-256` dari token rahasia perangkat. |
| `prefix` | `VARCHAR(8)` | 8 karakter pembuka kunci untuk identifikasi UI audit. |
| `status` | `VARCHAR(20)` | Status: `active`, `revoked`. |
| `last_used_at` | `TIMESTAMP` | Waktu terakhir kunci digunakan pada header HTTP. |
| `revoked_at` | `TIMESTAMP` | Waktu pencabutan kunci jika terjadi insiden keamanan. |

#### Tabel `telemetry_readings` (Time-Series Telemetri Sensor 7-in-1)
Menyimpan pembacaan telemetri berkecepatan tinggi dari probe tanah dan mikrokontroler.
| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | `BIGSERIAL (PK)` | ID unik pembacaan. |
| `device_id` | `BIGINT (FK)` | Relasi ke `devices.id`. |
| `provenance` | `VARCHAR(20)` | Integritas asal data: `hardware`, `simulation`, `fixture`. |
| `ph` | `DECIMAL(4, 2)` | Derajat keasaman tanah (skala 0.00 – 14.00). |
| `ec` | `DECIMAL(8, 2)` | Konduktivitas listrik (µS/cm). |
| `temperature` | `DECIMAL(5, 2)` | Suhu tanah / media (°C). |
| `humidity` | `DECIMAL(5, 2)` | Kelembapan / lengas tanah (% RH). |
| `nitrogen` | `DECIMAL(8, 2)` | Konsentrasi nitrogen tanah (mg/kg). |
| `phosphorus` | `DECIMAL(8, 2)` | Konsentrasi fosfor tanah (mg/kg). |
| `potassium` | `DECIMAL(8, 2)` | Konsentrasi kalium tanah (mg/kg). |
| `raw_payload` | `JSONB` | Salinan paket asli register Modbus sebelum kalibrasi. |
| `threshold_flags`| `JSONB` | Label evaluasi ambang batas (`normal`, `warning`, `critical`). |
| `applied_offsets`| `JSONB` | Offset kalibrasi perangkat yang diterapkan pada pembacaan ini. |
| `calibration_lineage`| `JSONB` | Rekaman garis keturunan kalibrasi historis. |
| `recorded_at` | `TIMESTAMP` | Waktu pencatatan pengukuran (Index Komposit). |

---

## 3. Strategi Indexing & Optimasi Kinerja PostgreSQL

1. **Composite Time-Series Index**:
   ```sql
   CREATE INDEX telemetry_readings_device_recorded_at_idx 
   ON telemetry_readings (device_id, recorded_at DESC);
   ```
   *Tujuan*: Memungkinkan query riwayat grafik analitik dan pengambilan status data telemetri terkini (*latest reading*) berjalan dalam hitungan milidetik tanpa melakukan full-table scan pada jutaan rekaman data.
2. **Tenant Scoping Indexes**:
   ```sql
   CREATE INDEX users_school_role_idx ON users (school_id, role);
   CREATE INDEX classrooms_school_idx ON classrooms (school_id);
   CREATE INDEX schedules_school_date_idx ON activity_schedules (school_id, activity_date);
   ```
3. **Pessimistic Collision Lock Index**:
   ```sql
   CREATE INDEX schedules_collision_check_idx 
   ON activity_schedules (device_id, activity_date, start_time, end_time);
   ```
   *Tujuan*: Mempercepat operasi verifikasi bentrok jadwal saat pembuatan jadwal praktikum baru.
