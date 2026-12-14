#!/usr/bin/env bash
# Helper script to create Promotion PRs across Bitanic branches:
#   development -> staging (for QC & Leadership review)
#   staging -> main (for Production release)
#
# Usage:
#   ./scripts/promote.sh staging    # Promotes development to staging
#   ./scripts/promote.sh main       # Promotes staging to main

set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

target="${1:-}"

if [[ "$target" != "staging" && "$target" != "main" ]]; then
  echo "Penggunaan: ./scripts/promote.sh [staging|main]"
  echo "  staging : Buat Promotion PR dari 'development' ke 'staging' (untuk tim QC dan atasan)"
  echo "  main    : Buat Promotion PR dari 'staging' ke 'main' (untuk rilis produksi)"
  exit 1
fi

if [ -n "$(git status --porcelain)" ]; then
  echo "✖ Ada perubahan yang belum di-commit. Working tree harus bersih sebelum promosi." >&2
  exit 1
fi

echo "→ Mengambil status cabang terbaru dari origin…"
git fetch origin --prune

if [ "$target" = "staging" ]; then
  source_branch="development"
  target_branch="staging"
  pr_title="chore(release): promote development to staging for QC and leadership review"
  pr_body=$(cat <<'EOF'
## Ringkasan Promosi Rilis (Development -> Staging)

Promosi perubahan fitur dari cabang `development` menuju `staging` untuk pengujian komprehensif oleh Tim QC dan peninjauan oleh Pimpinan / Atasan.

### Checklist Pengujian Tim QC:
- [ ] Pengujian fungsional modul dan alur praktikum Kurikulum Merdeka.
- [ ] Pengujian telemetri sensor workstation dan status provenance (`hardware`/`simulation`/`fixture`).
- [ ] Verifikasi tampilan responsif (Mobile 390px, Tablet 768px, Desktop 1440px).
- [ ] Verifikasi angka sensor menggunakan format `.font-tabular` tanpa layout shift.
- [ ] Verifikasi isolasi multi-tenancy sekolah (Zero-IDOR).

### Peninjauan Atasan / Manajemen:
- [ ] Review fungsionalitas dan kelayakan fitur baru.
- [ ] Persetujuan untuk lanjut ke tahap produksi (sign-off).

### Status CI & Keamanan:
- [ ] Seluruh pipeline CI Gate lulus (Pint, SQLite, PostgreSQL 17, Vite build).
- [ ] Security scan Gitleaks dan audit dependensi bersih.
EOF
)
else
  source_branch="staging"
  target_branch="main"
  pr_title="chore(release): promote staging to production main"
  pr_body=$(cat <<'EOF'
## Ringkasan Rilis Produksi (Staging -> Main)

Promosi kandidat rilis dari cabang `staging` menuju `main` (produksi live) setelah verifikasi lengkap dan persetujuan (sign-off) dari Tim QC dan Atasan.

### Verifikasi Kelayakan Produksi:
- [ ] Tim QC telah memverifikasi seluruh fungsionalitas di server staging.
- [ ] Atasan / Manajemen telah memberikan sign-off persetujuan rilis.
- [ ] Tidak ada migrasi database yang bersifat destruktif atau mengunci tabel lama.
- [ ] Seluruh pipeline pengujian dan keamanan 100% hijau.
- [ ] Aset baseline `upi-edge/` dan `dump_upiedge.sql` tetap utuh dan murni.
EOF
)
fi

echo "→ Memeriksa commit yang akan dipromosikan dari origin/$source_branch ke origin/$target_branch…"
commits_ahead=$(git rev-list --count "origin/$target_branch..origin/$source_branch" 2>/dev/null || echo 0)

if [ "$commits_ahead" -eq 0 ]; then
  echo "ℹ origin/$source_branch tidak memiliki commit baru dibandingkan origin/$target_branch. Tidak ada yang perlu dipromosikan."
  exit 0
fi

echo "→ Ditemukan $commits_ahead commit baru untuk dipromosikan."
echo "→ Membuat Promotion PR menggunakan GitHub CLI (gh)…"

gh pr create \
  --base "$target_branch" \
  --head "$source_branch" \
  --title "$pr_title" \
  --body "$pr_body"

echo "✔ Promotion PR berhasil dibuat! Menunggu review dan persetujuan."
