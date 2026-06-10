#!/bin/bash
# Dijagnostika SSL / certbot — pokrenuti NA PRODUKCIJSKOM SERVERU (SSH), u folderu projekta.
#   cd /putanja/do/collision && bash ssl-check.sh

set -u
cd "$(dirname "$0")"

LE="${LETSENCRYPT_DIR:-/etc/letsencrypt}"
DOMAIN=structuraportal.com
CERT_LIVE="$LE/live/$DOMAIN/fullchain.pem"
CERT_OLD="$LE/$DOMAIN/fullchain.pem"

echo "============================================"
echo " SSL dijagnostika — $(date)"
echo " Host: $(hostname)"
echo " Folder: $(pwd)"
echo " LETSENCRYPT_DIR: $LE"
echo "============================================"
echo

echo "--- 1) Certifikat (live putanja) ---"
if [ -f "$CERT_LIVE" ]; then
    echo "OK: $CERT_LIVE postoji"
    openssl x509 -in "$CERT_LIVE" -noout -subject -dates 2>&1
else
    echo "NEMA: $CERT_LIVE"
fi
echo

echo "--- 2) Certifikat (stari / ravni put) ---"
if [ -f "$CERT_OLD" ]; then
    echo "OK: $CERT_OLD postoji (stara struktura foldera)"
    openssl x509 -in "$CERT_OLD" -noout -subject -dates 2>&1
else
    echo "NEMA: $CERT_OLD"
fi
echo

echo "--- 3) Certbot renewal konfiguracija (host /etc/letsencrypt) ---"
for RENEW_DIR in "$LE/renewal" /etc/letsencrypt/renewal; do
    if [ -d "$RENEW_DIR" ] && ls "$RENEW_DIR/"*.conf >/dev/null 2>&1; then
        echo "OK: $RENEW_DIR"
        ls -la "$RENEW_DIR/" 2>&1
        echo "webroot_path iz renewal fajla (mora biti {projekat}/public na hostu):"
        grep -E 'webroot_path|^\[\[webroot_map\]\]|^[^#].*=' "$RENEW_DIR/$DOMAIN.conf" 2>/dev/null || true
        break
    fi
done
if [ ! -d "$LE/renewal" ] && [ ! -d /etc/letsencrypt/renewal ]; then
    echo "NEMA renewal/*.conf — certbot renew obično NEĆE raditi; treba ./ssl-renew.sh --issue"
fi
echo

echo "--- 3b) Očekivani webroot na hostu ---"
echo "$(pwd)/public"

echo "--- 4) Docker ---"
if command -v docker >/dev/null 2>&1; then
    echo "docker: $(docker --version 2>&1)"
    if docker compose version >/dev/null 2>&1; then
        docker compose ps 2>&1
    elif docker-compose version >/dev/null 2>&1; then
        docker-compose ps 2>&1
    else
        echo "NEMA docker compose"
    fi
else
    echo "NEMA docker komande — ovo verovatno NIJE produkcijski server sa Dockerom"
fi
echo

echo "--- 5) HTTP ACME test (port 80) ---"
mkdir -p public/.well-known/acme-challenge
echo "ssl-check-$(date +%s)" > public/.well-known/acme-challenge/ssl-check-test
if command -v curl >/dev/null 2>&1; then
    curl -sS -o /dev/null -w "HTTP kod: %{http_code}\n" "http://$DOMAIN/.well-known/acme-challenge/ssl-check-test" 2>&1 || echo "curl greška — domen možda nije dostupan sa ovog servera"
else
    echo "NEMA curl"
fi
rm -f public/.well-known/acme-challenge/ssl-check-test
echo

echo "--- 6) Certbot dry-run (simulacija obnove) ---"
if docker compose version >/dev/null 2>&1; then
    COMPOSE="docker compose"
elif docker-compose version >/dev/null 2>&1; then
    COMPOSE="docker-compose"
else
    COMPOSE=""
fi

if [ -n "$COMPOSE" ] && [ -f docker-compose.yaml ]; then
    mkdir -p "$LE"
    $COMPOSE --profile certbot run --rm certbot renew \
        --webroot --webroot-path=/var/www/html/public \
        --dry-run 2>&1 || echo "dry-run NIJE uspeo (vidi poruku iznad)"
else
    echo "Preskačem dry-run — nema docker compose u projektu"
fi
echo

echo "============================================"
echo " Kraj dijagnostike"
echo " Ako si na LOKALNOM WSL-u, ovo nije produkcija —"
echo " uloguj se SSH na server gde radi structuraportal.com"
echo "============================================"
