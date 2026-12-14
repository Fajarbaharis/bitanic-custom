# Setup Repositori GitHub (Pemilik)

Panduan satu kali untuk pemilik repo `JexyDev/Bitanic`. Bagian 2 dan 3 dilakukan di web UI karena memerlukan hak admin.

## 1. Autentikasi & push pertama

```bash
gh auth login                      # pilih GitHub.com, HTTPS, login via browser
git remote set-url origin https://github.com/JexyDev/Bitanic.git
git push -u origin main
```

## 2. Undang 2 kolaborator

Settings → Collaborators → **Add people** → role **Write** (bukan Admin). Teman Anda wajib mengaktifkan 2FA.
Setelah mereka bergabung, tambahkan username mereka ke `.github/CODEOWNERS` untuk area yang mereka tangani.

## 3. Branch protection (Settings → Branches → Add ruleset/rule untuk `main`)

> [!IMPORTANT]
> **Branch protection dan rulesets TIDAK tersedia untuk repo private di plan gratis** (API menjawab 403). Tanpa fitur ini, kolaborator berperan Write secara teknis *bisa* push langsung ke `main`. Pilih salah satu:
> 1. **GitHub Pro** (sekitar USD 4/bulan): mengaktifkan branch protection di repo private. **Rekomendasi.**
> 2. Jadikan repo **public**: gratis, tetapi baca bagian "Sebelum repo dibuka" di bawah dulu.
>
> Selama belum, kontrol pengganti yang aktif: git hooks lokal, workflow `PR Policy` (menandai push langsung non-pemilik sebagai gagal), dan kepercayaan antar tim. Itu **deteksi**, bukan pencegahan.

Setelah plan mendukung, atur:

- Require a pull request before merging; **Required approvals: 1**
- Dismiss stale approvals when new commits are pushed
- Require review from Code Owners
- Require status checks: **`CI Gate`** (dan opsional `Secret scan (gitleaks)`, `Dependency audit (Composer + npm)`)
- Require branches to be up to date before merging
- Require conversation resolution
- Block force pushes; block deletions
- (Opsional) Require linear history, mengikuti aturan "fast-forward bila bersih"

Lakukan hal yang sama untuk `staging` bila dipakai.

## 4. Fitur keamanan (Settings → Code security)

Aktifkan: **Dependency graph**, **Dependabot alerts**, **Dependabot security updates**, **Secret scanning + Push protection**, **Private vulnerability reporting**, dan **Code scanning** (CodeQL sudah ada di workflow `Security`).

> CodeQL, secret scanning, dan push protection gratis untuk repo publik. Untuk repo privat butuh GitHub Advanced Security.

## 5. Environment `staging` (Settings → Environments → New)

Tambahkan Required reviewers (opsional) lalu isi:

| Tipe | Nama | Isi |
|---|---|---|
| Secret | `STAGING_SSH_HOST` | host/IP VPS |
| Secret | `STAGING_SSH_USER` | user deploy (non-root) |
| Secret | `STAGING_SSH_KEY` | private key ed25519 khusus deploy |
| Secret | `STAGING_SSH_KNOWN_HOSTS` | output `ssh-keyscan -t ed25519 <host>` |
| Variable | `STAGING_DEPLOY_PATH` | mis. `/var/www/bitanic-staging` |

Buat key khusus: `ssh-keygen -t ed25519 -f deploy_key -C github-deploy-staging -N ""`; pasang `deploy_key.pub` di `~/.ssh/authorized_keys` VPS, lalu **hapus file key lokal**.

> Workflow lama memakai password SSH (`sshpass`) dan `StrictHostKeyChecking=no`. Itu diganti dengan key auth dan host key yang di-pin. Secret lama `STAGING_VPS_*`/`VPS_*` sebaiknya dihapus dari repo, dan **password VPS yang pernah dipakai sebaiknya diganti**.

## 6. Pengaturan yang sudah diterapkan lewat API

- Squash merge saja (merge commit dan rebase dinonaktifkan), judul squash = judul PR.
- Hapus branch otomatis setelah merge.
- Workflow permissions default = read, Actions tidak boleh meng-approve PR.
- Dependabot alerts dan security updates aktif.

## 7. Sebelum repo dibuka (public)

Jangan dipublikasikan sebelum: (a) API key perangkat `BTLP-UPI` di `app/Console/Commands/ImportLegacyDataCommand.php` dirotasi dan dikeluarkan dari kode (sudah ada di histori git), (b) gitleaks hijau, (c) data sekolah/siswa nyata tidak ada di repo.

## 8. Pengaturan lain

- Settings → General → Pull Requests: aktifkan "Automatically delete head branches"; izinkan Squash atau Rebase merge.
- Settings → Actions → General: Workflow permissions = **Read repository contents**; "Require approval for first-time contributors".
