#!/usr/bin/env python3
"""Analyze legacy .xls situacija workbook (values + formula cells where xlrd exposes them)."""
from __future__ import annotations

import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent
XLS = ROOT / "1. VII privremena situacija 181-26_Structura Concept _Gosper_05.06.2026 (1).xls"
OUT = ROOT / "tmp_xls_analysis.txt"


def ensure_xlrd():
    try:
        import xlrd  # type: ignore

        if not hasattr(xlrd, "open_workbook"):
            raise ImportError("xlrd too new for .xls")
        return xlrd
    except ImportError:
        try:
            subprocess.check_call(
                [sys.executable, "-m", "pip", "install", "xlrd==1.2.0", "-q"]
            )
        except (subprocess.CalledProcessError, FileNotFoundError):
            print(
                "Nema modula xlrd ni pip.\n"
                "U WSL-u pokreni:\n"
                "  sudo apt install -y python3-pip\n"
                "  pip3 install 'xlrd==1.2.0'\n"
                "  python3 tmp_analyze_xls.py\n"
                "Ili: bash analyze_situacija_xls.sh",
                file=sys.stderr,
            )
            raise SystemExit(1) from None
        import xlrd  # type: ignore

        return xlrd


def col_name(c: int) -> str:
    name = ""
    n = c + 1
    while n:
        n, r = divmod(n - 1, 26)
        name = chr(65 + r) + name
    return name


def cell_repr(cell, xlrd) -> str:
    if cell.ctype == xlrd.XL_CELL_EMPTY:
        return ""
    if cell.ctype == xlrd.XL_CELL_FORMULA:
        try:
            f = xlrd.formula.decode_cell_formula(cell)
            return f"FORMULA:{f} => {cell.value!r}"
        except Exception:
            return f"FORMULA:? => {cell.value!r}"
    if cell.ctype == xlrd.XL_CELL_DATE:
        try:
            dt = xlrd.xldate_as_datetime(cell.value, 0)
            return json.dumps(dt.isoformat(), ensure_ascii=False)
        except Exception:
            pass
    return json.dumps(cell.value, ensure_ascii=False)


def main() -> int:
    if not XLS.is_file():
        print(f"Missing file: {XLS}", file=sys.stderr)
        return 1

    xlrd = ensure_xlrd()
    wb = xlrd.open_workbook(str(XLS), formatting_info=True)

    lines: list[str] = [
        f"FILE: {XLS.name}",
        f"SHEETS: {', '.join(wb.sheet_names())}",
    ]

    for name in wb.sheet_names():
        sh = wb.sheet_by_name(name)
        max_r = min(sh.nrows, 200)
        max_c = min(sh.ncols, 35)
        lines.append(f"\n=== SHEET: {name} ({sh.nrows} rows x {sh.ncols} cols) ===")
        for r in range(max_r):
            parts: list[str] = []
            for c in range(max_c):
                cell = sh.cell(r, c)
                text = cell_repr(cell, xlrd)
                if not text:
                    continue
                parts.append(f"{col_name(c)}{r + 1}={text}")
            if parts:
                lines.append(f"R{r + 1}: " + " | ".join(parts))

    OUT.write_text("\n".join(lines), encoding="utf-8")
    print(f"Wrote {OUT} ({len(lines)} lines)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
