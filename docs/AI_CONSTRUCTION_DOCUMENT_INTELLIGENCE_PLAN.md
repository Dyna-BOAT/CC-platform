# AI Construction Document Intelligence

## Tehnički i produktni plan za Structura Portal

**Projekat:** Structura Portal / Collision Clean  
**Platforma:** Laravel 12, MySQL, Qdrant, Queue, Google Drive, OCR/Docling  
**Status:** Radni plan za implementaciju  
**Datum:** 24.11.2026.

---

## 1. Sažetak

Structura Portal već ima osnovu za AI rad sa građevinskom dokumentacijom: ingest dokumenata, OCR/Docling podršku, embeddings, Qdrant, projektni RAG chat, Risk Agent i AI obradu predmera. Cilj ovog plana je da se postojeće komponente objedine u kontrolisan modul **AI Construction Document Intelligence**.

Modul ne treba da bude samo chat nad dokumentima. Njegov zadatak je da od projektne dokumentacije napravi:

1. registar dokumenata i verzija;
2. izveštaj o pokrivenosti dokumentacije;
3. strukturisane tehničke nalaze;
4. registar rizika;
5. predloge RFI pitanja;
6. predloge paketa za podugovaranje;
7. predlog nabavke;
8. predlog zavisnosti i aktivnosti u dinamici;
9. konačni project intelligence report.

Osnovno pravilo sistema je:

> Laravel/MySQL su izvor istine. Qdrant pronalazi relevantan kontekst. AI model analizira i predlaže. Korisnik potvrđuje odluke. Postojeći poslovni moduli se menjaju tek nakon eksplicitnog odobrenja korisnika.

---

## 2. Trenutno stanje projekta

Pregledom postojećeg koda utvrđeno je da aplikacija već sadrži:

- AI konfiguraciju i izbor provajdera u [`config/ai.php`](../config/ai.php);
- model [`AiDocument`](../app/Models/AiDocument.php) i processing logove;
- Drive ingest i ekstrakciju teksta;
- chunking dokumenata;
- embeddings i Qdrant kolekcije;
- projektni RAG retriever;
- projektni AI chat;
- [`RiskAgent`](../app/Services/AI/Agents/RiskAgent.php);
- OCR, Docling i vision integracije;
- AI obradu i obogaćivanje predmera;
- queue poslove za ingest i AI obradu;
- poslovne module za projekte, tendere, ugovaranje, nabavku, ponude i dinamiku.

Važne postojeće komponente su [`DocumentIngestPipeline`](../app/Services/AI/Pipeline/DocumentIngestPipeline.php), [`QdrantService`](../app/Services/AI/Qdrant/QdrantService.php), [`ProjectRagRetriever`](../app/Services/AI/Chat/ProjectRagRetriever.php), [`ProjectAssistantChatService`](../app/Services/AI/Chat/ProjectAssistantChatService.php), [`RiskPrompt`](../app/Services/AI/Agents/RiskPrompt.php), [`OllamaChatService`](../app/Services/AI/Chat/OllamaChatService.php) i [AI infrastructure migracija](../database/migrations/2026_07_13_100000_create_ai_infrastructure_tables.php).

### Zaključak pregleda

Ne treba praviti novi paralelni AI sistem. Potrebno je dodati orchestration i construction intelligence domen iznad postojećeg ingest/RAG sloja.

Postojeći ingest ostaje zadužen za pronalazak dokumenta, ekstrakciju teksta, OCR, chunking, embedding i Qdrant indeksiranje. Novi modul treba da bude zadužen za analysis run, coverage report, nalaze, izvore, human review, RFI i predloge poslovnih planova.

---

## 3. Poslovni cilj

Pre početka radova ili ugovaranja, sistem treba da odgovori:

- Koja dokumentacija je dostavljena?
- Koje discipline i projektne faze postoje?
- Koje revizije su važeće?
- Koja dokumenta nedostaju?
- Koja dokumenta se pominju, ali nisu dostavljena?
- Postoje li kontradikcije između disciplina?
- Da li postoje nedostajući detalji ili nejasne specifikacije?
- Da li se BOQ može pouzdano ugovoriti i nabaviti?
- Koji su rizici za cenu, rok, kvalitet i bezbednost?
- Šta mora da se pošalje kao RFI?
- Šta treba ugovoriti, nabaviti ili dodati u dinamiku?

Sistem ne sme da izdaje neproverene zaključke kao tehničke činjenice. Svaki nalaz mora imati izvor, status i nivo pouzdanosti.

---

## 4. Principi sistema

### 4.1. Izvor istine

MySQL i postojeći Laravel modeli ostaju izvor istine za projekte, dokumente, verzije, korisnike, ugovore, BOQ, plan ugovaranja, plan nabavke, dinamiku, RFI i AI rezultate. Qdrant služi za pretragu i ne određuje samostalno važeću reviziju ili poslovnu odluku.

### 4.2. Evidence-based analiza

AI mora da navede dokument, reviziju i stranu kada je dostupno; razlikuje potvrđenu i potencijalnu neusaglašenost; razlikuje nedostatak dokumenta od projektantske greške; navede šta nije moguće zaključiti; i ne izmišlja količine, dimenzije, rokove ili specifikacije.

### 4.3. Human approval

AI rezultat je predlog dok korisnik ne potvrdi nalaz. Potvrđen nalaz može postati osnova za RFI, rizik ili predlog poslovnog zapisa.

### 4.4. Reproducibilnost

Svaka analiza mora čuvati scope, listu izvora, verziju prompta, model/provajder, vreme izvršavanja, token usage i trošak kada je dostupan, raw output i validirani rezultat.

---

## 5. Ciljna arhitektura

```text
STRUCTURA PORTAL
Project · Documents · BOQ · Contracts · Schedule · Procurement
                         │
                         ▼
DOCUMENT INTELLIGENCE
Registry · OCR · Text extraction · Rendering · Revision management
                         │
                         ▼
KNOWLEDGE LAYER
MySQL source of truth · Qdrant · Full text · Drawing index · Source references
                         │
                         ▼
AI ORCHESTRATOR
Analysis runs · Stages · Queue jobs · Retrieval · LLM providers · Validation
                         │
                         ▼
CONSTRUCTION INTELLIGENCE
Coverage · Findings · Risks · RFI · Subcontracting · Procurement · Execution
                         │
                         ▼
HUMAN REVIEW AND EXECUTION
Approve · Reject · Create RFI · Create proposal · Track resolution
```

| Komponenta | Odgovornost |
|---|---|
| Laravel | workflow, pravila, dozvole, statusi, baza i integracije |
| MySQL | izvor istine za poslovne podatke i AI rezultate |
| Queue | asinhrono izvršavanje dugih faza |
| Qdrant | semantičko pronalaženje relevantnog konteksta |
| OCR/Docling | ekstrakcija teksta i tabela |
| Vision pipeline | vizuelna analiza renderovanih crteža |
| LLM provider | analiza, klasifikacija, poređenje i predlozi |
| User | verifikacija nalaza i donošenje odluke |

---

## 6. Faza 0 — specifikacija i priprema

Pre razvoja potrebno je definisati:

- izvore dokumenata;
- discipline: arhitektura, konstrukcija, elektro, mašinske instalacije, V&K, HVAC, PP zaštita, geotehnika i civil;
- faze: idejno rešenje, dozvola, projekat za izvođenje, tender, revizija, shop drawing i as-built;
- statuse: draft, received, under_review, approved, superseded i rejected;
- korisničke uloge i prava pristupa;
- kategorije nalaza;
- kriterijume za spremnost dokumentacije za početak radova.

Rezultat je kratka specifikacija domena sa pravilima izvora, statusa, prioriteta i odobrenja.

---

## 7. Faza 1 — Document Registry i verzije

Postojeći [`AiDocument`](../app/Models/AiDocument.php) predstavlja AI indeksni zapis, ali nije dovoljan kao kompletan registar građevinske dokumentacije.

### Predlog entiteta

```text
ConstructionDocument
 ├── project_id, tender_id, source_type, source_id
 ├── title, discipline, document_phase, document_type
 ├── document_number, revision, document_date, status
 ├── mime_type, storage_path, checksum, page_count
 ├── ocr_status, metadata

ConstructionDocumentVersion
 ├── construction_document_id, revision, revision_date
 ├── status, supersedes_id, checksum

DocumentPage
 ├── document_version_id, page_number, extracted_text
 ├── image_path, ocr_status, metadata

DrawingSheet
 ├── document_version_id, drawing_number, sheet_title
 ├── discipline, scale, level, revision, metadata
```

Za MVP su najvažniji disciplina, tip, faza, revizija, status, datum, broj dokumenta/crteža, broj strana, originalna putanja, checksum i OCR status.

### PDF/DWG tok

Tekstualni ingest nije dovoljan za crteže. Potreban je poseban tok:

```text
PDF/DWG → metadata extraction → page/sheet render
        → OCR ili vision analiza → drawing index → Qdrant reference
```

Vizuelna analiza ne ulazi u prvi MVP, ali metadata i sheet identifikacija moraju biti predviđeni od početka.

---

## 8. Faza 2 — Document Inventory i Coverage Report

Ovo je prvi stvarni Construction AI workflow.

### Ulaz

Dokumenti projekta, registry metadata, Qdrant indeks, tender i projektni podaci iz MySQL-a i prethodne revizije.

### Izlaz

```json
{
  "project_id": 123,
  "coverage_status": "partial",
  "disciplines": [],
  "available_phases": [],
  "missing_documents": [],
  "duplicate_documents": [],
  "superseded_documents": [],
  "referenced_but_missing": [],
  "procurement_blockers": [],
  "construction_start_readiness": "not_ready",
  "confidence": 0.84
}
```

Obavezne provere su: dostupne discipline, faze, duplikati, revizije, superseded dokumenti, reference na nedostavljene dokumente, OCR status, dovoljnost za ugovaranje, nabavku i početak radova.

Sistem mora razlikovati dokument koji nije pronađen, dokument koji postoji ali nije indeksiran, zastareli dokument, referencirani ali nedostavljeni dokument i dokument koji postoji ali nema dovoljno podataka.

---

## 9. Faza 3 — Analysis Run i state machine

Potrebna je centralna celina `AnalysisRun` koja predstavlja jednu konkretnu analizu projekta.

```text
AnalysisRun
 ├── project_id, created_by, analysis_type, status
 ├── scope, config, started_at, finished_at
 ├── error, summary

AnalysisStage
 ├── analysis_run_id, stage_key, status, depends_on
 ├── attempt, started_at, finished_at, result
 ├── error, metrics

AnalysisSource
 ├── analysis_run_id, stage_id, document_id
 ├── page_number, drawing_number, chunk_id, excerpt
```

### Statusi

Run: `draft`, `queued`, `running`, `awaiting_review`, `retrying`, `failed`, `completed`, `approved`, `partially_approved`.

Stage: `pending`, `queued`, `running`, `completed`, `failed`, `skipped`, `awaiting_approval`.

Run je neophodan da bi se znalo kojim dokumentima i revizijama je analiza raspolagala, koji prompt/model je korišćen, kada je nalaz nastao i da li je dokument promenjen posle analize.

---

## 10. Faza 4 — Orchestrator i queue pipeline

Orchestrator upravlja redosledom i statusima; ne treba da sadrži kompletnu analitičku logiku.

### Predložene faze

```text
PrepareProjectContext
InventoryDocuments
BuildCoverageReport
AnalyzeArchitecturalDocuments
AnalyzeStructuralDocuments
AnalyzeMEPDocuments
AnalyzeTenderAndSpecifications
AnalyzeBOQ
AnalyzeCrossDisciplineCoordination
ConsolidateFindings
GenerateRfiSuggestions
GenerateRiskRegister
HumanReview
GenerateSubcontractingProposals
GenerateProcurementProposals
GenerateExecutionProposals
AlignWithSchedule
FinalizeReport
```

### Dependency graph

```text
Prepare context → Inventory → Coverage
                              ├── Discipline review
                              ├── BOQ review
                              └── Contract review
                                      ↓
                              Consolidate findings
                                      ↓
                                  Risk + RFI
                                      ↓
                                Human review
                           ┌──────────┼──────────┐
                           ▼          ▼          ▼
                    Subcontracting Procurement Execution
                           └──────────┼──────────┘
                                      ↓
                              Schedule alignment
                                      ↓
                                 Final report
```

### Predložena struktura

```text
app/Domain/ConstructionAI/
├── Models/ Enums/ DTO/ Contracts/
├── Services/ Actions/ Prompts/
├── Schemas/ Repositories/ Exceptions/

app/Jobs/ConstructionAI/
├── StartAnalysisJob.php
├── InventoryDocumentsJob.php
├── BuildCoverageReportJob.php
├── AnalyzeDisciplineJob.php
├── AnalyzeBoqJob.php
├── AnalyzeCoordinationJob.php
├── ConsolidateFindingsJob.php
├── GenerateRfiSuggestionsJob.php
├── GeneratePlansJob.php
└── FinalizeAnalysisJob.php
```

---

## 11. Faza 5 — Finding model

Najvažniji rezultat nije dugačak tekst, nego strukturisani nalaz.

```text
Finding
 ├── analysis_run_id, project_id, category, type
 ├── title, description, severity, probability
 ├── impact_cost, impact_time, impact_quality, impact_safety
 ├── status, confidence, recommended_action
 ├── responsible_role, due_date
 ├── requires_rfi, requires_design_clarification
 └── raw_ai_output

FindingSource
 ├── finding_id, document_id, page_number
 ├── drawing_number, section, chunk_id
 ├── excerpt, source_type
```

### Kategorije

`missing_document`, `revision_conflict`, `discipline_conflict`, `coordination_issue`, `missing_detail`, `spatial_conflict`, `boq_discrepancy`, `unclear_specification`, `procurement_risk`, `execution_constraint`, `contractual_risk`, `schedule_dependency`, `quality_risk`, `safety_risk`.

### Statusi

`detected`, `confirmed`, `rejected`, `duplicate`, `in_progress`, `resolved`, `accepted_risk`.

Svaki nalaz mora imati najmanje jednu izvornu referencu. Nalaz bez izvora može biti prikazan kao potencijalni signal, ali ne može biti potvrđen kao zvaničan nalaz.

---

## 12. Faza 6 — Prompt sistem i output contract

Master prompt treba podeliti na specijalizovane promptove:

```text
coverage.md
discipline-review.md
coordination-review.md
boq-review.md
procurement-review.md
execution-review.md
consolidation.md
rfi-generation.md
```

Svaki prompt definiše ulogu, dozvoljene izvore, zabranjene pretpostavke, prioritete, JSON schema, source reference format i pravila za nedovoljno informacija.

### Primer output-a

```json
{
  "findings": [
    {
      "type": "discipline_conflict",
      "title": "Naslov nalaza",
      "status": "potential",
      "severity": "high",
      "description": "Konkretan opis",
      "impact": {
        "cost": "medium",
        "time": "high",
        "quality": "medium",
        "safety": "low"
      },
      "sources": [
        {
          "document_id": 42,
          "page": 18,
          "drawing_number": "AR-203",
          "excerpt": "..."
        }
      ],
      "recommended_action": "..."
    }
  ],
  "limitations": [],
  "confidence": 0.81
}
```

Ako JSON nije validan, izvršiti validaciju, najviše jedan repair poziv i ponovnu validaciju. Ako output i dalje nije validan, stage je `failed` ili `awaiting_review`; nevalidan output se ne sme snimiti kao zvaničan nalaz.

---

## 13. Faza 7 — LLM provider abstraction

Trenutni sistem koristi [`OllamaChatService`](../app/Services/AI/Chat/OllamaChatService.php). Za Claude i buduće modele potrebno je uvesti apstrakciju:

```php
interface LlmProviderInterface
{
    public function generate(AiRequest $request): AiResponse;
}
```

Implementacije su `OllamaProvider`, `AnthropicProvider` i `FakeProvider` za testove.

Ollama je pogodan za klasifikaciju, jednostavno sažimanje, ingest pomoćne operacije i razvoj. Claude je pogodniji za koordinaciju disciplina, složene nalaze, konsolidaciju, RFI i finalni report.

Za svaki poziv treba čuvati provider, model, prompt verziju, input/output tokene, trajanje, cenu kada je dostupna, status, grešku, run i stage.

---

## 14. Faza 8 — BOQ i predmer analiza

BOQ ne treba slati modelu kao običan dugačak tekst. Treba koristiti postojeće predmer servise, posebno [`PredmerExcelReader`](../app/Services/Predmer/PredmerExcelReader.php), i slati strukturisane redove:

```json
{
  "code": "A.03.02",
  "description": "...",
  "unit": "m2",
  "quantity": 124.5,
  "discipline": "architecture",
  "source": {
    "file": "predmer.xlsx",
    "sheet": "Arhitektura",
    "row": 38
  }
}
```

Proveravati pozicije bez količine ili jedinice, nejasne opise, duplikate, BOQ prema specifikaciji, odobrenoj ponudi, planu ugovaranja i dinamici, kao i pozicije koje se ne mogu pouzdano ugovoriti ili nabaviti.

Numeričke razlike računati u PHP-u/MySQL-u. AI ih samo interpretira i klasifikuje.

---

## 15. Faza 9 — Human Review dashboard

Potrebno je napraviti ekran koji prikazuje status analize, coverage summary, broj nalaza po prioritetu, dokumente koji nedostaju, filter po disciplini i detalj nalaza.

Korisničke akcije:

- potvrdi;
- odbaci;
- označi kao duplikat;
- kreiraj RFI;
- prihvati kao rizik;
- dodeli odgovornu osobu;
- dodaj rok;
- označi da je potrebna dodatna dokumentacija.

Za svaki nalaz korisnik mora videti opis, kategoriju, prioritet, dokument, reviziju, stranu ili crtež, excerpt, confidence, uticaj i predloženu akciju.

---

## 16. Faza 10 — RFI i akcioni plan

`RfiSuggestion` nije odmah poslati RFI. Lifecycle je:

```text
suggested → reviewed → drafted → approved → sent → answered → closed
```

AI može predložiti naslov, adresata, tehničko pitanje, reference, razlog hitnosti, rok i posledicu kašnjenja odgovora. Korisnik odlučuje da li se kreira stvarni zapis u postojećem Communication/RFI modulu.

---

## 17. Faza 11 — Integracija sa poslovnim modulima

### Plan ugovaranja

AI predlaže paket radova, disciplinu, scope, potrebnu dokumentaciju, otvorene uslove, shop drawings i rizik ugovaranja. Kreiranje zapisa u planu ugovaranja zahteva eksplicitnu korisničku akciju.

### Plan nabavke

AI predlaže materijal/opremu, long-lead indikator, specifikaciju, datum potrebe, dependencies, approvals/submittals i rizik promene specifikacije. AI ne kreira automatski narudžbenicu.

### Dinamika izvođenja

AI može predložiti aktivnost, prethodnika, naslednika, vezu sa BOQ pozicijom, vezu sa nabavkom i blokadu zbog dokumentacije. Promena postojeće dinamike mora proći potvrdu korisnika zbog verzionisanja i zavisnosti.

---

## 18. Faza 12 — Risk register integracija

Postojeći [`RiskAgent`](../app/Services/AI/Agents/RiskAgent.php) već analizira dinamiku, ugovore, RAG kontekst i `risk_events`. Construction review treba da mu dodaje dokumentacione nalaze kroz adapter:

```text
Construction Finding
        ↓
Risk classification
        ↓
Human confirmation
        ↓
Risk event proposal
        ↓
User approval
        ↓
Existing risk_events record
```

Ne treba praviti drugi risk sistem. Potrebno je povezati nalaze dokumentacije sa postojećim risk lifecycle-om.

---

## 19. MVP granice

### MVP 1 — pouzdana analiza

- `AnalysisRun`, `AnalysisStage`, `AnalysisSource`;
- osnovni revision metadata;
- Document Inventory i Coverage Report;
- jedna discipline review faza;
- `Finding` i source references;
- review dashboard;
- LLM provider abstraction;
- audit log, retry i failure handling.

### MVP 2 — koordinacija i RFI

- cross-discipline review;
- BOQ review;
- RFI suggestions;
- risk register integracija;
- PDF/Excel export;
- konsolidovani izveštaj.

### MVP 3 — poslovni predlozi

- predlozi za ugovaranje;
- predlozi plana nabavke;
- predlozi aktivnosti dinamike;
- human-approved import u postojeće module.

### Kasnije

- vizuelna analiza PDF crteža;
- DWG/IFC analiza;
- prostorne kolizije;
- napredno poređenje revizija;
- schedule impact i cost impact calculation.

---

## 20. Prioritetni rizici

1. **Slabi izvori:** nalaz bez strane, crteža ili dokumenta nije dovoljno pouzdan.
2. **Mešanje revizija:** najnoviji fajl nije automatski važeći bez statusa.
3. **Prevelik kontekst:** retrieval mora biti ograničen na projekat, disciplinu, fazu, tip analize i važeće revizije.
4. **Nevalidan output:** svaki rezultat mora proći schema validation.
5. **Lažni pozitivni nalazi:** koristiti `potential`, `confirmed`, `rejected` i `accepted_risk`.
6. **Numeričke greške:** BOQ proračun ostaje u PHP-u.
7. **Dozvole:** retrieval mora poštovati postojeći project access sistem.
8. **Performanse i trošak:** sve duge analize moraju biti asinhrone uz timeout, retry i usage tracking.

---

## 21. Kriterijumi prihvatanja

Prva produkciona verzija je prihvatljiva kada:

- korisnik može pokrenuti analizu za konkretan projekat;
- sistem čuva scope i snapshot dokumenata;
- generiše se coverage report;
- svaki nalaz ima status, prioritet, confidence i izvor;
- nalaz bez izvora ne može biti potvrđen;
- analiza preživljava retry i failure;
- korisnik može potvrditi ili odbaciti nalaz;
- iz potvrđenog nalaza može kreirati RFI predlog;
- AI ne menja postojeće module bez eksplicitne akcije;
- rezultati su vezani za konkretnu verziju analize;
- analiza može biti ponovljena nakon nove revizije dokumenta;
- korisnik vidi šta nije obuhvaćeno;
- sistem prikazuje ograničenja analize.

---

## 22. Redosled razvoja

1. Specifikacija domena i statusa.
2. `AnalysisRun`, `AnalysisStage` i `AnalysisSource`.
3. Document metadata i revision model.
4. Document Inventory i Coverage Report.
5. LLM provider abstraction.
6. Prva discipline analysis faza.
7. `Finding` i source reference modeli.
8. Human Review dashboard.
9. Consolidation i RFI suggestions.
10. BOQ analysis.
11. Risk register integracija.
12. Predlozi za ugovaranje, nabavku i dinamiku.
13. Export i finalni report.
14. Vizuelna i DWG analiza.

---

## 23. Prvi razvojni sprint

### Cilj

Omogućiti da se za projekat pokrene analiza i da sistem pouzdano čuva njen lifecycle.

### Zadaci

1. Kreirati `AnalysisRun` model i migraciju.
2. Kreirati `AnalysisStage` model i migraciju.
3. Kreirati `AnalysisSource` model i migraciju.
4. Definisati enum-e za run i stage statuse.
5. Implementirati `AnalysisOrchestrator`.
6. Implementirati `StartAnalysisJob`.
7. Implementirati `InventoryDocumentsJob`.
8. Implementirati osnovni status API.
9. Dodati testove za lifecycle i retry.
10. Napraviti minimalni ekran sa statusom analize.

### Van prvog sprinta

- automatsko menjanje dinamike;
- automatsko kreiranje nabavke;
- automatsko slanje RFI-ja;
- DWG kolizije;
- kompletna analiza svih disciplina;
- direktna produkciona zavisnost od Claude-a bez provider abstraction-a.

---

## 24. Zaključak

Prvi cilj nije da AI napravi kompletan plan projekta. Prvi cilj je da sistem pouzdano utvrdi:

1. šta je dostavljeno;
2. šta nedostaje;
3. koje su revizije relevantne;
4. gde postoje konkretni tehnički i komercijalni rizici;
5. na osnovu kojih dokumenata je nalaz izveden;
6. koju odluku korisnik treba da donese.

Tek kada taj sloj bude stabilan i proverljiv, AI treba da predlaže plan ugovaranja, nabavku i izmene dinamike. Tako dobijamo sistem koji je praktičan za svakodnevni rad, ali dovoljno kontrolisan za tehničke, ugovorne i komercijalne odluke građevinskog projekta.

---

## 25. Strategija promptova i čuvanja AI odgovora

Promptove treba tretirati kao verzionisane tehničke i poslovne specifikacije, a ne kao tekst ubačen direktno u Job ili Controller.

### 25.1. Struktura svakog prompta

Svaki construction prompt treba da ima šest slojeva:

```text
1. Globalna pravila sistema
2. Uloga AI agenta
3. Pravila konkretne analize
4. Projektni kontekst
5. Izvori iz Qdrant/MySQL sistema
6. Output schema
```

Globalna pravila moraju zahtevati da model ne izmišlja podatke, navede izvor za svaki nalaz, razlikuje činjenicu od potencijalnog problema, ne bira samostalno između konfliktnih revizija i jasno navede šta nedostaje.

### 25.2. Specijalizovani agenti

Ne treba imati jedan veliki prompt za ceo projekat. Promptovi se dele prema fazi:

```text
CoverageAgent
DisciplineReviewAgent
CoordinationAgent
BoqReviewAgent
RiskAgent
RfiAgent
ProcurementAgent
ExecutionPlanningAgent
ConsolidationAgent
```

Predlozi za ugovaranje, nabavku i dinamiku smeju da koriste samo potvrđene nalaze, odobrene rizike, odobrene RFI odluke i MySQL poslovne podatke. Ne treba ih generisati direktno iz sirovih dokumenata.

### 25.3. Prompt pipeline

```text
P0 — Global construction policy
P1 — Document inventory
P2 — Coverage analysis
P3 — Discipline review
P4 — BOQ review
P5 — Cross-discipline coordination
P6 — Findings consolidation
P7 — Risk classification
P8 — RFI generation
P9 — Subcontracting proposal
P10 — Procurement proposal
P11 — Execution proposal
P12 — Final report
```

Svaki prompt treba da ima jedan jasan zadatak, dozvoljene izvore, zabranjene pretpostavke, kriterijume prioriteta, output schema i pravila za nedovoljno informacija.

### 25.4. Output contract

Novi construction agenti treba da vraćaju isključivo validan JSON prema definisanoj schemi:

```json
{
  "findings": [
    {
      "type": "discipline_conflict",
      "title": "Mogući konflikt prodora kroz AB zid",
      "classification": "potential_discrepancy",
      "severity": "high",
      "confidence": 82,
      "description": "...",
      "impact": {
        "cost": "medium",
        "time": "high",
        "quality": "medium",
        "safety": "low"
      },
      "sources": [
        {
          "document_id": 42,
          "page": 18,
          "drawing_number": "AR-203",
          "excerpt": "..."
        }
      ],
      "recommended_action": "Proveriti koordinaciju sa konstrukcijom i MEP projektom.",
      "requires_rfi": true,
      "requires_human_review": true
    }
  ],
  "limitations": [],
  "confidence": 0.82
}
```

Ako output nije validan, sistem radi schema validation, najviše jedan repair poziv i ponovnu validaciju. Ako i dalje nije validan, stage dobija status `failed` ili `awaiting_review`. Nevalidan odgovor se ne sme snimiti kao zvaničan nalaz.

### 25.5. Prompt registry i verzionisanje

Predlažu se tabele `ai_prompt_templates` i `ai_prompt_versions`.

```text
ai_prompt_templates
 ├── id
 ├── key
 ├── name
 ├── description
 └── active_version_id

ai_prompt_versions
 ├── id
 ├── prompt_template_id
 ├── version
 ├── system_prompt
 ├── output_schema
 ├── rules
 ├── model_preferences
 ├── temperature
 ├── max_tokens
 ├── status
 ├── created_by
 └── created_at
```

Prompt se ne menja direktno. Svaka izmena dobija novu verziju, na primer `construction.coordination v1`, `v2` i `v3`.

### 25.6. Šta čuvamo za svaki AI poziv

Potrebna je tabela `ai_model_calls`:

```text
id
analysis_run_id
analysis_stage_id
provider
model
prompt_version_id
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

Za svaki poziv čuvamo provider, model, prompt verziju, hash zahteva, tokene, trajanje, cenu kada je dostupna, status i grešku.

### 25.7. Četiri nivoa AI rezultata

Ne treba čuvati samo konačan tekst odgovora.

#### Nivo 1 — AI poziv

Metadata o pozivu modela služi za audit, praćenje cene, performanse i debugging.

#### Nivo 2 — Sirov odgovor

`raw_request` i `raw_response` služe da se utvrdi šta je model stvarno vratio i kako je parser radio. Sirov odgovor nije poslovna istina i treba ga čuvati uz retention politiku.

#### Nivo 3 — Validirani rezultat

Iz raw odgovora nastaju strukturisani rezultati:

```text
AnalysisStage.result
Finding
FindingSource
RiskProposal
RfiSuggestion
ProcurementProposal
ExecutionProposal
```

#### Nivo 4 — Konačna poslovna odluka

Tek posle pregleda korisnika rezultat dobija status `confirmed`, `approved`, `rejected`, `resolved` ili `accepted_risk` i može postati stvarni zapis u poslovnom modulu.

### 25.8. Šta čuvamo po tipu odgovora

| AI rezultat | Prvo čuvamo | Posle odobrenja |
|---|---|---|
| Coverage | `CoverageReport` | potvrđen status pokrivenosti |
| Tehnički nalaz | `Finding` + `FindingSource` | potvrđen/odbačen nalaz |
| Rizik | `RiskProposal` | postojeći `RiskEvent` |
| RFI | `RfiSuggestion` | stvarni RFI zapis |
| Nabavka | `ProcurementProposal` | zapis u planu nabavke |
| Dinamika | `ExecutionProposal` | odobrena aktivnost ili izmena |

AI ne kreira odmah poslati RFI, narudžbenicu, ugovor, rizik ili aktivnost dinamike.

### 25.9. Source snapshot

Svaki `AnalysisRun` mora imati snapshot izvora ili manifest izvora:

```text
analysis_run_id
document_id
document_version_id
page_number
drawing_number
chunk_id
excerpt
relevance_score
```

Ne treba duplirati kompletne dokumente u svakoj tabeli. Original ostaje u document registry/storage sistemu, a analiza čuva referencu, stranu, chunk, excerpt i hash korišćenog konteksta.

### 25.10. Audit lanac

Konačan lanac mora izgledati ovako:

```text
Prompt template
      ↓
Prompt version
      ↓
Analysis stage
      ↓
LLM call
      ↓
Raw response
      ↓
Parser + schema validation
      ↓
Validated result
      ↓
Human review
      ↓
Approved business record
```

Za svaki finalni nalaz treba moći odgovoriti: šta je AI dobio, koje izvore je koristio, koji prompt i model je koristio, šta je validirano, šta je korisnik prihvatio i koji je poslovni zapis na kraju nastao.

### 25.11. Odnos prema postojećem kodu

Postojeći [`RiskAgent`](../app/Services/AI/Agents/RiskAgent.php) trenutno koristi JSON blok između markera `RISKS_JSON`, dok postojeći [predmer prompt](../resources/ai/prompts/predmer-enrichment.md) već koristi JSON-only pristup.

Za novi Construction AI modul treba uvesti jedinstven schema validation sloj. Marker pristup može ostati privremeno radi kompatibilnosti, ali nove analize treba da koriste isključivo validan JSON prema registrovanoj schemi.
