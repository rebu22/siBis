#!/usr/bin/env bash
# ponytail: satu mesin, tanpa systemd. Kalau nanti perlu hidup setelah logout/reboot, pindah ke systemd.
set -euo pipefail
cd "$(dirname "$0")"

# Autostart GNOME tidak mewarisi PATH terminal; php ada di ~/.local/bin.
export PATH="$HOME/.local/bin:$PATH"

up() { curl -sf -m 2 "http://127.0.0.1:$1" >/dev/null 2>&1; }

# Ekstraksi PDF + tanya-jawab AI sekarang jalan di Laravel (LLM_* di backend/.env), tanpa layanan Python.
up 8000 || { setsid nohup sh -c 'cd backend && exec php artisan serve --host=127.0.0.1 --port=8000' >/tmp/sibis.log 2>&1 </dev/null & echo "aplikasi: dinyalakan"; }

for _ in $(seq 40); do up 8000 && break; sleep 1; done
up 8000 || { echo "gagal menyalakan aplikasi di port 8000, lihat /tmp/sibis.log" >&2; exit 1; }

echo "aplikasi : http://127.0.0.1:8000"
