# Spec: Qdrant vs link u upitu vs prompt (tender + realizacija)

**Svrha:** implementaciona specifikacija za AI coding agenta (npr. Grok).  
**Repo:** Structura Portal / collision (Laravel 12, MySQL, Qdrant `scp_*`, Google Drive).  
**Datum:** 24.11.2026.  
**Status:** radna specifikacija za kod — ne menja poslovne odluke bez human review.

---

## 0. Neizmenljiva pravila (mora poštovati kod)

1. **MySQL = source of truth** (projekti, tenderi, BOQ redovi, cene, statusi, nalazi, checklist).
2. **Drive/storage = originalni fajl** (PDF/XLSX/DOCX…).
3. **Qdrant = semantički indeks chunk-ova** + pointeri (`project_id` / `tender_id` / `document_id` / `drive_path` / `page` / `analiza_id`).
4. **Prompt = top-N chunk + kratak extract + MySQL činjenice** — nikad ceo dokument i nikad sirovi binarni fajl.
5. **Link u upitu** = izbor izvora (path/sheet/tip), ne sadržaj koji model “čita” preko URL-a.
6. Model **ne sme** izmišljati količine/cene; matematika i poređenja brojeva ostaju u PHP-u.
7. Svaki LLM poziv mora imati **ContextManifest** (lista source_id, hash konteksta, excluded_sources).

Postojeći kod na koji se oslanjati:

- `config/ai.php` — kolekcije, chunking, drive_ingest
- `app/Services/Tender/TenderDokumentacijaQdrantIndexer.php` → `scp_tenders`
- `app/Services/Tender/TenderDokumentacijaContextAnalyzer.php` — extract → Qdrant → group/project prompt
- `app/Services/AI/Chat/TenderRagRetriever.php`
- `app/Services/AI/Chat/ProjectRagRetriever.php`
- `app/Services/AI/Drive/DriveDocumentClassifier.php`
- `app/Services/AI/Drive/DriveDocumentTextIngestService.php`
- `docs/AI_PROMPT_STRATEGY.md`
- `docs/AI_CONSTRUCTION_DOCUMENT_INTELLIGENCE_PLAN.md`

---

## 1. Tri kanala (šta radi šta)

| Kanal | Šta se čuva / šalje | Kada | Primer |
|---|---|---|---|
| **A. Link u upitu** | `drive_path` (+ `name`, `extension`, `sheets[]`) | Korisnik bira šta ulazi u analizu | `Tenderi/Naziv/…/predmer.xlsx` sheet `AR` |
| **B. Qdrant** | chunk text + metadata | Posle extract/OCR/ingest | `scp_tenders` point sa `tender_id`, `analiza_id` |
| **C. Prompt** | excerpt ≤N znakova + top RAG hits + MySQL redovi | LLM call | group context ≤10k, project ≤12k |

### Obavezna metadata na Qdrant point payload

```text
project_id?          # null dok je samo tender
tender_id?
analiza_id?          # za tender_analiza source
document_id          # ai_documents.id
document_type
collection_key
source               # tender_analiza | drive | mysql_snapshot | site_vision | …
title
drive_path?
page? / sheet?
revision?
discipline?
checksum / content_hash
text                 # chunk
```

### Obavezna polja linka u `selected_sources` (tender analiza)

```json
{
  "path": "Tenderi/Ime/…/fajl.pdf",
  "name": "fajl.pdf",
  "extension": "pdf",
  "sheets": ["AR", "GZ"],
  "document_role": "predmer_investitora"
}
```

`document_role` je novo polje koje treba dodati (vidi §6).

---

## 2. Qdrant kolekcije (postojeće, prefix `scp_`)

| key | full name | Sadržaj | Scope filter |
|---|---|---|---|
| `tenders` | `scp_tenders` | Tenderska dokumentacija iz Analiza dokumentacije | `tender_id`, opciono `analiza_id`, `source=tender_analiza` |
| `contracts` | `scp_contracts` | Ugovori investitor/podizvođač + aneksi | `project_id` |
| `documents` | `scp_documents` | Dinamika/PU/nabavka snapshot + drive project docs | `project_id` |
| `meetings` | `scp_meetings` | Mail komunikacija + zapisnici | `project_id` |
| `site_reports` | `scp_site_reports` | AI opisi foto / gradilišni izveštaji | `project_id` |
| `risks` | `scp_risks` | Risk signali | `project_id` |
| `drawings` | `scp_drawings` | Tekstualni opis crteža / TU (ne binary) | `project_id` / `tender_id` |
| `legal` | `scp_legal` | Globalni zakoni | bez project filtera |
| `normativi` | `scp_normativi` | Globalni normativi | bez project filtera |
| `predmer_playbook` | `scp_predmer_playbook` | Smernice parsiranja Excel predmera | global |
| `web` | `scp_web` | Kurirani URL izvori | global / whitelist |

Chunking default: `AI_CHUNK_SIZE=600`, `AI_CHUNK_OVERLAP=100`.

---

## 3. Mapa dokumenata — TENDERSKI PROCES

### 3.1 Gde živi fajl

Tender Drive root: `Tenderi/{tender.name}/…`  
(ili projekat posle konverzije: `1.0 Administracija/1.01 Tender/…`)

### 3.2 Tabela: tip → link / Qdrant / prompt

Legenda:
- **LINK** = bira se u upitu analize (`selected_sources`)
- **QDRANT** = indeksira se u navedenu kolekciju
- **PROMPT** = kako ulazi u LLM
- **MYSQL** = strukturisani podaci (ne Qdrant kao istina)

| # | Tip dokumenta | Tipičan folder / ime | LINK u upitu? | Qdrant kolekcija | `document_type` | U prompt tender analize | Napomena |
|---|---|---|---|---|---|---|---|
| T1 | Predmer / predračun investitora | `…/Predmer*.xlsx` | **DA** (obavezno + sheets) | `tenders` | `tender_predmer` | max 5k extract + RAG top-8; **redovi/količine iz PHP parsera** | Brojevi se ne poveravaju LLM-u |
| T2 | Tehnički opis / opšti uslovi | `…/*tehnički*`, `*opis*` | **DA** | `tenders` | `tender_tehnicki_opis` | excerpt + RAG | Osnova za neslaganja sa predmerom |
| T3 | Poziv / JU / uputstvo za ponuđače | `…/poziv*`, `*javna nabavka*` | **DA** | `tenders` | `tender_dokumentacija` | excerpt + RAG (rokovi, garancije, kvalifikacije) | Checklist AI predlozi |
| T4 | Projektna dokumentacija (PDF elaborati) | tender docs PDF | **DA** (selektivno) | `tenders` (+ kasnije `drawings` ako ima sheet index) | `tender_pdf` | excerpt ≤5k; ne ceo PDF | Veliki PDF: samo relevantni sheet/page preko RAG |
| T5 | Crteži (DWG/PDF skice) | `*crtež*`, `*drawing*` | **DA** samo ako ima tekst/OCR | `tenders` ili `drawings` | `tender_drawing` | samo OCR/tekst excerpt; UI link za čoveka | Binary ne ide u Qdrant |
| T6 | Reference / kvalifikacije | PDF/DOCX | **DA** opciono | `tenders` | `tender_dokumentacija` | kratak extract | |
| T7 | Ulazne ponude kooperanata | `1.10.2 Ulazne ponude` / Analiza ponuda | **DA** za poređenje ponuda | `tenders` (ili samo MySQL grid) | `tender_predmer` / offer | **Poređenje ponuda = PHP grid**; LLM samo za tekstualne napomene | Cene u `offer_comparison_*` tabelama |
| T8 | Naša izlazna ponuda | Analiza ponuda / draft | NE kao RAG izvor za “šta traži investitor” | — | — | MYSQL draft | Ne mešati sa investitorskim predmerom |
| T9 | Interni AI nalazi / checklist | MySQL `tender_dokumentacija_analiza*` | NE | NE (opciono kasnije summary u `tenders`) | — | validated findings u rollup promptu | Source of truth = MySQL |

### 3.3 Tok tender analize (mora ostati / proširiti)

```text
UI bira LINK-ove (path + sheets + document_role)
  → TenderDokumentacijaAnaliza.selected_sources
  → Job: download → extract → (opciono OCR)
  → TenderDokumentacijaQdrantIndexer → scp_tenders
  → PHP position comparison (predmer sheetovi)
  → Prolaz A: po work_group → Ollama (extract≤10k + RAG≤5k)
  → Prolaz B: project rollup (sažeci grupa + RAG)
  → Findings + checklist → MySQL
```

### 3.4 Token budžeti (trenutno u kodu — zadržati kao default)

| Stage | Limit |
|---|---|
| Extract po dokumentu za AI | 5_000 chars |
| Excerpt u `selected_sources` | 2_500 chars |
| Group context | 10_000 chars |
| Project context | 12_000 chars |
| RAG context u group | 5_000 chars |
| RAG hits | 8 (group) / 12 (retriever default) |

### 3.5 Šta NICAD ne ide u tender prompt kao full text

- Ceo predmer sa 200+ pozicija
- Svi sheetovi odjednom bez work_group podele
- Binary crteži / IFC / foto
- Komercijalne cene svih ponuda kao jedan blob (koristi grid/MySQL)

---

## 4. Mapa dokumenata — REALIZACIJA PROJEKTA

### 4.1 Drive ingest roots (postojeće)

Iz `config/ai.php` → `drive_ingest.roots`:

- `1.0 Administracija`
- `3.0 Projektovanje`
- `4.0 Izvođenje` / `4.0 Izvodjenje`

**Exclude (ne ingest):** Fotodokumentacija, 3D modeli, folderi crteža (`/Crteži/`, `360 Izvođenje - Crteži`).

Classifier (`DriveDocumentClassifier`):

- putanja sa Ugovor/Ugovori/1.04/1.03 → `contracts`
- Izveštavanje / 4.08 → `site_reports`
- Projektovanje → `documents` (`project_doc`)
- ostalo → `documents` (`drive_document`)

### 4.2 Tabela: tip → Qdrant / MySQL / prompt realizacije

| # | Tip | Folder / izvor | Qdrant? | MySQL istina? | Ulazi u prompt asistenta/RAG? | Kako |
|---|---|---|---|---|---|---|
| R1 | Ugovor investitor | `1.02` / `1.04` | **DA** `contracts` | da (meta) | **DA** intent `contract_payment`, `project_drive` | chunk uslova plaćanja, rokovi, penali |
| R2 | Ugovor podizvođač + aneks | `1.04/Podizvođači` | **DA** `contracts` | da | **DA** | isto |
| R3 | Dozvole / saglasnosti | `1.03` | DA `contracts` ili `documents` | meta | DA po potrebi | kratki excerpt |
| R4 | Plan ugovaranja | portal modul | snapshot u `documents` | **DA** tabele PU | **DA** deterministički builder + RAG | LLM ne menja PU bez approve |
| R5 | Plan nabavke | portal modul | snapshot `documents` | **DA** | **DA** | |
| R6 | Dinamika / Gantt | portal modul | snapshot `documents` | **DA** | **DA** tip `dinamika` | verzije + audit u MySQL |
| R7 | Predmer/BOQ odobren | predmer moduli | opciono summary | **DA** stavke | brojke iz MySQL; RAG samo za opis | |
| R8 | Odobrene ponude kooperanata | `lista_ponudas` finalna | NE kao full | **DA** | `OdobrenePonudeSearchService` (deterministički) | |
| R9 | Mail komunikacija | comm moduli | **DA** `meetings` | da | **DA** intent `comm_mail` | |
| R10 | Zapisnici sastanaka | eSastanak / upload | **DA** `meetings` | da | **DA** | |
| R11 | Nedeljni / mesečni izveštaj | izveštaji | `site_reports` ili `documents` | da | **DA** | |
| R12 | Foto dnevnik / građevinska knjiga | ReportPhoto | **DA** `site_reports` (AI opis) | da | **DA** opis; UI link na sliku | fajl slike NIJE u prompt |
| R13 | Rizici | RiskAgent / risk_events | **DA** `risks` | **DA** | **DA** intent `risk` | |
| R14 | Projektovanje elaborati | `3.0 Projektovanje` | **DA** `documents` | meta | **DA** dokumentaciona pitanja | |
| R15 | Crteži binary | Crteži folderi | **NE** (exclude) | path meta | samo link u UI odgovoru | |
| R16 | Normativi | global upload | **DA** `normativi` | OCR pages MySQL | **DA** intent `normativi` | bez project_id filtera |
| R17 | Zakoni | legal ingest | **DA** `legal` | — | samo legal intent | ne mešati sa project docs |
| R18 | Tenderski nalazi (preneti) | iz tender analize | opciono copy summary | **DA** findings | **DA** kao validated context | ne raw tender PDF ponovo |
| R19 | Situacije / obračuni | `4.0 Situacije` | po potrebi `documents` | finansije MySQL | oprezno (permissions) | |
| R20 | Drive link u odgovoru | — | — | path + `web_view_link` | **za čoveka**, ne kao jedini LLM input | Asistent: dodati web_view_link u indeks |

### 4.3 Intent → kolekcije (postojeće `ProjectRagRetriever`)

| Intent | Preferred collections |
|---|---|
| `project_drive` | contracts, documents, site_reports |
| `contract_payment` | contracts, documents |
| `dinamika` | documents |
| `nabavka` | documents |
| `comm_mail` | meetings |
| `tender` | tenders |
| `risk` | risks, documents, contracts, legal, meetings |
| `normativi` | normativi |
| `legal` | legal, web, contracts |
| `weather` | web |

Kod mora poštovati: za pitanja o dokumentima projekta **ne citirati** `scp_legal` kao odgovor o project fajlovima.

---

## 5. Šta se šalje kao LINK (sažetak za UI)

### Tender — “Upit za analizu dokumentacije”

Korisnik šalje samo reference:

1. Predmer investitora (XLSX + izabrani sheetovi) — obavezno ako postoji  
2. Tehnički opis / opšti uslovi  
3. Poziv / JU  
4. Ostali PDF/DOCX po izboru (reference, elaborati)  
5. Opciono: dokumenti za poređenje pozicija (drugi predmer/revizija)

**Ne šalje se u link-upit:** ceo folder fotodokumentacije, 3D modeli, neoznačeni svi sheetovi Excel-a.

### Realizacija — chat / agenti

Korisnik **ne uploaduje** fajl u svaki prompt. Sistem:

1. MySQL kontekst (dinamika, PU, ugovori meta) — deterministički  
2. Qdrant retrieval po intent-u  
3. U odgovoru može vratiti **Drive link** (`web_view_link` / path) za otvaranje originala

---

## 6. Implementacioni zadaci za Grok (redosled)

### Faza A — Document role registry (tender)

1. Dodati enum/mapu `document_role` u `selected_sources`:
   - `predmer_investitora`
   - `tehnicki_opis`
   - `poziv_ju`
   - `kvalifikacije`
   - `projekat_elaborat`
   - `crtez_tekst`
   - `ostalo`
2. UI: pri izboru fajla predložiti role (heuristika iz imena kao u `guessDocumentType`).
3. Prompt builder: grupisati extract po `document_role` + `work_group`.

### Faza B — ContextManifest

1. Pre svakog Ollama poziva u `TenderDokumentacijaContextAnalyzer` i `ProjectAssistantChatService` upisati manifest (JSON) u storage/DB:
   - analysis_run_id / chat_id
   - sources[] sa source_id, chars_in_prompt, retrieval_score
   - context_hash
   - excluded_sources[]
2. Ne čuvati ceo raw dokument u manifestu — samo reference + excerpt hash.

### Faza C — Jasnije routing pravilo “link vs embed”

1. Servis `SourceRoutingPolicy`:
   ```text
   decide(path, mime, role, phase) →
     { store_original: drive,
       index_qdrant: bool + collection_key,
       mysql_structured: bool + parser,
       prompt_mode: none|excerpt|rag_only|mysql_rows,
       ui_link: bool }
   ```
2. Unit testovi po tabelama §3.2 i §4.2.

### Faza D — Realizacija: prenos tender konteksta

1. Pri konverziji tender → projekat:
   - sačuvati `tender_id` na project
   - ne re-ingestovati sve tender PDF-ove odmah
   - preneti **validated findings** + checklist u project-scoped MySQL
   - opciono: re-tag Qdrant points sa `project_id` (isti chunk, novi filter)
2. Project RAG: intent koji pita “šta je bilo sporno na tenderu” → MySQL findings prvo, pa `scp_tenders` filter `tender_id`.

### Faza E — Veliki predmer (200+ pozicija)

1. Qdrant: chunk po grupi/poziciji (ne ceo sheet kao 1 chunk ako je >N redova).
2. Prompt: samo relevantne pozicije (RAG ili PHP filter po work_group).
3. Grid poređenja ponuda: ostaje PHP/MySQL (`OfferComparison*`) — van LLM path-a.
4. UI otvaranje grida: lazy load / virtual scroll (odvojeno od Qdrant spec-a).

### Faza F — Asistent Drive link

1. U `ProjectDriveDocumentIndexService` dodati `web_view_link`.
2. Answer builder: citiraj path + link; sadržaj i dalje iz Qdrant/MySQL.

---

## 7. Pseudokod policy (za direktnu implementaciju)

```php
function routeSource(string $phase, array $source): array
{
    $role = $source['document_role'] ?? guessRole($source);
    $ext  = strtolower($source['extension'] ?? '');

    // Binary / media — samo link
    if (in_array($ext, ['dwg', 'dxf', 'ifc', 'jpg', 'jpeg', 'png', 'zip'], true)) {
        return [
            'index_qdrant' => false,
            'prompt_mode' => 'none',
            'ui_link' => true,
            'mysql_structured' => false,
        ];
    }

    if ($phase === 'tender') {
        return [
            'index_qdrant' => true,
            'collection_key' => 'tenders',
            'prompt_mode' => $role === 'predmer_investitora'
                ? 'mysql_rows+rag'   // brojke PHP, tekst RAG
                : 'excerpt+rag',
            'ui_link' => true,
            'mysql_structured' => in_array($role, ['predmer_investitora'], true),
        ];
    }

    // realization / drive ingest
    $classified = app(DriveDocumentClassifier::class)->classify($source['path']);
    return [
        'index_qdrant' => true,
        'collection_key' => $classified['collection_key'],
        'prompt_mode' => 'rag_only',
        'ui_link' => true,
        'mysql_structured' => false,
    ];
}
```

Portal moduli (dinamika, PU, nabavka, ugovori meta) **uvek**:

```text
mysql_structured = true
prompt_mode = mysql_first + optional rag
index_qdrant = snapshot text (postojeći sync), ne zamenjuje MySQL
```

---

## 8. Acceptance criteria (za PR)

- [ ] Tender analiza: u upitu su samo path/sheet/role; posle job-a svaki uspešan izvor ima `qdrant_ok` ili jasan `qdrant_error`.
- [ ] Nijedan LLM poziv ne dobija > budžeta iz §3.4 bez eksplicitnog `[… skraćeno …]` markera.
- [ ] Predmer 200+ pozicija: PHP poređenje radi bez slanja svih redova u LLM.
- [ ] Project assistant: ugovor/plaćanje koristi `scp_contracts`; ne odgovara iz `scp_legal` kao da je ugovor projekta.
- [ ] Foto: u Qdrant samo AI opis; u UI link/thumbnail na fajl.
- [ ] Crteži folderi ostaju exclude iz drive ingest.
- [ ] Svaki LLM call ima sačuvan context hash / manifest.
- [ ] Konverzija tender→projekat ne duplira nepotrebno cele PDF-ove u prompt path; findings su dostupni.

---

## 9. Šta NIJE u ovom zadatku

- Redesign Offer Comparison grid UI/perf (odvojen ticket; lazy scroll).
- Promena poslovnih pravila odobravanja ponuda.
- Cloud LLM — ostaje Ollama/lokalni stack osim ako `.env` već kaže drugačije.
- Indeksiranje isključenih foto/3D/crtež foldera.

---

## 10. Copy-paste prompt za Grok

```text
Implementiraj SourceRoutingPolicy i proširenja prema docs/QDRANT_VS_LINK_VS_PROMPT_SPEC.md
u Laravel repo Structura Portal (collision).

Poštuj:
- MySQL = truth, Qdrant = retrieval, prompt = excerpt/RAG/MySQL rows
- postojeće servise TenderDokumentacija* i ProjectRagRetriever ne razbijaj; proširi
- dodaj document_role u selected_sources + ContextManifest na LLM pozive
- unit testovi za routeSource() po tabelama §3.2 i §4.2
- ne indeksiraj binary crteže/foto u Qdrant
- predmer brojke ostaju u PHP parserima

Prvo napravi plan fajlova koje menjaš, pa implementiraj Fazu A → B → C.
Faze D–F po dogovoru ako stigne.
```
