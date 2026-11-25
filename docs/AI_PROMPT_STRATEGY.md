# AI Prompt Strategy

## Strategija promptova i čuvanja AI odgovora za Structura Portal

**Oblast:** AI Construction Document Intelligence  
**Status:** Radna tehnička specifikacija  
**Datum:** 24.11.2026.

## 1. Cilj

Prompt je ugovor između aplikacije i AI modela. On definiše ulogu modela, dozvoljene izvore, pravila zaključivanja, format odgovora, validaciju i podatke koji se čuvaju za audit.

Svaki AI rezultat mora biti reproducibilan, proverljiv, vezan za izvore, validiran i odvojen od konačne poslovne odluke.

## 2. Osnovni lifecycle

```text
Prompt template → Prompt version → Analysis stage → LLM call
→ Raw response → Parser/schema validation → Validated result
→ Human review → Approved business record
```

AI prvo pravi nalaz ili predlog. Tek nakon ljudskog odobrenja rezultat može postati rizik, RFI, stavka nabavke, ugovaranja ili dinamike.

## 3. Hijerarhija prompta

Svaki prompt ima šest slojeva:

```text
1. Globalna pravila sistema
2. Uloga AI agenta
3. Pravila konkretne analize
4. Projektni kontekst
5. Retrieved evidence
6. Output schema
```

Globalna pravila:

```text
Ne izmišljaj činjenice, količine, dimenzije, rokove ili specifikacije.
Koristi samo dostavljeni kontekst.
Navedi izvor za svaki konkretan nalaz.
Razlikuj činjenicu, potencijalni problem, rizik i preporuku.
Ne biraj samostalno između konfliktnih revizija.
Ako podaci nisu dovoljni, navedi šta nedostaje.
Ne menjaj poslovne module.
Ne predstavljaj predlog kao potvrđenu odluku.
```

## 4. Agent mapa

| Agent | Zadatak | Izvori |
|---|---|---|
| `CoverageAgent` | pokrivenost dokumentacije | registry, metadata |
| `DisciplineReviewAgent` | analiza jedne discipline | dokumenti discipline |
| `CoordinationAgent` | poređenje disciplina | cross-discipline sources |
| `BoqReviewAgent` | BOQ i scope | BOQ, specifikacije |
| `ConsolidationAgent` | spajanje nalaza | findings |
| `RiskAgent` | klasifikacija rizika | findings, MySQL |
| `RfiAgent` | RFI predlozi | confirmed findings |
| `ProcurementAgent` | predlog nabavke | findings, BOQ, schedule |
| `ExecutionPlanningAgent` | dependencies | schedule, findings |
| `FinalReportAgent` | završni izveštaj | approved results |

## 5. Prompt pipeline

```text
P0 Global policy
P1 Document inventory
P2 Coverage analysis
P3 Discipline review
P4 BOQ review
P5 Cross-discipline coordination
P6 Findings consolidation
P7 Risk classification
P8 RFI generation
P9 Subcontracting proposal
P10 Procurement proposal
P11 Execution proposal
P12 Final report
```

Planovi ugovaranja, nabavke i dinamike koriste samo coverage report, potvrđene nalaze, odobrene rizike, odobrene RFI odluke i MySQL poslovne podatke.

## 6. Standardni task prompt

Svaki prompt mora imati sekcije:

```text
# ROLE
# TASK
# SCOPE
# ALLOWED SOURCES
# ANALYSIS RULES
# PROHIBITED ASSUMPTIONS
# PRIORITIZATION
# OUTPUT SCHEMA
# VALIDATION RULES
# LIMITATIONS
```

Primer:

```text
# ROLE
Ti si senior construction coordination reviewer.

# TASK
Uporedi dostavljene izvore različitih disciplina.

# SCOPE
Analiziraj samo izvore navedene u input kontekstu.

# ANALYSIS RULES
Proveri kote, dimenzije, otvore, prodore, visine,
prostorne interfejse i uslove montaže.

# PROHIBITED ASSUMPTIONS
Ne pretpostavljaj da je najnoviji fajl važeći ako status
i revizija nisu potvrđeni.

# OUTPUT
Vrati isključivo JSON prema dostavljenoj schemi.
```

## 7. Output contract

Novi Construction AI agenti vraćaju validan JSON. Slobodan tekst može biti u poljima `description`, `summary` ili `recommendation`, ali ne sme biti jedini rezultat.

### Finding

```json
{
  "findings": [
    {
      "type": "discipline_conflict",
      "classification": "potential_discrepancy",
      "title": "Mogući konflikt prodora kroz AB zid",
      "description": "...",
      "severity": "high",
      "confidence": 82,
      "impact": {
        "cost": "medium",
        "time": "high",
        "quality": "medium",
        "safety": "low"
      },
      "sources": [
        {
          "document_id": 42,
          "revision": "Rev. 03",
          "page": 18,
          "drawing_number": "AR-203",
          "excerpt": "..."
        }
      ],
      "recommended_action": "Proveriti koordinaciju.",
      "requires_rfi": true,
      "requires_human_review": true
    }
  ],
  "limitations": [],
  "confidence": 0.82
}
```

### Proposal

```json
{
  "proposal_type": "procurement",
  "status": "suggested",
  "based_on_findings": [101, 104],
  "description": "...",
  "dependencies": [],
  "requires_human_approval": true
}
```

## 8. Validacija odgovora

```text
LLM response → JSON decode → Schema validation → Domain validation
→ Source validation → Duplicate detection → Database persistence
```

Pravila:

1. Ako JSON nije validan, izvršiti najviše jedan repair poziv.
2. Ako schema nije validna, stage je `failed` ili `awaiting_review`.
3. Nalaz bez source reference ne može biti `confirmed`.
4. Confidence mora biti u dozvoljenom opsegu.
5. Izvor van analysis scope-a odbija se.
6. Duplikat dobija poseban status i ne kreira novi poslovni zapis.

## 9. Prompt registry i verzionisanje

Prompt se ne menja direktno u produkciji. Svaka izmena dobija novu verziju.

### `ai_prompt_templates`

```text
id
key
name
description
active_version_id
```

Primeri ključeva su `construction.coverage`, `construction.coordination`, `construction.boq_review`, `construction.risk`, `construction.rfi`, `construction.procurement` i `construction.execution`.

### `ai_prompt_versions`

```text
id
prompt_template_id
version
system_prompt
output_schema
rules
model_preferences
temperature
max_tokens
status
created_by
created_at
```

Statusi su `draft`, `testing`, `active`, `deprecated` i `archived`. Za svaki poziv čuva se hash konačnog prompta.

## 10. Šta čuvamo za svaki AI poziv

Predlaže se tabela `ai_model_calls`:

```text
id
analysis_run_id
analysis_stage_id
provider
model
prompt_version_id
prompt_hash
request_hash
raw_request_path
raw_response_path
input_tokens
output_tokens
estimated_cost
status
error
started_at
finished_at
```

Ovo omogućava audit, praćenje cene, performanse, poređenje modela i debugging.

## 11. Četiri nivoa AI odgovora

### Nivo 1 — AI call metadata

Model, provider, prompt verzija, trajanje, tokeni, cena i status.

### Nivo 2 — Raw request i raw response

Čuva se šta je aplikacija poslala i šta je model vratio. Raw odgovor nije poslovna istina i čuva se u storage-u uz retention i access policy.

### Nivo 3 — Validated result

Iz raw odgovora nastaju `CoverageReport`, `Finding`, `FindingSource`, `RiskProposal`, `RfiSuggestion`, `ProcurementProposal`, `SubcontractingProposal` i `ExecutionProposal`.

### Nivo 4 — Approved business record

```text
RiskProposal        → RiskEvent
RfiSuggestion       → ProjectCommMailRfi
ProcurementProposal → PlanNabavka
ExecutionProposal   → DinamikaIzvodjenja
```

## 12. Source snapshot

Za svaku analizu čuvamo manifest izvora:

```text
analysis_run_id
analysis_stage_id
document_id
document_version_id
page_number
drawing_number
chunk_id
excerpt
relevance_score
```

Originalni dokument ostaje u registry/storage sistemu. AI tabele čuvaju referencu, excerpt i hash konteksta; ne kopiramo ceo dokument u svaki rezultat.

## 13. Lifecycle odgovora

```text
Finding:  detected → confirmed → in_progress → resolved
          detected → rejected / duplicate / accepted_risk

Risk:     AI output → RiskProposal → human review → RiskEvent

RFI:      suggested → reviewed → drafted → approved → sent → answered → closed

Plans:    AI proposal → user review → approved proposal → business record
```

## 14. Retention i bezbednost

### Trajno čuvati

- validirane nalaze;
- source references;
- korisničke odluke;
- odobrene proposal zapise;
- prompt verziju i hash;
- model i usage metadata;
- finalni izveštaj.

### Ograničeno ili u storage-u

- raw request;
- raw response;
- kompletan retrieval context;
- repair odgovore;
- velike intermediate rezultate.

Raw odgovor i komercijalni dokumenti moraju slediti postojeće project access dozvole.

## 15. Odnos prema postojećem kodu

Postojeći [`RiskAgent`](../app/Services/AI/Agents/RiskAgent.php) koristi `RISKS_JSON` marker, dok [predmer prompt](../resources/ai/prompts/predmer-enrichment.md) već koristi JSON-only pristup.

Za novi Construction AI modul uvodimo jedinstveni schema validation sloj. Marker pristup može privremeno ostati radi kompatibilnosti, ali novi agenti treba da vraćaju samo validan JSON prema registrovanoj schemi.

## 16. Minimalni implementacioni plan

### Sprint 1 — infrastruktura

- `ai_prompt_templates`;
- `ai_prompt_versions`;
- `ai_model_calls`;
- prompt loader i prompt hash;
- provider metadata;
- testovi aktivne verzije.

### Sprint 2 — validation layer

- JSON decoder;
- schema validator;
- repair policy;
- source validator;
- domain validator;
- error statusi.

### Sprint 3 — Construction AI integracija

- povezivanje sa `AnalysisRun` i `AnalysisStage`;
- raw i validated persistence;
- `Finding` i `FindingSource` persistence.

### Sprint 4 — Human review

- pregled nalaza;
- potvrda/odbijanje;
- komentari i audit odluke;
- kreiranje proposal zapisa.

## 17. Konačna preporuka

Za svaki finalni AI rezultat mora biti moguće odgovoriti:

1. Šta je AI dobio?
2. Koje izvore je koristio?
3. Koji prompt i verziju je koristio?
4. Koji model i provider je korišćen?
5. Šta je model vratio?
6. Šta je parser validirao?
7. Šta je korisnik prihvatio ili odbio?
8. Koji poslovni zapis je na kraju nastao?

Ako sistem može da odgovori na svih osam pitanja, prompt strategija je dovoljno kontrolisana za ozbiljnu construction intelligence funkcionalnost.

## 18. Context Manifest — oznaka šta se šalje modelu

Neophodno je da svaki prompt ima eksplicitnu oznaku porekla podataka. Model ne sme da dobije neimenovani tekst spojen iz više izvora.

Pre svakog LLM poziva aplikacija pravi `ContextManifest`.

### 18.1. Obavezna polja manifesta

```json
{
  "analysis_run_id": 501,
  "analysis_stage_id": 12,
  "project_id": 123,
  "context_purpose": "cross_discipline_coordination",
  "retrieval_mode": "project_scoped_hybrid",
  "freshness_policy": "latest_approved_revision",
  "sensitivity": "confidential",
  "token_budget": 12000,
  "sources": [
    {
      "source_id": "document:42:page:18",
      "source_type": "project_document",
      "document_id": 42,
      "document_version_id": 7,
      "discipline": "architecture",
      "revision": "Rev. 03",
      "page": 18,
      "drawing_number": "AR-203",
      "selection_reason": "matched coordination query",
      "retrieval_score": 0.87,
      "chars_in_prompt": 1480,
      "included": true
    }
  ],
  "excluded_sources": [],
  "context_hash": "sha256:..."
}
```

### 18.2. Source flags

Svaki podatak koji ulazi u prompt treba da ima oznake:

```text
source_type
source_id
project_id
document_id
document_version_id
discipline
revision
page_number
data_origin
selection_reason
retrieval_score
freshness
sensitivity
included
```

`data_origin` može biti:

```text
mysql
qdrant
document_registry
ocr
docling
boq_parser
schedule
contract
communication
user_input
derived_calculation
```

### 18.3. Pravilo uključivanja

Pre slanja prompta aplikacija mora proveriti:

1. da li izvor pripada projektu;
2. da li korisnik ima pravo pristupa;
3. da li je revizija dozvoljena za tu analizu;
4. da li je dokument u scope-u stage-a;
5. da li je izvor dovoljno svež;
6. da li je izvor potreban za konkretan task;
7. da li podatak prelazi sensitivity policy.

Ako bilo koja provera ne prođe, izvor se ne šalje modelu i zapisuje se u `excluded_sources` sa razlogom.

### 18.4. Snapshot pravilo

Ne čuvamo samo listu Qdrant rezultata. Čuvamo tačan manifest i hash konteksta koji je stvarno poslat modelu. Tako kasnije možemo rekonstruisati isti prompt čak i ako se Qdrant indeks promeni.

## 19. Model Routing Policy

Ne treba koristiti isti model za svaki zadatak. Model biramo prema zahtevima zadatka, a ne prema tome koji je trenutno najjači.

### 19.1. Kategorije modela

```text
Tier 0 — deterministic PHP rules
Tier 1 — fast/local classifier
Tier 2 — economical general model
Tier 3 — high-quality reasoning model
Tier 4 — vision/document model
```

### Tier 0 — bez LLM-a

Koristi se kada pravilo može pouzdano da se izvrši u Laravelu:

- provera prava pristupa;
- izbor važeće revizije;
- računanje količina;
- poređenje numeričkih vrednosti;
- provera da li dokument postoji;
- detekcija duplikata po checksum-u;
- filtering i deduplication izvora;
- token counting i truncation.

Ovaj sloj je najjeftiniji i najpouzdaniji.

### Tier 1 — lokalni/brzi model

Koristi se za:

- klasifikaciju dokumenta;
- izbor discipline;
- detekciju tipa dokumenta;
- kratko sažimanje chunk-a;
- ekstrakciju jednostavnih metadata;
- predmer enrichment kada je schema jednostavna.

### Tier 2 — ekonomični general model

Koristi se za:

- coverage summary;
- jednostavne discipline review zadatke;
- grupisanje sličnih nalaza;
- pripremu kratkog RFI nacrta;
- sažimanje već validiranih rezultata.

### Tier 3 — high-quality reasoning model

Koristi se samo za zadatke gde je kvalitet važniji od cene:

- cross-discipline coordination;
- složene kontradikcije;
- consolidation ozbiljnih nalaza;
- risk impact reasoning;
- finalni construction intelligence report.

### Tier 4 — vision/document model

Koristi se za:

- renderovane crteže;
- sheet i drawing metadata;
- vizuelne odnose na crtežu;
- OCR fallback kada tekstualna ekstrakcija nije dovoljna.

## 20. Model routing tabela

| Task | Primarni sloj | Fallback | Kvalitet | Token prioritet |
|---|---|---|---|---|
| Access/source filtering | PHP | — | deterministički | bez LLM tokena |
| Document classification | Tier 1 | Tier 2 | srednji | minimalan |
| Metadata extraction | Tier 1 | Tier 2 | srednji | mali input |
| Coverage report | Tier 2 | Tier 3 | visok | strukturisan kontekst |
| Discipline review | Tier 2 | Tier 3 | visok | ograničen po disciplini |
| Coordination review | Tier 3 | Tier 2 | veoma visok | samo relevantni izvori |
| BOQ arithmetic | Tier 0 | Tier 2 za objašnjenje | deterministički | bez kalkulacije u LLM-u |
| BOQ interpretation | Tier 2 | Tier 3 | visok | strukturisani redovi |
| RFI draft | Tier 2 | Tier 3 | srednji/visok | samo potvrđeni nalazi |
| Final report | Tier 3 | Tier 2 | veoma visok | samo odobreni rezultati |
| Drawing vision | Tier 4 | OCR/text | zavisi od crteža | render po sheet-u |

## 21. Token budget policy

Svaki stage mora imati svoj budžet:

```text
max_input_tokens
max_output_tokens
max_sources
max_chars_per_source
max_total_chars
```

Pre poziva aplikacija računa:

```text
context_tokens + system_prompt_tokens + output_reserve ≤ model_context_limit
```

Ako kontekst ne staje u budžet, redosled redukcije je:

1. ukloniti nerelevantne izvore;
2. ukloniti duplikate;
3. koristiti kraće excerpt-e;
4. sažeti pojedinačne dokumente jeftinijim modelom;
5. podeliti analizu na batch-eve;
6. tek na kraju preći na veći context window.

Ne treba automatski skraćivati početak teksta bez čuvanja informacije da je kontekst skraćen.

## 22. Efficiency policy

Za smanjenje broja tokena:

- PHP radi filtering pre embeddings/LLM poziva;
- Qdrant vraća samo top relevantne chunk-ove;
- dokumenti se prvo klasifikuju, pa tek onda analiziraju;
- isti dokument se ne šalje ponovo ako je rezultat već validan;
- koriste se hash-evi i cache za isti input/prompt/model;
- dugački dokumenti se sažimaju po delovima;
- finalni report koristi validirane rezultate, a ne originalne cele dokumente;
- matematika i poređenja ostaju u PHP-u;
- model višeg nivoa koristi se samo kada niži nivo nije dovoljan.

## 23. Routing metadata koju čuvamo

Za svaki poziv čuvamo i razlog izbora modela:

```text
selected_tier
selected_provider
selected_model
routing_reason
fallback_used
input_token_estimate
output_token_budget
context_token_count
context_reduction_applied
cache_hit
```

Primer:

```json
{
  "selected_tier": 3,
  "selected_model": "reasoning-model",
  "routing_reason": "cross_discipline_conflict_with_high_schedule_impact",
  "fallback_used": false,
  "input_token_estimate": 8400,
  "output_token_budget": 1800,
  "context_reduction_applied": true,
  "cache_hit": false
}
```

## 24. Konačni princip

Za svaki AI odgovor mora biti moguće utvrditi:

1. šta je aplikacija uzela;
2. iz kog izvora je uzela;
3. zašto je izvor uključen;
4. šta je izbačeno i zašto;
5. koji prompt i verzija su korišćeni;
6. koji model je izabran i zašto;
7. koliko tokena je potrošeno;
8. šta je model vratio;
9. šta je validirano;
10. šta je korisnik odobrio.

To je osnova za kontrolu kvaliteta, bezbednost podataka i efikasno korišćenje tokena.
