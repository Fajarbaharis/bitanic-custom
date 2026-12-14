#!/usr/bin/env bash
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP_PORT="${APP_PORT:-8010}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5433}"
DB_NAME="${DB_NAME:-bitanic_custom_db}"

cd "$PROJECT_DIR"

echo "=================================================="
echo "  Bitanic Custom Dev Server (Lokal & WiFi)"
echo "  Folder   : $PROJECT_DIR"
echo "  Database : $DB_NAME ($DB_HOST:$DB_PORT)"
echo "=================================================="
echo ""

# 1. Pastikan PostgreSQL berjalan
if ! pg_isready -h "$DB_HOST" -p "$DB_PORT" >/dev/null 2>&1; then
    echo "[DB] PostgreSQL di $DB_HOST:$DB_PORT belum aktif. Mencoba menyalakan..."
    if command -v systemctl >/dev/null 2>&1; then
        sudo systemctl start postgresql || sudo pg_ctlcluster 16 main start || true
    elif command -v pg_ctlcluster >/dev/null 2>&1; then
        sudo pg_ctlcluster 16 main start || true
    fi

    for i in $(seq 1 10); do
        if pg_isready -h "$DB_HOST" -p "$DB_PORT" >/dev/null 2>&1; then
            break
        fi
        sleep 1
    done
fi

if pg_isready -h "$DB_HOST" -p "$DB_PORT" >/dev/null 2>&1; then
    echo "[DB] PostgreSQL AKTIF di $DB_HOST:$DB_PORT"
else
    echo "[ERROR] PostgreSQL belum bisa dihubungi di $DB_HOST:$DB_PORT."
    exit 1
fi

# 2. Deteksi IP WiFi / LAN aktif
WIFI_IP="$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src") {print $(i+1); exit}}' || true)"
if [[ -z "$WIFI_IP" ]]; then
    WIFI_IP="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"
fi

# 3. Pastikan aset build terbaru dipakai agar CSS/JS lancar dari Lokal maupun HP/WiFi
rm -f "$PROJECT_DIR/public/hot"
if [[ ! -f "$PROJECT_DIR/public/build/manifest.json" ]]; then
    echo "[BUILD] Menjalankan npm run build..."
    npm run build
fi

echo ""
echo "  Akses Lokal     : http://127.0.0.1:${APP_PORT}"
if [[ -n "$WIFI_IP" ]]; then
    echo "  Akses WiFi/LAN  : http://${WIFI_IP}:${APP_PORT}"
else
    echo "  Akses WiFi/LAN  : (IP WiFi tidak terdeteksi)"
fi
echo ""
echo "  Tekan Ctrl+C untuk menghentikan semua service."
echo "=================================================="
echo ""

# 4. Jalankan server, queue worker, dan scheduler
PIDS=()

cleanup() {
    echo ""
    echo "[STOP] Menghentikan semua service Bitanic Custom..."
    for pid in "${PIDS[@]:-}"; do
        kill "$pid" 2>/dev/null || true
    done
    wait 2>/dev/null || true
    echo "[DONE] Semua service telah dihentikan."
}
trap cleanup EXIT INT TERM

php -d upload_max_filesize=25M -d post_max_size=30M artisan serve --host=0.0.0.0 --port="$APP_PORT" &
PIDS+=($!)

php artisan queue:listen --tries=1 &
PIDS+=($!)

php artisan schedule:work &
PIDS+=($!)

wait "${PIDS[@]}"
