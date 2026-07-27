# Predmer — smernice za parsiranje Excel-a i AI obogaćivanje

Ovaj dokument je **izvor istine za ljude i agente** (Ollama danas, drugi LLM sutra).  
Deterministička pravila su u PHP kodu; ovde su opisana ponašanja, primeri i politike.

## Arhitektura (tri sloja)

```
Excel (Drive)
    → PredmerExcelReader        (kolone: poz, opis, JM, količina)
    → PredmerRowNormalizer      (tip reda, šifra, filtriranje header echa)
    → PredmerRowMerger          (spajanje nastavaka, podnaslovi)  ← OBAVEZNO pre sorta
    → PredmerRowSorter          (prvo sheet, pa šifra)
    → PredmerQuantityResolver   (količina iz ukupno/cena)
    → PredmerAiEnrichmentAgent  (napomena, faza, kategorije) — opciono
    → PredmerDinamikaMatcher    (match na postojeću dinamiku)
    → UI potvrda → PredmerDinamikaProposalService → draft dinamika
```

| Sloj | Gde živi | Menja se pri promeni agenta? |
|------|----------|------------------------------|
| Parsiranje (1–4) | `app/Services/Predmer/*.php` | **Ne** — uvek isti kod |
| AI prompt | `resources/ai/prompts/predmer-enrichment.md` | **Da** — čita ga svaki agent |
| Playbook primeri | `resources/ai/predmer-playbook/*.md` | Retko; opciono i u Qdrant |
| Validacija AI | `PredmerAiEnrichmentValidator` | **Ne** |

## Mapiranje kolona Excel-a

Standardni predmer (Predmer i predračun):

| Kolona | Ključevi u parseru |
|--------|-------------------|
| Poz / R.br. | `poz`, `redni_broj`, `rb`, `br_poz` |
| Opis radova | `opis`, `opis_aktivnosti`, `naziv` |
| JM | `jm`, `jedinica_mere`, `jed. mere` |
| Količina | `kolicina`, `kol` |
| Jed. cena | `cena`, `jc` |
| Ukupno | `ukupno`, `vrednost`, `iznos` |

Ako header nije prepoznat, heuristika: poz → opis → JM → količina → cena → ukupno (pozicione kolone).

## Pravila spajanja redova (`PredmerRowMerger`)

### 1. Sortiranje po sheet-u

**Nikad** ne sortirati globalno samo po šifri — pozicija `1` na sheet-u ENTERIJER nije ista kao `1` na KROV I FASADA.

Redosled sorta: `source_file` → `source_sheet` → šifra (`PredmerSifra`) → `source_row`.

### 2. Nastavci bez broja pozicije

Red bez `poz`/`šifre` koji sledi odmah posle stavke na istom sheet-u **spaja se** u prethodnu stavku ako opis izgleda kao nastavak:

- `dim 60x60 cm`, `dimenzija 20x20`
- `Boja RAL …`, `PANTONE …`
- `Ø20cm`, `fi 110`
- kratke spec linije (boja, dezen, mat/brillo)

Opis se spaja sa ` / `; količina i JM biraju se po prioritetu (v. dole).

### 3. Ista šifra u više redova (npr. 7.1)

Ako dva uzastopna reda imaju istu šifru `7.1`:

- spoji opise
- za količinu uzmi red sa **primarnom** JM (`kom`, `m2`, …), ne `kutija 1` ako postoji `kom 29`

Primer:

| Red | Šifra | Opis | JM | Kol |
|-----|-------|------|-----|-----|
| 1 | 7.1 | GRANITNA KERAMIKA ARGENTA BASALTO 60x60 | kutija | 1 |
| 2 | 7.1 | dim 60x60 cm | kom | 29 |

→ **Jedna stavka**: opis oba reda, **29 kom**.

### 4. Podnaslovi (grupa, ne stavka)

Ceo broj + opis koji se završava sa `:` + količina 0/null → `row_type = grupa`:

- `7` — Nabavka i predaja rezervnih keramičkih pločica:
- `10` — REVIZIONI OTVORI NA MONOLITNIM SPUŠTENIM PLAFONIMA:

Deca `7.1`, `7.2`, `10.1` ostaju stavke.

### 5. Prioritet jedinica mere (pri spajanju)

Od višeg ka nižem: `kom`, `m2`, `m'`, `kg`, `paušalno`, `komplet`, `kutija`.

### 6. Šta ignorisati

- red čiji je JM literalno `JM` / `j.m.` (echo headera)
- sirovi nastavci bez prethodne stavke (orphan `dim…`) — odbaci
- REKAPITULACIJA, UKUPNO, SUMA bez količine

## Sheet → grupa radova

Na formi „Priprema predmera” svaki Excel sheet mapira se na `grupa_radovas.id`.  
Ako nema mape (`id —`), stavke nemaju kategoriju u dinamici — **uvek izabrati grupu** za sheet ENTERIJER, KROV, itd.

Automatski predlog: ime sheet-a ≈ naziv grupe u šifarniku.

## AI obogaćivanje (agent)

Konfiguracija: `config/predmer.php`, env `PREDMER_AI_AGENT`, `PREDMER_AI_ENABLED`.

Agent popunjava po stavci:

| Polje | Pravilo |
|-------|---------|
| `tip_angazovanja` | `rad` / `materijal` / `radimaterijal` |
| `faza_podugovaranja` | kratko, **bez zareza** (npr. `Faza 1`) |
| `napomena_dodatak` | ostatak napomene |
| `napomene` (dinamika) | `{faza}, {dodatak}` — prvi segment pre zareza = faza u planu podugovaranja |
| `grupa/vrsta/pozicija_id` | samo ID iz kataloga; inače null |
| `predlog_nova_kategorija` | informativno u UI; **ne kreira** automatski šifarnik |

Prompt: `resources/ai/prompts/predmer-enrichment.md`  
Playbook: `resources/ai/predmer-playbook/` (lokalno) + opciono Qdrant kolekcija `predmer_playbook`.

### Zamena agenta

1. Nova klasa implementira `PredmerAiEnrichmentAgent`
2. Učitava isti prompt fajl (`PredmerAiPromptLoader`)
3. Opciono playbook kontekst (`PredmerPlaybookContext`)
4. Isti `PredmerAiEnrichmentValidator` na izlazu
5. Binding u `AppServiceProvider` / `PREDMER_AI_AGENT`

## Qdrant kolekcija `predmer_playbook`

**Namena:** primeri layout-a, edge case-ovi, mapiranja po tipu objekta — **ne** zamena za merger/normalizer.

| Polje | Vrednost |
|-------|----------|
| `collection_key` | `predmer_playbook` |
| `source` | `predmer_playbook` |
| `project_id` | `null` (globalno) ili po projektu |

### Sinhronizacija playbook-a u `ai_documents`

```bash
php artisan predmer:sync-playbook
php artisan ai:index-documents --source=predmer_playbook --sync
```

Markdown fajlovi u `resources/ai/predmer-playbook/` postaju dokumenti za indeksiranje.

### Kada uključiti RAG u agentu

`PREDMER_PLAYBOOK_RAG=true` — agent dohvata chunk-ove iz Qdrant pre batch poziva (buduća faza; lokalni fajlovi rade i bez Qdrant).

## Ključni fajlovi u kodu

| Fajl | Uloga |
|------|--------|
| `PredmerExcelReader.php` | Čitanje xlsx, mapa kolona |
| `PredmerRowNormalizer.php` | Normalizacija jednog reda |
| `PredmerRowMerger.php` | Spajanje nastavaka |
| `PredmerRowSorter.php` | Sort po sheet + šifra |
| `PredmerAiEnrichmentValidator.php` | Validacija JSON od agenta |
| `OllamaPredmerAiEnrichmentAgent.php` | Trenutni LLM agent |
| `PredmerDinamikaProposalService.php` | Upis u dinamiku |

## Testovi

```bash
php artisan test --filter=PredmerRowMerger
php artisan test --filter=PredmerAiEnrichmentValidator
```

## Changelog

- **2026-07** — PredmerRowMerger, sort po sheet-u, AI agent + playbook struktura
