#!/usr/bin/env bash
# Analiza Structura .xls situacije — instalira zavisnosti ako treba.
set -euo pipefail
cd "$(dirname "$0")"

XLS="1. VII privremena situacija 181-26_Structura Concept _Gosper_05.06.2026 (1).xls"

if [[ ! -f "$XLS" ]]; then
  echo "Nema fajla: $XLS"
  exit 1
fi

need_sudo=0

if ! php -m 2>/dev/null | grep -qi '^gd$'; then
  echo ">>> Nedostaje PHP ext-gd (potreban za PhpSpreadsheet)."
  echo "    Pokreni: sudo apt install -y php8.3-gd"
  need_sudo=1
fi

if [[ ! -f vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/IOFactory.php ]]; then
  echo ">>> PhpSpreadsheet nije u vendor/ — pokrećem composer update..."
  if php -m 2>/dev/null | grep -qi '^gd$'; then
    composer update phpoffice/phpspreadsheet maatwebsite/excel --no-interaction
  else
    composer update phpoffice/phpspreadsheet maatwebsite/excel --no-interaction --ignore-platform-req=ext-gd
  fi
fi

if [[ -f vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/IOFactory.php ]]; then
  echo ">>> PHP analiza (PhpSpreadsheet)..."
  php tmp_analyze_xls.php
  echo ">>> Gotovo: tmp_xls_analysis.txt"
  exit 0
fi

echo ">>> PhpSpreadsheet nije dostupan — Python (xlrd)..."

if ! command -v pip3 >/dev/null 2>&1; then
  echo "    Nedostaje pip3. Pokreni: sudo apt install -y python3-pip"
  need_sudo=1
fi

if [[ "$need_sudo" -eq 1 ]]; then
  echo ""
  echo "Jednokratno u WSL-u:"
  echo "  sudo apt install -y php8.3-gd python3-pip"
  echo "Zatim ponovo:"
  echo "  bash analyze_situacija_xls.sh"
  exit 1
fi

pip3 install -q 'xlrd==1.2.0'
python3 tmp_analyze_xls.py
echo ">>> Gotovo: tmp_xls_analysis.txt"
