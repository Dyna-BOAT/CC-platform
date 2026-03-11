#!/bin/bash
# SSL certifikat obnova za structuraportal.com
# Koristi certbot kontejner za renew i nginx reload nakon toga.
#
# Korišćenje:
#   Prvo izdavanje:  ./ssl-renew.sh --issue
#   Obnova:          ./ssl-renew.sh
#   Cron (auto):     0 3 * * 1 /path/to/ssl-renew.sh >> /var/log/ssl-renew.log 2>&1

set -e
COMPOSE="docker compose"

# Proveri da li je docker compose v2 ili v1
if ! $COMPOSE version > /dev/null 2>&1; then
    COMPOSE="docker-compose"
fi

if [ "$1" = "--issue" ]; then
    echo "[$(date)] Izdavanje novog certifikata..."
    $COMPOSE run --rm certbot certonly \
        --webroot \
        --webroot-path=/var/www/certbot \
        --email admin@structuraportal.com \
        --agree-tos \
        --no-eff-email \
        -d structuraportal.com \
        -d www.structuraportal.com
else
    echo "[$(date)] Pokretanje certbot renew..."
    $COMPOSE run --rm certbot renew --webroot --webroot-path=/var/www/certbot
fi

echo "[$(date)] Reload nginx konfiguracije..."
$COMPOSE exec nginx nginx -s reload

echo "[$(date)] Gotovo."
