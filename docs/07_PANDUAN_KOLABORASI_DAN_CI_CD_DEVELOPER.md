# Panduan Kolaborasi Developer Bitanic (Anti-Nabrak CI/CD & Zero Bug)

Dokumen ini merupakan panduan praktis untuk seluruh pengembang (developer) tim Bitanic agar alur integrasi fitur berjalan lancar, tidak bertabrakan pada pipeline CI/CD, dan mencegah bug lolos ke lingkungan pengujian.

---

## 1. Arsitektur 3-Branch & Alur Integrasi

Bitanic menerapkan model **Enterprise 3-Tier Branch Lifecycle**:

```text
[feature/fix branch] ─── Pull Request ───► [development] (Integrasi Aktif & CI Gate)
                                                   │
                                             Promotion PR (./scripts/promote.sh staging)
                                                   ▼
                                               [staging] (Pengujian Tim QC & Review Atasan)
                                                   │
                                             Promotion PR (./scripts/promote.sh main)
                                                   ▼
                                                [main] (Produksi / Live)
```

### Aturan Emas Branch:
1. **Target PR Developer Selalu `development`**: Jangan pernah membuka PR fitur/bugfix langsung ke `staging` atau `main`.
2. **Promosi Terkendali**: Branch `staging` hanya menerima kode dari `development` via Promotion PR.
3. **Produksi Terproteksi**: Branch `main` hanya menerima kode dari `staging` via Promotion PR setelah disetujui tim QC dan pimpinan.

---

## 2. Perintah Kerja Cepat Developer

Semua otomasi telah disediakan melalui skrip di folder `scripts/`:

### A. Memulai Tugas Baru
```bash
# 1. Pastikan working tree bersih, lalu buat branch baru dari development terbaru:
./scripts/dev-sync.sh feature/nama-fitur-anda
# (Prefix yang diizinkan: feature|fix|chore|docs|refactor|test|hotfix)
```

### B. Sinkronisasi Pekerjaan Harian
Jika developer lain telah menggabungkan perubahan ke `development`:
```bash
# Jalankan di dalam branch fitur Anda:
./scripts/dev-sync.sh
```
Skrip ini akan mengambil `origin/development` terbaru dan menggabungkannya ke branch Anda secara otomatis.

### C. Verifikasi Kualitas Lokal (Wajib Sebelum Push/PR)
Jalankan pengujian gerbang lokal untuk memastikan tidak ada error:
```bash
./scripts/pre-pr-check.sh

# Jika perubahan menyentuh multi-tenancy, database, atau penguncian:
./scripts/pre-pr-check.sh --with-postgres
```
Skrip ini memeriksa:
1. **Sintaks PHP** (`php -l`)
2. **Gaya Kode PSR-12** (`./vendor/bin/pint --test`)
3. **Audit Keamanan Dependensi** (`composer audit`)
4. **Kompilasi Frontend** (`npm run build`)
5. **Suite Pengujian Unit/Fitur** (`php artisan test`)

### D. Push & Buka Pull Request
```bash
# Push branch Anda:
git push -u origin feature/nama-fitur-anda

# Buka PR otomatis ke development:
gh pr create --base development --fill
```

---

## 3. Checklist Menghindari Tabrakan CI/CD & Bug

| Potensi Masalah | Cara Mencegah |
| :--- | :--- |
| **Asset Frontend Gagal Build** | Jangan import library JavaScript yang belum terdaftar di `package.json`. Jalankan `npm run build` sebelum commit. Pre-commit hook akan otomatis memvalidasinya. |
| **Gaya Kode Tidak Rapi** | Format kode dengan `./vendor/bin/pint`. |
| **Test SQLite vs PostgreSQL Berbeda** | Jika menulis query database baru, jalankan test dengan flag `--with-postgres` (`bitanic_test`). |
| **IDOR / Kebocoran Multi-Sekolah** | Setiap query Eloquent pada data sekolah **wajib** menyertakan isolasi `school_id`. |
| **Pesan Commit Ditolak** | Gunakan Conventional Commits: `feat(scope): deskripsi` atau `fix(scope): deskripsi`. Hindari atribusi AI (`Co-Authored-By`). |
| **Branch Staging Terhapus** | Jangan gunakan `staging` sebagai branch head pada PR fitur. GitHub repo setting telah diset `delete_branch_on_merge: false`. |

---

## 4. Promosi Rilis (Khusus Tech Lead / QC)

Ketika fitur-fitur di `development` telah teruji dan siap diperiksa oleh Tim QC:
```bash
# Buka Promotion PR dari development ke staging:
./scripts/promote.sh staging

# Setelah disetujui Tim QC dan Atasan di staging, buka PR ke produksi:
./scripts/promote.sh main
```
