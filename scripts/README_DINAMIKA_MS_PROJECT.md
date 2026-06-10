# Import dinamike iz MS Project izvoza

## Brzi put (preporučeno)

1. U **MS Project**: *File → Save As → CSV (Comma delimited)* ili kopiraj tabelu u Excel.
2. U Excelu pripremi kolone kao u portalu (vidi template: ruta *Dinamika → Preuzmi šablon*).
3. Datume upiši kao **d.m.gggg** (npr. `23.05.2026`), ne `Sat 5/23/26`.
4. Obavezno popuni kolonu **`sifra`** (npr. `1.1.0.` iz kataloga radova) — bez nje red se preskače.
5. U **Plan ugovaranja** učitaj fajl preko *Import dinamike* (`.csv` sa `;` razdvajačem ili `.xlsx`).

## Kolone koje portal očekuje

| Kolona | MS Project | Napomena |
|--------|------------|----------|
| `sifra_ugovaranja` | ID zadatka | opciono |
| `sifra` | — | **obavezno** za upis reda |
| `opis_aktivnosti` | Task Name | |
| `kolicina` | iz Resource Names `[55.6 m3]` | broj |
| `jedinica_mere` | iz Resource Names | m2, m3, kom, kg |
| `planirani_pocetak` | Start | → `23.05.2026` |
| `planirani_kraj` | Finish | → `13.08.2026` |
| `realni_pocetak` | (prazno ili Start radova) | |
| `realni_kraj` | | |
| `cena` | Cost | opciono |
| `napomene` | Predecessors, Duration | |

Alias koji import već prepoznaje: `start` / `finish` (engleski CSV iz MS Project-a).

## Automatska konverzija (copy-paste iz MS Project-a)

1. Kopiraj celu tabelu iz MS Project-a u `scripts/ms_project_raw.txt` (zameni postojeći sadržaj).
2. U WSL terminalu:

```bash
cd ~/collision
php scripts/prepare_ms_project_dinamika.php scripts/ms_project_raw.txt storage/app/dinamika_import_priprema.csv
```

3. Uvezi `storage/app/dinamika_import_priprema.csv` kroz Plan ugovaranja.

Skripta:
- parsira Start/Finish (`Sat 5/23/26` → `23.05.2026`)
- izvlači količinu iz `[55.6 m3]`
- generiše privremenu `sifra` oblika `9.1.1` (zameni pravim šiframa iz kataloga pre uparivanja sa planom)
- preskače redove bez validnih datuma (`?` u Start/Finish)

## Važno

- **Napl** na Gantt-u (PSIT) i **Ugovoreno po nedeljama** u modalu meseca su različiti izvori — import dinamike puni planirane datume (`planirani_pocetak` / `planirani_kraj`).
- Redovi sa `?` kao datum (npr. neki HVAC zadaci) moraju se popraviti u MS Project-u pre importa.
