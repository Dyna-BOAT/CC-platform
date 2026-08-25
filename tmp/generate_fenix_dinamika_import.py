#!/usr/bin/env python3
"""Generate Fenix dinamika import CSV from MS Project TSV using predmer WBS prefixes."""
from __future__ import annotations

import csv
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
TSV = ROOT / "tmp" / "fenix_ms_project_paste.tsv"
OUT = ROOT / "storage" / "app" / "dinamika" / "fenix_dinamika_import.csv"
MAP = ROOT / "storage" / "app" / "dinamika" / "fenix_dinamika_import_MAPIRANJE.txt"

HEADERS = [
    "sifra_ugovaranja",
    "wbs_kod",
    "sifra",
    "pozicija_predmera",
    "opis_aktivnosti",
    "kolicina",
    "jedinica_mere",
    "trajanje",
    "planirani_pocetak",
    "planirani_kraj",
    "prethodnici",
    "naslednici",
    "datum_ugovaranja",
    "realni_pocetak",
    "realni_kraj",
    "cena",
    "napomene",
    "lokacija_na_objektu_opis",
    "lokacija_na_objektu_slika",
    "lokacija_pin_x",
    "lokacija_pin_y",
]


def parse_ms_date(value: str | None) -> str | None:
    if value is None:
        return None
    value = value.strip()
    if not value or value == "?":
        return None
    m = re.match(r"(?:[A-Za-z]{3}\s+)?(\d{1,2})/(\d{1,2})/(\d{2,4})", value)
    if m:
        d, mo, y = int(m.group(1)), int(m.group(2)), int(m.group(3))
        if y < 100:
            y += 2000
        if mo > 12 and d <= 12:
            d, mo = mo, d
        return f"{d}.{mo}.{y:04d}"
    m = re.match(r"^(\d{4})-(\d{2})-(\d{2})$", value)
    if m:
        return f"{int(m.group(3))}.{int(m.group(2))}.{int(m.group(1)):04d}"
    m = re.match(r"^(\d{1,2})\.(\d{1,2})\.(\d{4})$", value)
    if m:
        return f"{int(m.group(1))}.{int(m.group(2))}.{int(m.group(3)):04d}"
    return None


def extract_wbs(name: str) -> str:
    name = name.strip()
    m = re.match(r"^(\d+(?:\.\d+)*)\s*[-–—]", name)
    if m:
        return m.group(1)
    m = re.match(r"^(\d+(?:\.\d+)*)\s+\S", name)
    if m:
        return m.group(1)
    return ""


def extract_faza(name: str) -> str:
    m = re.search(r"\((\d+)\s*,?\s*faza\)", name, re.I)
    return m.group(1) if m else ""


def task_label(name: str) -> str:
    name = name.strip()
    m = re.match(r"^(?:\d+(?:\.\d+)*)\s*[-–—]\s*(.+)$", name)
    if m:
        return m.group(1).strip()
    m = re.match(r"^(?:\d+(?:\.\d+)*)\s+(.+)$", name)
    if m:
        return m.group(1).strip()
    return name


def is_summary(name: str, pred: str, succ: str) -> bool:
    if pred or succ:
        return False
    if re.match(r"^(00-|01-|02-|03\.|04-|05-|06\.|07-|8-|PROIZVODNO|ZAVRŠETAK|ZAVRSETAK)", name):
        return True
    if re.search(r"(INSTALACIJE|SAOBRAĆAJNICE|SAOBRACAJNICE|GRAĐEVINSKI RADOVI|GRADEVINSKI RADOVI)\s*$", name):
        return True
    if re.match(r"^\d+(?:\.\d+)*-ZEMLJANI RADOVI\s*$", name):
        return True
    return False


def main() -> None:
    text = TSV.read_text(encoding="utf-8")
    lines = text.replace("\r\n", "\n").replace("\r", "\n").split("\n")
    rows: list[dict] = []
    last_wbs = ""
    row_num = 0
    stats: dict[str, int] = {}

    for line in lines:
        if not line.strip() or line.strip() == "...":
            continue
        parts = re.split(r"\t+", line)
        if len(parts) < 4:
            continue
        name = parts[0].strip()
        if not name or re.match(r"^task\s*name", name, re.I):
            continue
        duration = parts[1].strip()
        start = parse_ms_date(parts[2] if len(parts) > 2 else None)
        finish = parse_ms_date(parts[3] if len(parts) > 3 else None)
        pred = parts[4].strip() if len(parts) > 4 else ""
        succ = parts[5].strip() if len(parts) > 5 else ""
        if not start or not finish:
            continue

        row_num += 1
        wbs_from_name = extract_wbs(name)
        faza = extract_faza(name)
        label = task_label(name)

        if wbs_from_name:
            last_wbs = wbs_from_name
            sifra = wbs_from_name
            wbs_kod = wbs_from_name
            status = "predmer_wbs"
        elif faza and last_wbs:
            sifra = last_wbs
            wbs_kod = f"{last_wbs}-f{faza}"
            status = "predmer_faza"
        elif re.search(r"ZAVRŠETAK|ZAVRSETAK", name, re.I):
            sifra = "ZAV"
            wbs_kod = "ZAV"
            status = "milestone"
        elif last_wbs:
            sifra = last_wbs
            wbs_kod = last_wbs
            status = "predmer_inherit"
        else:
            sifra = "0"
            wbs_kod = "0"
            status = "root"

        summary = is_summary(name, pred, succ)
        if not summary and not pred and not succ and re.match(r"^8-", name):
            summary = True
        nivo = "summary" if summary else ("faza" if faza else "grupa_predmera")
        if not summary and pred and re.match(r"^8-", name):
            nivo = "stavka"

        nap = [
            f"kat:{label}",
            f"map:{status}",
            f"msp_id:{row_num}",
            f"nivo:{nivo}",
        ]
        if faza:
            nap.append(f"faza:{faza}")
        if wbs_from_name:
            nap.append(f"wbs_src:{wbs_from_name}")

        stats[status] = stats.get(status, 0) + 1
        rows.append(
            {
                "sifra_ugovaranja": sifra,
                "wbs_kod": wbs_kod,
                "sifra": sifra,
                "_status": status,
                "_label": label,
                "pozicija_predmera": "",
                "opis_aktivnosti": name,
                "kolicina": "",
                "jedinica_mere": "",
                "trajanje": duration,
                "planirani_pocetak": start,
                "planirani_kraj": finish,
                "prethodnici": pred,
                "naslednici": succ,
                "datum_ugovaranja": "",
                "realni_pocetak": "",
                "realni_kraj": "",
                "cena": "",
                "napomene": " | ".join(nap),
                "lokacija_na_objektu_opis": "FENIX BUS - Novi Sad",
                "lokacija_na_objektu_slika": "",
                "lokacija_pin_x": "",
                "lokacija_pin_y": "",
            }
        )

    OUT.parent.mkdir(parents=True, exist_ok=True)
    with OUT.open("w", encoding="utf-8-sig", newline="") as f:
        w = csv.DictWriter(f, fieldnames=HEADERS, delimiter=";", extrasaction="ignore", quoting=csv.QUOTE_MINIMAL)
        w.writeheader()
        for r in rows:
            w.writerow(r)

    report = [
        "Fenix / MS Project → Dinamika import — mapiranje (predmer WBS iz naziva)",
        "======================================================================",
        f"Ulaz:  {TSV.relative_to(ROOT)}",
        f"Izlaz: {OUT.relative_to(ROOT)}",
        "Generator: tmp/generate_fenix_dinamika_import.py",
        "Skript: scripts/prepare_ms_project_dinamika.php (isti algoritam)",
        f"Redova (bez headera): {len(rows)}",
        f"Statusi: {stats}",
        "",
        "PRAVILO: sifra = sifra_ugovaranja = prefiks iz Task name (predmer).",
        "wbs_kod = isti prefiks; faze bez prefiksa → wbs_kod=roditelj-fN, sifra=roditelj.",
        "NE inventarišu se katalog šifre (2.0.0, 19.1.1, …).",
        "Datumi: Wed 01/07/26 = DD/MM/YY → 1.7.2026",
        "",
        f"{'msp':<6} {'sifra':<10} {'wbs_kod':<10} {'status':<14} {'kategorija':<40} opis",
        "-" * 120,
    ]
    for i, r in enumerate(rows, 1):
        report.append(
            f"{i:<6} {r['sifra']:<10} {r['wbs_kod']:<10} {r['_status']:<14} {r['_label'][:40]:<40} {r['opis_aktivnosti'][:55]}"
        )
    report += [
        "",
        "SPOT-CHECK datuma (izvor → CSV):",
        "  Wed 01/07/26 → 1.7.2026   (00-MOBILIZACIJA start)",
        "  Fri 17/07/26 → 17.7.2026  (00-MOBILIZACIJA finish)",
        "  Tue 03/11/26 → 3.11.2026  (ZEMLJANI 2.faza finish)",
        "  Sat 27/02/27 → 27.2.2027  (root / ZAVRŠETAK)",
        "",
        "NAPOMENE:",
        "- Kolona sifra je obavezna za import.",
        "- Kreiraj kategorije u portalu sa predmer šiframa (1.1, 1.3, 3.1.1, …).",
        "- Pre importa izaberi project_id (FENIKSBUS).",
    ]
    MAP.write_text("\n".join(report) + "\n", encoding="utf-8")

    # Print spot-checks
    print(f"OK {len(rows)} rows -> {OUT}")
    print(f"MAP -> {MAP}")
    print("stats", stats)
    samples = [rows[0], rows[1], rows[4], rows[9], rows[34], rows[-1]]
    for r in samples:
        print(
            f"  sifra={r['sifra']:<8} wbs={r['wbs_kod']:<10} "
            f"{r['planirani_pocetak']}..{r['planirani_kraj']} | {r['opis_aktivnosti'][:50]}"
        )


if __name__ == "__main__":
    main()
