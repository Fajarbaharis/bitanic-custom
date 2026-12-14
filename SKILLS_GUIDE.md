# Panduan Tagging Skills Bitanic untuk Developer & AI Agent

Dokumen ini berisi panduan resmi bagi seluruh developer Bitanic ketika menggunakan asisten AI coding (seperti **Google Antigravity**, **Cursor**, **Claude Code**, atau **GitHub Copilot**).

Dengan men-tag skill yang tepat (`@nama-skill`) dan menerapkan doktrin **Wajib Analisis Markdown Dahulu**, asisten AI akan secara otomatis memahami arsitektur proyek, 3-tier modular Laravel 12, standar fail-closed multi-tenancy, aturan IoT Modbus, keamanan tanpa bocor secret, dan alur 3-branch (`development` -> `staging` -> `main`) tanpa melanggar aturan proyek.

---

## 0. Aturan Emas: AI Wajib Menganalisis File `.md` Sebelum Menulis Kode!

Setiap kali Anda memberikan prompt kepada AI assistant untuk mengerjakan atau mereview fitur, **AI HARUS menganalisis dokumen panduan proyek (.md) terlebih dahulu**. Ini mencegah AI berhalusinasi skema database, mencegah kebocoran multi-tenancy, dan menjamin kepatuhan kurikulum ATPH 4.0.

Dokumen kunci yang wajib dibaca AI sesuai bidang tugas:
- Arsitektur Sistem 3-Tier: [`docs/01_ARSITEKTUR_SISTEM.md`](docs/01_ARSITEKTUR_SISTEM.md)
- Skema Database & Relasi: [`docs/02_SKEMA_DATABASE_DAN_ERD.md`](docs/02_SKEMA_DATABASE_DAN_ERD.md)
- Matriks Hak Akses & Tenancy: [`docs/03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md`](docs/03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md)
- Alur Bisnis & Modul ATPH 4.0: [`docs/04_ALUR_BISNIS_DAN_WORKFLOW_EDUKASI.md`](docs/04_ALUR_BISNIS_DAN_WORKFLOW_EDUKASI.md)
- Spesifikasi Sensor & Modbus: [`docs/05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md`](docs/05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md)
- Standar Developer & Git 3-Branch: [`docs/06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md`](docs/06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md) dan [`CONTRIBUTING.md`](CONTRIBUTING.md)
- Standar Anti-Slop Visual: [`.agent/ANTI_AI_SLOP_DOCTRINE.md`](.agent/ANTI_AI_SLOP_DOCTRINE.md)
- Manual Operasional & Baseline: [`AGENTS.md`](AGENTS.md) dan [`.agent/AGENT.md`](.agent/AGENT.md)

---

## 1. Daftar 6 Skills Resmi Bitanic

| Nama Skill (Tag) | Sasaran & Lingkup Tugas | Dokumen .MD yang Dianalisis AI |
|---|---|---|
| **`@bitanic-contributor-workflow`** | Alur branching `feature/<topik>`, PR ke `development`, promosi ke `staging` & `main`, Conventional Commits. | `CONTRIBUTING.md`, `docs/06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md` |
| **`@bitanic-backend-dev`** | Controller, Actions, Services, Models, Migrasi, Policies, dan PHPUnit Feature tests dengan isolasi sekolah (`school_id`). | `docs/01_ARSITEKTUR_SISTEM.md`, `docs/02_SKEMA_DATABASE_DAN_ERD.md`, `docs/03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md` |
| **`@bitanic-frontend-blade`** | Blade views, Tailwind CSS v4, Alpine.js, ApexCharts, dan pencegahan layout shift (`.font-tabular`). | `.agent/ANTI_AI_SLOP_DOCTRINE.md`, `docs/04_ALUR_BISNIS_DAN_WORKFLOW_EDUKASI.md` |
| **`@bitanic-iot-telemetry`** | Sensor tanah 7-in-1 Modbus RS485, ingest telemetri Trainer Kit, aturan provenance (`hardware`/`simulation`), dan safety gate relai. | `docs/05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md`, `.agent/KNOWLEDGE.md` |
| **`@bitanic-security-hygiene`** | Penanganan file `.env`, rotasi kunci API perangkat, audit dependensi (`composer audit`, `npm audit`), dan pencegahan kebocoran secret. | `SECURITY.md`, `.agent/WORKFLOW_AND_SAFETY_GATES.md` |
| **`@bitanic-pr-review`** | Analisis keamanan PR, audit IDOR, kepatuhan migrasi, dan promosi antar-branch (`dev` -> `staging` -> `main`). | `.agent/WORKFLOW_AND_SAFETY_GATES.md`, `BACKLOG_REVISED.md` |

---

## 2. Model 3 Branch Resmi Bitanic

```text
Developer (feature/*) ──► Pull Request ──► development (Integrasi & CI)
                                               │
                                         Promotion PR
                                               ▼
                                           staging (QC & Pimpinan/Atasan)
                                               │
                                         Promotion PR
                                               ▼
                                             main (Produksi)
```

1. **`development`**: Tempat developer mengintegrasikan fitur baru. Semua PR fitur ditujukan ke sini.
2. **`staging`**: Tempat tim Quality Control (QC) dan Atasan/Pimpinan mereview, mencoba di server staging, dan memverifikasi bebas anomali.
3. **`main`**: Kode produksi stabil yang siap rilis.

---

## 3. Template Prompt Siap Pakai untuk Developer (Built-in MD Analysis)

Cukup salin template di bawah ini saat meminta bantuan AI assistant:

### Skenario A: Memulai Fitur Baru dari Nol
```markdown
@bitanic-contributor-workflow
Sebelum membuat branch atau menulis kode, tolong analisis docs/06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md dan CONTRIBUTING.md.
Saya mau mengerjakan fitur: [sebutkan nama fitur].
Tolong pandu saya membuat branch kerja baru dari origin/development terbaru dan pastikan alur kerja saya sesuai standar Bitanic.
```

### Skenario B: Membuat Fitur Backend (CRUD, Action, Model, Database)
```markdown
@bitanic-backend-dev @bitanic-contributor-workflow
Tolong analisis dokumen docs/01_ARSITEKTUR_SISTEM.md, docs/02_SKEMA_DATABASE_DAN_ERD.md, dan docs/03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md terlebih dahulu.
Setelah paham konteksnya, buatkan endpoint dan logika untuk: [sebutkan fitur backend].
Pastikan:
1. Controller tipis, mendelegasikan ke Action/Service.
2. Semua query terisolasi fail-closed dengan school_id (zero-IDOR).
3. Migration additive dengan composite index yang tepat, tanpa DROP/TRUNCATE.
4. Feature test PHPUnit menguji skenario sukses dan penolakan lintas sekolah.
```

### Skenario C: Mengerjakan Tampilan Halaman (Blade & Tailwind CSS)
```markdown
@bitanic-frontend-blade
Tolong baca dan analisis .agent/ANTI_AI_SLOP_DOCTRINE.md serta resources/views/layouts/app.blade.php terlebih dahulu.
Saya ingin membuat/merapikan halaman: [sebutkan halaman].
Pastikan:
1. Memakai layout standar Bitanic tanpa topbar navigasi ganda.
2. Angka dan telemetri wajib memakai kelas .font-tabular untuk mencegah pergeseran layout (layout shift).
3. Tampilkan status provenance (Hardware, Simulasi, Fixture) dan empty state secara jujur tanpa angka palsu.
4. Responsif di breakpoint mobile (390px), tablet (768px), dan desktop (1440px).
```

### Skenario D: Mengerjakan Modul IoT / Sensor / Modbus / Relai
```markdown
@bitanic-iot-telemetry @bitanic-backend-dev
Tolong analisis docs/05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md dan .agent/KNOWLEDGE.md sebelum menyentuh kode.
Saya sedang mengintegrasikan: [sebutkan fitur IoT/sensor/relai].
Ingat aturan keras Bitanic:
1. Hanya ingest terotentikasi X-Device-Key yang boleh berstatus 'hardware' dan memperbarui last_seen_at.
2. Jangan pernah memalsukan nilai sensor saat offline (gunakan tanda strip —).
3. Tombol relai/aktuator harus tetap berstatus simulasi sampai ada ACK hardware fisik terverifikasi.
```

### Skenario E: Verifikasi Kualitas Sebelum Commit & Buka PR ke `development`
```markdown
@bitanic-contributor-workflow @bitanic-security-hygiene
Tolong analisis panduan di CONTRIBUTING.md dan jalankan pemeriksaan sebelum PR:
1. Jalankan linter Pint dan pastikan lulus.
2. Jalankan test suite PHPUnit (SQLite dan bila perlu PostgreSQL).
3. Pastikan tidak ada file .env, kunci rahasia, atau dump database yang ikut ter-stage.
4. Buatkan pesan commit Conventional Commits yang tepat tanpa atribusi AI.
5. Pandu saya membuat PR dengan base branch 'development'.
```

### Skenario F: Promosi dari `development` ke `staging` (QC & Atasan)
```markdown
@bitanic-pr-review @bitanic-contributor-workflow
Fitur-fitur di development sudah siap diajukan ke staging untuk pengujian tim QC dan review atasan.
Tolong siapkan draft Promotion PR dari branch 'development' ke 'staging':
1. Sertakan checklist pengujian QC.
2. Pastikan seluruh pipeline CI Gate hijau.
3. Rangkum daftar perubahan fitur yang perlu diuji oleh tim QC dan atasan.
```

### Skenario G: Promosi dari `staging` ke `main` (Produksi)
```markdown
@bitanic-pr-review
Tim QC dan atasan telah menyelesaikan peninjauan di staging dan memberikan persetujuan (sign-off).
Tolong siapkan Promotion PR dari 'staging' ke 'main':
1. Verifikasi checklist sign-off atasan dan hasil uji QC.
2. Pastikan tidak ada migrasi destruktif.
3. Siapkan release notes untuk produksi.
```
