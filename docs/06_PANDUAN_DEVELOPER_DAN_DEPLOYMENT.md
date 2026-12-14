# Panduan Pengembang & Deployment Bitanic (Developer & Deployment Guide)

Dokumen ini menyediakan panduan teknis langkah demi langkah untuk menginstalasi, mengonfigurasi, menguji, dan men-deploy platform **Bitanic** ke lingkungan lokal dan peladen produksi (*production server*).

---

## 1. Prasyarat Sistem (System Requirements)

Pastikan lingkungan lokal atau server telah terpasang dependensi dengan versi minimum berikut:
- **PHP**: Versi `8.3+` untuk runtime server produksi (`composer install --no-dev -o`) dan PHP `8.4` untuk runner CI / PHPUnit 13.4+.
  - Ekstensi PHP wajib: `pdo_pgsql`, `pgsql`, `pdo_sqlite`, `sqlite3`, `curl`, `mbstring`, `bcmath`, `xml`, `zip`, `intl`.
- **Database**: **PostgreSQL 17+** (diuji stabil pada PostgreSQL 17.6) untuk database utama dan tenancy; **SQLite 3** untuk runner pengujian otomatis in-memory.
- **Node.js**: Versi `20.x` LTS ke atas & **npm** versi `10.x`.
- **Composer**: Versi `2.6` ke atas.
- **Web Server (Produksi)**: Nginx 1.24+ atau Caddy Server dengan protokol TLS 1.3.

---

## 2. Langkah Instalasi Lingkungan Lokal (Local Setup)

### 2.1 Kloning Repositori & Instalasi Dependensi
```bash
# Masuk ke direktori aplikasi
cd bitanic-app

# Instalasi dependensi backend PHP
composer install

# Instalasi dependensi frontend Node.js
npm install
```

### 2.2 Konfigurasi Berkas Lingkungan (.env)
Salin berkas sampel `.env.example` menjadi `.env`:
```bash
cp .env.example .env
php artisan key:generate
```

Buka `.env` dan sesuaikan parameter koneksi database PostgreSQL lokal Anda:
```dotenv
APP_NAME=Bitanic
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=bitanic_db
DB_USERNAME=postgres
DB_PASSWORD=your_password_here

# Runner antrean asynchronous (bisa 'sync' untuk dev lokal, atau 'database'/'redis')
QUEUE_CONNECTION=database
CACHE_STORE=file
SESSION_DRIVER=database
```

### 2.3 Migrasi Database & Seeding Awal
Pastikan database `bitanic_db` telah dibuat di PostgreSQL:
```bash
# Jalankan migrasi seluruh tabel
php artisan migrate

# Isi database dengan 12 Modul Kurikulum Merdeka, armada Trainer Kit, dan data master
php artisan db:seed
```

### 2.4 Kompilasi Aset Frontend
```bash
# Untuk mode pengembangan dengan Hot Module Replacement (HMR)
npm run dev

# Atau kompilasi produksi
npm run build
```

### 2.5 Menjalankan Server Lokal
Buka 2 terminal terpisah:
```bash
# Terminal 1: Web Server Laravel
php artisan serve --port=8000

# Terminal 2: Worker Antrean (untuk rekomendasi AI & pengiriman notifikasi)
php artisan queue:listen
```
Akses aplikasi melalui peramban di `http://localhost:8000`.

---

## 3. Menjalankan Pengujian Kualitas & Keamanan (Testing & QC)

Bitanic menerapkan disiplin **Zero-Regresi** dan pengujian otomatis ketat:

### 3.1 Perintah Pengujian PHPUnit
```bash
# 1. Jalankan seluruh test suite (631+ tests, SQLite in-memory runner)
php artisan test

# 2. Jalankan test suite terfokus (misal: Journey Audit E2E & Hak Akses)
php artisan test --filter=EndToEndRoleJourneyAndSecurityAuditTest

# 3. Jalankan pengujian isolasi multi-tenant pada PostgreSQL riil (bitanic_test DB)
php artisan test --env=pgsql_testing

# 4. Hentikan pengujian langsung saat ada error pertama
php artisan test --stop-on-failure
```

### 3.2 Pengecekan Standar Format Kode (PSR-12 Linter)
```bash
# Uji kepatuhan format kode tanpa mengubah berkas
./vendor/bin/pint --test

# Otomatis rapikan format seluruh berkas aplikasi
./vendor/bin/pint
```

### 3.3 Verifikasi Build Aset Frontend
```bash
npm run build
```

---

## 4. Perintah Artisan Khusus Bitanic (Custom Commands)

1. **Simulasi Telemetri Sensor Meja Kit (`bitanic:simulate-telemetry`)**:
   Menghasilkan data simulasi acak yang masuk akal secara agronomis untuk menguji dashboard saat perangkat keras fisik sedang tidak terhubung:
   ```bash
   php artisan bitanic:simulate-telemetry --device=BITANIC-TK-01
   ```
   *(Data yang dihasilkan otomatis dilabeli `provenance = simulation` dan tidak memalsukan heartbeat).*
2. **Penegakan Siklus Hidup Lisensi (`license:enforce-lifecycle`)**:
   Memeriksa tanggal kedaluwarsa lisensi seluruh sekolah dan mengirimkan surel pengingat atau menonaktifkan tenant yang masa tenggangnya (*grace period*) telah habis:
   ```bash
   php artisan license:enforce-lifecycle
   ```

---

## 5. Panduan Deployment Produksi (Production Deployment)

### 5.1 Nginx Server Block Configuration
Contoh konfigurasi Nginx aman dengan HTTP/2 dan proteksi header:
```nginx
server {
    listen 80;
    server_name lms.bitanic.id;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name lms.bitanic.id;
    root /var/www/bitanic/bitanic-app/public;

    ssl_certificate /etc/letsencrypt/live/lms.bitanic.id/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/lms.bitanic.id/privkey.pem;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    add_header X-XSS-Protection "1; mode=block";

    index index.php;
    charset utf-8;
    client_max_body_size 30M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_param HTTPS on;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

### 5.2 Supervisor Worker Daemon
Buat berkas `/etc/supervisor/conf.d/bitanic-worker.conf`:
```ini
[program:bitanic-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/bitanic/bitanic-app/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/bitanic/bitanic-app/storage/logs/worker.log
stopwaitsecs=3600
```
Jalankan supervisor:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start bitanic-worker:*
```

### 5.3 Crontab Linux Scheduler
Tambahkan baris berikut pada cron pengguna webserver (`crontab -e -u www-data`):
```cron
* * * * * cd /var/www/bitanic/bitanic-app && php artisan schedule:run >> /dev/null 2>&1
```
Ini akan mengeksekusi pemeriksaan berkala evaluasi anomali sensor, masa tenggang lisensi sekolah, dan pembersihan log otomatis setiap menit.

---

## 6. Strategi 3-Branch & Alur Promosi Rilis (Git Governance)

Bitanic menerapkan alur pengembangan 3-tier branch yang ketat:

```text
[feature/fix branch] ─── Pull Request ───► development (Integrasi Aktif Developer)
                                                │
                                          Promotion PR
                                                ▼
                                            staging (Uji Tim QC & Review Atasan)
                                                │
                                          Promotion PR
                                                ▼
                                              main (Produksi Live & Rilis)
```

1. **`development`**:
   - Cabang integrasi harian.
   - Semua developer membuat branch dari `origin/development` (`feature/<topik>`, `fix/<topik>`).
   - Setiap PR ditujukan ke `development` dan melewati pengujian otomatis (Pint, PHPUnit SQLite, PHPUnit PostgreSQL 17, Vite build, dan Security scan).
2. **`staging`**:
   - Cabang kandidat rilis pra-produksi.
   - Dipromosikan dari `development` via Promotion PR.
   - Memicu deployment otomatis ke server staging.
   - Diuji secara fungsional dan manual oleh Tim QC dan diverifikasi oleh Atasan/Pimpinan proyek.
3. **`main`**:
   - Cabang produksi stabil.
   - Dipromosikan dari `staging` setelah persetujuan penuh (sign-off) dari Tim QC dan Atasan.
   - Dilarang keras melakukan direct push ke `main`, `staging`, maupun `development`.

