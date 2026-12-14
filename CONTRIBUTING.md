# Panduan Kontribusi Bitanic

Terima kasih sudah ikut mengembangkan Bitanic. Dokumen ini berlaku untuk seluruh kontributor dan tim pengembang.

---

## 1. Strategi 3-Branch & Alur Promosi

Bitanic menerapkan alur pengembangan 3-tier branch yang ketat untuk menjamin stabilitas produksi:

```text
Developer (feature/*) ──► Pull Request ──► development (Integrasi Fitur)
                                               │
                                         Promotion PR
                                               ▼
                                           staging (QC & Review Atasan)
                                               │
                                         Promotion PR
                                               ▼
                                             main (Produksi Stabil)
```

| Branch | Fungsi Utama | Sumber Perubahan | Siapa yang Menyetujui |
|---|---|---|---|
| **`development`** | Integrasi aktif fitur baru oleh seluruh developer. | PR dari branch `feature/*`, `fix/*`, `chore/*` | Maintainer / Tech Lead |
| **`staging`** | Tempat pengujian oleh Tim QC/QA dan peninjauan oleh Pimpinan / Atasan. Terhubung ke server staging. | Promotion PR dari `development` | Tim QC & Lead Developer |
| **`main`** | Kode produksi live dan stabil. | Promotion PR dari `staging` (atau `hotfix/*` darurat) | Repository Owner (@JexyDev) |

> **PERINGATAN KERAS**: Dilarang melakukan direct push ke `development`, `staging`, maupun `main`. Seluruh perubahan wajib melalui Pull Request dan lulus seluruh CI/CD quality gate.

---

## 2. Aturan Wajib untuk Developer AI (Pre-Flight Analysis)

Jika Anda atau kontributor menggunakan asisten coding AI (Antigravity, Cursor, Claude Code, GitHub Copilot):
- **Wajib Analisis Markdown Dahulu**: Sebelum AI menulis atau mengubah kode, instruksikan AI untuk membaca dan menganalisis berkas dokumentasi di folder `docs/` (`01_ARSITEKTUR_SISTEM.md` s/d `06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md`) serta `AGENTS.md` & `.agent/`.
- Jangan biarkan AI menebak nama kolom database, relasi model, atau aturan multi-tenancy.
- Gunakan panduan prompt dan tagging skill di [SKILLS_GUIDE.md](SKILLS_GUIDE.md).

---

## 3. Setup Lokal (Sekali Saja)

```bash
git clone https://github.com/JexyDev/Bitanic.git && cd Bitanic
./scripts/setup-dev.sh          # Aktifkan git hooks lokal, buat .env dari .env.example
composer install && npm ci
php artisan key:generate
# Siapkan PostgreSQL lokal (bitanic_db), isi DB_PASSWORD di .env
php artisan migrate --seed
composer dev                    # Jalankan server + queue + log + vite
```

> Jangan pernah menjalankan test terhadap `bitanic_db` (development). Test otomatis hanya memakai database terisolasi `bitanic_test` atau SQLite in-memory.

---

## 4. Alur Kerja Harian Developer

```text
pull development  ->  branch sendiri  ->  commit kecil  ->  cek lokal  ->  push branch  ->  PR ke development
```

| Langkah | Perintah |
|---|---|
| 1. Ambil kode `development` terbaru + buat branch | `./scripts/dev-sync.sh feature/<topik>` |
| 2. Kerjakan, commit kecil & terisolasi | `git add <file...>` lalu `git commit -m "feat(scope): pesan"` |
| 3. Sinkron lagi dengan `development` | `./scripts/dev-sync.sh` |
| 4. Jalankan quality gate lokal sebelum PR | `./scripts/pre-pr-check.sh` (tambah `--with-postgres` bila menyentuh database/tenancy) |
| 5. Push branch Anda ke remote | `git push -u origin feature/<topik>` |
| 6. Buka PR ke `development` | `gh pr create --base development --fill`, lengkapi template PR |
| 7. Perbaiki jika ada catatan review | Tambahkan commit baru di branch yang sama (tanpa force-push) |
| 8. Setelah dimerge ke `development` | `git switch development && ./scripts/dev-sync.sh` sebelum task baru |

### Standar Penamaan & Format:
- **Nama branch**: `feature|fix|chore|docs|refactor|test|hotfix/<topik-huruf-kecil>`
- **Format commit**: Conventional Commits `feat|fix|refactor|style|test|docs|chore|ci|perf|build(scope): pesan`
- **Aturan commit**: Satu perubahan logis per commit, stage file secara eksplisit (`git add <file>`), **tanpa atribusi AI** (`Co-Authored-By`, "Generated with").

---

## 5. Yang Menegakkan Aturan Ini (CI/CD Ketat)

1. **Git Hooks Lokal** (`.githooks/`):
   - `pre-push`: Blokir push langsung dan force-push ke `development`, `staging`, dan `main`.
   - `commit-msg`: Validasi format Conventional Commits dan blokir atribusi AI.
   - `pre-commit`: Blokir file terlarang (`.env`, kunci privat, dump SQL) dan jalankan Pint.
2. **CI Pipeline** (`.github/workflows/ci.yml`):
   - Linting via Laravel Pint & Composer validate.
   - Pengujian otomatis PHPUnit SQLite.
   - Pengujian ketat PostgreSQL 17 multi-tenancy & race-condition concurrency.
   - Build frontend assets Vite + Tailwind CSS v4.
   - Pemeriksaan integritas anomali (migrasi, seeder, baseline immutability).
   - Check gabungan **CI Gate**.
3. **PR Policy** (`.github/workflows/pr-policy.yml`):
   - Verifikasi target branch & asal branch:
     - PR ke `development` harus berasal dari `feature/*`, `fix/*`, `chore/*`, dll.
     - PR ke `staging` harus berasal dari `development` (dengan checklist QC).
     - PR ke `main` harus berasal dari `staging` (dengan sign-off atasan).
   - Pemblokiran file kredensial/baseline terlarang.
4. **Security Workflow** (`.github/workflows/security.yml`):
   - Secret scanning riwayat penuh dengan Gitleaks.
   - Audit celah keamanan dependensi PHP (`composer audit`) & JS (`npm audit`).

---

## 6. Aturan Keras Arsitektur & Keamanan

- **Controller Tipis**: Delegasikan seluruh logika bisnis ke domain Actions dan Services.
- **Tenancy Fail-Closed**: Setiap query wajib dibatasi `school_id`. Penetrasi lintas sekolah wajib ditolak (HTTP 403/404).
- **Kejujuran Telemetri**: Jangan pernah memalsukan nilai sensor saat offline (tampilkan tanda `—`).
- **Safety Actuator**: Kontrol relai, reboot, dan kalibrasi tetap berstatus simulasi di UI hingga ada ACK perangkat fisik.
- **Baseline Kebal (Immutable)**: Direktori `upi-edge/` dan berkas `dump_upiedge.sql` adalah referensi murni dan dilarang dimodifikasi.
