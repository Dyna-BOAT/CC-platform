#!/usr/bin/env bash
set -u
echo "=== LOCAL ==="
curl -sS -m 5 http://127.0.0.1:8000/health || echo LOCAL_DOWN
echo
echo "=== LAN ==="
curl -sS -m 5 http://192.168.100.27:8000/health || echo LAN_DOWN
echo
echo "=== CF ==="
CF_URL="https://imaging-mpg-expectations-borough.trycloudflare.com/health"
curl -sS -m 15 "$CF_URL" || echo CF_DOWN
echo
echo "=== HOST ==="
hostname -I
echo "=== LISTEN ==="
ss -tlnp 2>/dev/null | grep -E '8000|8092|11434' || true
echo "=== TUNNEL PROCS ==="
pgrep -af 'ssh.*8000|cloudflared|whisper' 2>/dev/null | head -30 || true
echo "=== DOCKER ==="
docker ps --format '{{.Names}}\t{{.Ports}}' 2>/dev/null | head -30 || echo DOCKER_UNAVAILABLE
echo "=== SSH TO PROD ==="
pgrep -af '178.105.149.180' 2>/dev/null | head -20 || true
echo DONE
