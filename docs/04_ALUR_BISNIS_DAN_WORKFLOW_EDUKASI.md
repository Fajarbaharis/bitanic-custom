# Alur Bisnis & Workflow Edukasi Vokasi Bitanic

Dokumen ini menjelaskan proses bisnis lengkap dari onboarding sekolah, administrasi akademik, hingga siklus pelaksanaan praktikum vokasi ATPH 4.0 berbasis **12 Modul Kurikulum Merdeka** pada platform **Bitanic**.

---

## 1. Peta Alur Bisnis Menyeluruh (End-to-End Business Flow)

```mermaid
flowchart TD
    subgraph S1["Fase 1: Onboarding Sekolah & Lisensi"]
        A1[Superuser Buat Sekolah Baru] --> A2[Superuser Provisioning Akun Admin Sekolah]
        A2 --> A3[Superuser Terbitkan Lisensi Institusi & Kuota Kit]
    end

    subgraph S2["Fase 2: Konfigurasi Akademik & Rombel"]
        B1[Admin Sekolah Login & Ganti Password Awal] --> B2[Admin Atur Tahun Ajaran & Semester]
        B2 --> B3[Admin Buat Kelas / Rombel & Import Pengguna]
        B3 --> B4[Admin/Guru Buat Kelompok Siswa & Alokasi Meja Kit]
    end

    subgraph S3["Fase 3: Siklus Praktikum Vokasi ATPH 4.0"]
        C1[Guru Pilih Modul 1-12 atau Buat Modul Kustom] --> C2[Guru Jadwalkan Sesi Praktikum di Kalender]
        C2 -->|Cek Bentrok Meja & Waktu| C3{Tabrakan Jadwal?}
        C3 -- Ya --> C2
        C3 -- Tidak --> C4[Jadwal Terbit & Meja Kit Dipesan]
        C4 --> C5[Siswa Praktik & Mengamati Sensor 7-in-1]
        C5 --> C6[Siswa Kumpulkan LKS Digital + Snapshot Telemetri]
        C6 --> C7[Guru Menilai dengan Rubrik 4-Skala]
        C7 --> C8{Perlu Revisi?}
        C8 -- Ya --> C6
        C8 -- Lulus --> C9[Nilai Tersimpan & Rapor Kompetensi Terbit]
    end

    S1 --> S2 --> S3
```

---

## 2. Fase 1: Onboarding Sekolah & Aktivasi Lisensi

1. **Pembuatan Sekolah Baru (`POST /master/schools`)**:
   - Superuser mendaftarkan institusi sekolah dengan data NPSN resmi, nama sekolah, nomor telepon, alamat lengkap, dan koordinat GPS (lintang/bujur).
   - Data wilayah terhubung dengan master kode provinsi dan kabupaten/kota BPS Kemendagri (`provinces` & `regencies`).
2. **Provisioning Akun Admin Sekolah (`POST /master/schools/{school}/admins`)**:
   - Superuser membuat akun administrator awal sekolah dengan status `must_change_password = true`.
   - Admin sekolah akan diarahkan untuk memperbarui kata sandi saat pertama kali masuk ke sistem.
3. **Penerbitan Lisensi Institusi (`school_licenses`)**:
   - Superuser menerbitkan lisensi komersial dengan batas kuota meja kit, kuota siswa, kuota guru, dan tanggal kedaluwarsa.
   - Sistem dilengkapi *grace period* otomatis untuk memastikan operasional belajar mengajar tidak terhenti mendadak saat perpanjangan lisensi.

---

## 3. Fase 2: Konfigurasi Akademik, Kelas & Kelompok Siswa

1. **Pengaturan Tahun Ajaran (`POST /classes/academic-year`)**:
   - Admin sekolah mengatur tahun ajaran aktif (misal: *2026/2027*) dan semester berjalan (*Ganjil* atau *Genap*).
2. **Manajemen Rombongan Belajar / Kelas (`/classes`)**:
   - Admin atau Guru membuat kelas (misal: *XII ATPH 1*), menetapkan wali kelas (*homeroom teacher*), dan menentukan kompetensi keahlian.
3. **Manajemen Kelompok Praktikum (`student_groups`)**:
   - Setiap kelas dapat dibagi menjadi beberapa kelompok praktikum (misal: *Kelompok 1 - Hidroponik Melon Fertigasi*).
   - Kelompok dapat ditautkan ke meja Trainer Kit utama yang akan digunakan selama satu semester.
   - Ketua kelompok (*leader*) dapat dipilih dari salah satu siswa anggota.
4. **Alokasi Siswa & Fitur Nampan Siswa Belum Berkelompok (*Unassigned Tray*)**:
   - Halaman manajemen kelas menyediakan area khusus **"Siswa Belum Memiliki Kelompok"** untuk melihat siswa yang baru diimpor dan belum dialokasikan ke meja laboratorium.
   - Admin/Guru dapat mengalokasikan siswa dengan satu kali klik (`POST /students/{id}/allocate`).
   - Anggota kelompok dapat dilepas sewaktu-waktu (*unassigned*) tanpa menghapus identitas kelas siswa.
   - Jika suatu kelompok dibubarkan/dihapus (`DELETE /groups/{id}`), relasi anggota otomatis dilepaskan secara aman (*detached*) tanpa menghapus akun siswa dari sistem.

---

## 4. Fase 3: Siklus Praktikum Vokasi Kurikulum Merdeka ATPH 4.0

### 4.1 Standar 12 Modul Praktikum Kurikulum Merdeka
Platform menyediakan 12 modul bawaan yang disusun sesuai capaian pembelajaran vokasi pertanian presisi modern:
1. **Modul 01**: Pengenalan Trainer Kit IoT & Arsitektur Sensor Modbus RS485.
2. **Modul 02**: Kalibrasi Sensor Keasaman Tanah (pH) & Larutan Nutrisi.
3. **Modul 03**: Konduktivitas Listrik (EC) & Manajemen Kepekatan Nutrisi AB-Mix.
4. **Modul 04**: Kelembapan Tanah (Lengas) & Dinamika Air Kapiler Media Tanam.
5. **Modul 05**: Suhu & Iklim Mikro Rumah Kaca (*Greenhouse Microclimate*).
6. **Modul 06**: Unsur Hara Makro (Nitrogen, Fosfor, Kalium / NPK) & Kebutuhan Pupuk.
7. **Modul 07**: Otomasi Irigasi Tetes Berbasis Ambang Batas Lengas Tanah.
8. **Modul 08**: Sistem Sirkulasi Hidroponik Substrat & Fertigasi Presisi.
9. **Modul 09**: Aeroponik & Pengkabutan Akar Tekanan Tinggi.
10. **Modul 10**: Diagnosis Anomali Agronomi & Defisiensi Hara Tanaman.
11. **Modul 11**: Analitik Korelasi Sensor (pH vs EC & Suhu vs Lengas).
12. **Modul 12**: Debugging Protokol Industri Raw Modbus RTU / RS485.

*Guru juga diberikan kebebasan untuk menyusun Modul Praktikum Kustom Lokal (`POST /modules`) khusus untuk kebutuhan kurikulum muatan lokal sekolah.*

---

### 4.2 Penjadwalan Praktikum & Algoritma Pencegahan Bentrok (*Collision Prevention*)

Sebelum praktikum dimulai di laboratorium, Guru menjadwalkan sesi melalui menu Jadwal (`POST /schedules`). Aksi penjadwalan dilindungi oleh algoritma *concurrency lock* pada [CreateScheduleAction.php](file:///c:/Users/user/Nata/MAKERINDO/Bitanic/bitanic-app/app/Actions/Schedule/CreateScheduleAction.php):

```mermaid
graph TD
    Req[Request Jadwal Baru] --> Lock[Pessimistic Row Lock: Meja Kit, Guru, Kelas, Kelompok]
    Lock --> C1{Meja Kit Sudah Dipesan pada Jam Sama?}
    C1 -- Ya --> Err1[Tolak: Meja Kit Sedang Dipakai]
    C1 -- Tidak --> C2{Guru Pembimbing Memiliki Jam Bentrok?}
    C2 -- Ya --> Err2[Tolak: Guru Sedang Membimbing Kelas Lain]
    C2 -- Tidak --> C3{Kelas / Kelompok Memiliki Jadwal Lain?}
    C3 -- Ya --> Err3[Tolak: Rombel Sedang Terjadwal]
    C3 -- Tidak --> Save[Simpan Jadwal ke Database & Daftarkan Partisipan]
```

Aturan validasi tumpang tindih waktu (*time overlap algorithm*):
$$\text{Overlap} = (\text{Start}_{\text{baru}} < \text{End}_{\text{lama}}) \land (\text{End}_{\text{baru}} > \text{Start}_{\text{lama}})$$
Jika terdeteksi bentrok pada salah satu sumber daya fisik (meja, guru, atau rombel siswa), permintaan langsung dibatalkan dengan transaksi *rollback*.

---

### 4.3 Pengumpulan LKS Digital & Bukti Snapshot Telemetri

1. Siswa login ke portal Bitanic, membuka modul praktikum aktif yang dijadwalkan, dan menuju meja kit yang telah dialokasikan.
2. Siswa mengisi formulir Lembar Kerja Siswa (LKS) digital secara langsung di platform:
   - Jawaban atas pertanyaan evaluasi materi praktikum.
   - Catatan pengamatan fisik tanaman dan perlakuan media.
   - **Snapshot Bukti Sensor**: Siswa menekan tombol penangkap data untuk menyematkan salinan pembacaan telemetri sensor saat itu (pH, EC, lengas, suhu, NPK) ke dalam LKS sebagai bukti otentik praktikum lapangan.
3. Status laporan berubah menjadi `submitted` dan rekaman pengumpulan diarsipkan pada tabel `student_report_attempts`.

---

### 4.4 Penilaian Guru Berbasis Rubrik 4-Skala & Rapor Kompetensi

1. Guru membuka menu **Laporan Praktikum & Penilaian** (`/reports`).
2. Guru memeriksa jawaban LKS, foto/bukti telemetri, dan memberikan skor pada setiap kriteria rubrik kompetensi:
   - **Skor 4**: Sangat Kompeten (bobot 100%)
   - **Skor 3**: Kompeten (bobot 85%)
   - **Skor 2**: Cukup Kompeten (bobot 75%)
   - **Skor 1**: Belum Kompeten (bobot 60%)
3. Sistem menghitung nilai akhir secara terbobot:
   $$\text{Final Grade} = \sum_{i=1}^{n} \left( \text{Persentase}(S_i) \times \frac{W_i}{100} \right)$$
4. Guru menuliskan umpan balik tertulis (*teacher feedback*).
5. Jika siswa belum memenuhi standar kelulusan, guru dapat memilih opsi **"Minta Revisi"** (`POST .../request-revision`), yang mengembalikan status LKS menjadi `revision` agar siswa dapat melengkapi kembali laporannya.
6. Laporan yang telah dinilai (`graded`) otomatis masuk ke dalam ringkasan portofolio dan Rapor Kompetensi Siswa (`/assessment`).
