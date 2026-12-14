# Kebijakan Keamanan

## Versi yang didukung

Hanya branch `main` (dan `staging` sebelum rilis) yang menerima perbaikan keamanan.

## Melaporkan kerentanan

**Jangan membuka issue publik.** Gunakan salah satu jalur privat berikut:

1. GitHub → tab **Security** → **Report a vulnerability** (Private Vulnerability Reporting).
2. Email pemilik repositori: Jeremyddarell@gmail.com

Sertakan: deskripsi, langkah reproduksi, dampak (misal lintas-sekolah/IDOR, eskalasi peran, kebocoran telemetri), dan versi/commit.

Target respons: konfirmasi ≤ 3 hari kerja, penilaian awal ≤ 7 hari.

## Area kritis

- **Tenancy**: setiap query harus dibatasi `school_id`; akses lintas sekolah wajib ditolak (403/404).
- **Ingest perangkat**: hanya request ber-`X-Device-Key` valid yang boleh berstatus `hardware` dan memperbarui `last_seen_at`.
- **Aktuasi hardware**: relay/reboot/kalibrasi bersifat simulation-only sampai ada ACK perangkat.
- **Secret**: `.env`, kunci API Midtrans/Gemini, dan kunci perangkat tidak pernah di-commit.

## Jika secret terlanjur ter-commit

1. **Rotasi** secret tersebut segera (menghapus dari git tidak cukup, histori tetap menyimpannya).
2. Beri tahu pemilik repositori.
3. Pembersihan histori dilakukan hanya atas keputusan pemilik.

## Kontrol otomatis

Workflow `Security` menjalankan: gitleaks (seluruh histori), `composer audit`, `npm audit`, Dependency Review pada PR, dan CodeQL. Dependabot memantau Composer, npm, dan GitHub Actions setiap minggu.
