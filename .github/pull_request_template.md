## Ringkasan
<!-- Satu perubahan logis per PR. Jelaskan apa dan mengapa perubahan ini dibuat. -->

## Jenis Perubahan & Target Branch
<!-- PENTING: Fitur baru dan bugfix WAJIB menargetkan branch 'development'. -->
- [ ] **Feature / Fix / Chore / Docs** (Wajib Target: `development`)
- [ ] **Promotion to Staging** (Target: `staging` — Hanya dari `development` untuk peninjauan Tim QC dan Atasan)
- [ ] **Promotion to Production** (Target: `main` — Hanya dari `staging` untuk rilis produksi)

## Pre-Flight & AI Quality Checklist
- [ ] Telah membaca dan menganalisis dokumentasi `.md` terkait di `docs/` & `.agent/` sebelum menulis kode.
- [ ] Telah menjalankan `./scripts/pre-pr-check.sh` secara lokal dan lulus 100%.
- [ ] Judul PR menggunakan format Conventional Commits (mis. `feat(schedule): ...` atau `fix(auth): ...`).
- [ ] Bebas dari atribut AI (`Co-Authored-By: ...` atau `Generated with ...`).
- [ ] Query database dibatasi `school_id` secara fail-closed (Zero-IDOR teruji).
- [ ] Tidak ada file terlarang, secret, `.env`, atau data dump di diff.
- [ ] Migrasi database bersifat additive (tanpa `DROP`/`TRUNCATE` pada tabel telemetri).
- [ ] Aktuasi hardware (relai/reboot/kalibrasi) jujur berstatus simulation-only tanpa klaim ACK palsu.
- [ ] Angka telemetri dan sensor menggunakan `.font-tabular` untuk mencegah layout shift.
- [ ] Perubahan UI menyertakan bukti screenshot (390 / 768 / 1440 / 1920 px).

## Screenshot / Bukti Verifikasi
