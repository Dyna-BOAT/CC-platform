#!/bin/bash
# SSL certifikat — structuraportal.com (Let's Encrypt + Docker)
#
# Na produkcijskom serveru (SSH):
#   cd /putanja/do/collision
#   chmod +x ssl-renew.sh
#   ./ssl-renew.sh              # obnova
#   ./ssl-renew.sh --issue      # prvo izdavanje / potpuno novo
#
# Cron (nedeljno): 0 3 * * 1 /putanja/do/collision/ssl-renew.sh >> /var/log/ssl-renew.log 2>&1

set -euo pipefail
cd "$(dirname "$0")"

export LETSENCRYPT_DIR="${LETSENCRYPT_DIR:-/etc/letsencrypt}"
# unutar certbot kontejnera: ./public je mountovan na /var/www/html/public
WEBROOT="/var/www/html/public"
COMPOSE="docker compose"
if ! $COMPOSE version > /dev/null 2>&1; then
    COMPOSE="docker-compose"
fi

mkdir -p "$LETSENCRYPT_DIR"

CERTBOT_CMD=(
    $COMPOSE --profile certbot run --rm certbot
)

if [ "${1:-}" = "--issue" ]; then
    echo "[$(date)] Izdavanje novog certifikata za structuraportal.com..."
    "${CERTBOT_CMD[@]}" certonly \
        --webroot \
        --webroot-path="$WEBROOT" \
        --email admin@structuraportal.com \
        --agree-tos \
        --no-eff-email \
        -d structuraportal.com \
        -d www.structuraportal.com
else
    echo "[$(date)] Obnova certifikata (certbot renew)..."
    if ! "${CERTBOT_CMD[@]}" renew --webroot --webroot-path="$WEBROOT"; then
        echo "[$(date)] Obnova nije uspela — pokušavam ponovno izdavanje..."
        "${CERTBOT_CMD[@]}" certonly \
            --webroot \
            --webroot-path="$WEBROOT" \
            --email admin@structuraportal.com \
            --agree-tos \
            --no-eff-email \
            --force-renewal \
            -d structuraportal.com \
            -d www.structuraportal.com
    fi
fi

echo "[$(date)] Reload nginx..."
$COMPOSE exec nginx nginx -s reload

echo "[$(date)] Certifikat:"
openssl x509 -in "$LETSENCRYPT_DIR/live/structuraportal.com/fullchain.pem" -noout -dates 2>/dev/null || true

echo "[$(date)] Gotovo."
