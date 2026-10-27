#!/usr/bin/env bash
# Build a Loopia upload zip (excludes node_modules, .git, tests, local junk).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/../collision-clean-loopia.zip}"
cd "$ROOT"

if [[ ! -d vendor ]]; then
  echo "vendor/ missing — run: composer install --no-dev --optimize-autoloader"
  exit 1
fi
if [[ ! -d public/build ]]; then
  echo "public/build missing — run: npm ci && npm run build"
  exit 1
fi

rm -f "$OUT"
zip -r "$OUT" . \
  -x "./.git/*" \
  -x "./node_modules/*" \
  -x "./.lh/*" \
  -x "./.cursor/*" \
  -x "./tests/*" \
  -x "./storage/logs/*" \
  -x "./storage/framework/cache/data/*" \
  -x "./storage/framework/sessions/*" \
  -x "./storage/framework/views/*" \
  -x "./storage/app/predmer_local/*" \
  -x "./.env" \
  -x "./.env.*" \
  -x "./docker/*" \
  -x "*.xls" \
  -x "*.xlsx" \
  -x "*Zone.Identifier" \
  -x "./NUL" \
  -x "./docs/outreach-contacted.csv"

# Bundle production env template + root htaccess under known names inside zip
# (caller copies .env.production.example → .env on server and sets secrets)

echo "Wrote $OUT"
ls -lh "$OUT"
