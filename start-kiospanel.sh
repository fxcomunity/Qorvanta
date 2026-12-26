#!/usr/bin/env bash
set -e

php artisan config:clear
php artisan view:clear
php artisan migrate --force
php artisan db:seed --force

mkdir -p storage/logs

if command -v node >/dev/null 2>&1; then
    echo "[Hermes] Node.js detected: $(node -v)"
    (
        cd wa-gateway
        if [ ! -d node_modules/@whiskeysockets/baileys ]; then
            echo "[Hermes] Installing wa-gateway dependencies..."
            npm install --omit=dev --no-audit --no-fund
        fi
        echo "[Hermes] Starting internal WhatsApp Gateway on 127.0.0.1:3001..."
        WA_GATEWAY_HOST=127.0.0.1 WA_GATEWAY_PORT=3001 node server.js > ../storage/logs/wa-gateway.log 2>&1 &
    )
else
    echo "Node.js binary is not available in this PHP container. Use external WAHA/Evolution/Fonnte gateway." > storage/logs/wa-gateway.log
    echo "[Hermes] Node.js not found in PHP container; skipping local wa-gateway."
fi

MAIN_PORT="${PORT:-${SERVER_PORT:-3000}}"
echo "[Hermes] Starting PHP server on 0.0.0.0:${MAIN_PORT}..."
exec php -S "0.0.0.0:${MAIN_PORT}" -t public
