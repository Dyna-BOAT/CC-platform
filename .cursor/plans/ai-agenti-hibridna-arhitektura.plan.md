---
name: AI agenti hibridna arhitektura
overview: "Hibridna arhitektura: MySQL ostaje izvor istine za strukturirane podatke; Qdrant prima samo tekstualne chunk-ove iz dokumenata i slobodnih polja. Postojeći Project Assistant se proširuje u multi-agent platformu sa RAG slojem."
todos:
  - id: infra-qdrant-ollama
    content: "Faza 0: Poseban Docker projekat na WSL (ai-stack) — Ollama + Python AI; collision .env pokazuje na localhost; Qdrant na app strani ili u ai-stack"
    status: pending
  - id: ingest-pipeline
    content: "Faza 1: Document AI ingest pipeline (Drive + PDF/Word/Excel) i selektivni MySQL tekst ingest (mailovi, uslovi_placanja, opisi)"
    status: pending
  - id: rag-chat
    content: "Faza 1: QdrantClient + RAG u Chat AI; proširiti ProjectDeadlineAssistantService hibridnim retrieval-om"
    status: pending
  - id: procurement-agent
    content: "Faza 2: ProcurementAgent sa SQL alatima (placeni_materijali, plan_nabavka, lista_ponudas) + RAG za ugovorne dokumente; ključna pitanja iz specifikacije"
    status: pending
  - id: meeting-agent
    content: "Faza 3: Meeting AI (Whisper transkripcija) + ekstrakcija predloga (aktivnosti, nabavke, upiti, rizici) sa human-in-the-loop potvrdom"
    status: pending
  - id: sync-observer
    content: Proširiti ProjectAssistantCacheObserver za event-driven re-indeksiranje chunk-ova u Qdrant
    status: pending
  - id: agents-phase4
    content: "Faza 4: Quantity, Planning, Progress, Site, Risk agenti — Python sidecar za vision/OCR gde treba"
    status: pending
isProject: true
---

# AI agenti — hibrid MySQL + Qdrant

## Odgovor na pitanje: da li sve iz MySQL u Qdrant?

**Ne.** Ne treba (niti je korisno) prebacivati celu MySQL bazu u Qdrant.

| Sloj | Uloga | Primer |
|------|-------|--------|
| **MySQL** | Izvor istine, relacije, agregacije, tačne cifre | `lista_ponudas.vrednost_radova`, `plan_nabavkas.jedinica_cena`, `placeni_materijali_stavke`, rokovi, statusi |
| **Qdrant** | Semantička pretraga teksta (RAG) | sadržaj PDF/Word/Excel, transkripti sastanaka, telo mejlova, napomene, uslovi plaćanja kao tekst |
| **Drive + OCR** | Ulaz za Document AI | tenderska dokumentacija, ponude na Drive-u, predmer Excel |

Qdrant **ne zamenjuje** bazu — dopunjuje je kada pitanje zahteva „sličan sadržaj“ ili „gde piše da…“, a ne „koliko košta“ ili „ko je najjeftiniji“.

```mermaid
flowchart LR
    subgraph sources [Izvori]
        MySQL[(MySQL)]
        Drive[Google Drive]
        Docs[PDF Word Excel]
    end

    subgraph ingest [Ingest pipeline]
        OCR[PaddleOCR / parser]
        Chunk[Chunk + metadata]
        Embed[Ollama Qwen embeddings]
    end

    subgraph store [Skladištenje]
        Qdrant[(Qdrant)]
    end

    subgraph agents [Agenti]
        Router[Supervisor router]
        SQLTools[SQL / PHP servisi]
        RAG[RAG retrieval]
        LLM[Ollama Qwen]
    end

    Docs --> OCR --> Chunk --> Embed --> Qdrant
    Drive --> OCR
    MySQL -->|"samo tekst polja"| Chunk

    UserQ[Pitanje] --> Router
    Router --> SQLTools --> MySQL
    Router --> RAG --> Qdrant
    SQLTools --> LLM
    RAG --> LLM
    LLM --> Answer[Odgovor]
```

---

## Šta iz MySQL ide u Qdrant (selektivno)

### Indeksirati u Qdrant (tekst → embedding + metadata)

| Izvor | Tabele / polja | Metadata u Qdrant |
|-------|----------------|-------------------|
| Komunikacija | RFI/RFC/MS mail tabele, `subject`, `body` | `project_id`, `type`, `date` |
| Izveštaji | `project_weekly_reports.sections`, mesečno praćenje tekst | `project_id`, `week`, `section` |
| Partneri / ponude | `razlog_odbijanja`, `napomena`, `uslovi_placanja` (slobodan tekst) | `partner_id`, `tender_id` |
| Plan nabavka | `opis_materijala`, `uslovi_placanja` | `project_id`, `materijal` |
| Matrica | `communication_plan` imena/pozicije (opciono) | `project_id` |
| Sastanci | transkript (Meeting AI output) | `project_id`, `meeting_date` |

### Ne indeksirati — uvek direktan SQL/PHP upit

| Tip pitanja | Servis koji već postoji ili treba dodati |
|-------------|------------------------------------------|
| Najniža cena betona C30/37 | `PlaceniMaterijalAnalitikaService` + `plan_nabavkas` |
| Najbolji dobavljač armature 2 godine | `placeni_materijali_stavke` agregacija po partneru |
| Ko kasni sa isporukama | `plan_nabavkas.datum_isporuke`, `plan_nabavka_otpremnicas` |
| Plaćanje na 90 dana | `poslovni_partners.broj_dana_placanja` + tekst `uslovi_placanja` |
| Odobrene ponude po kategoriji | `OdobrenePonudeSearchService` (već u asistentu) |
| Plan vs izvedeno % | `ProjectWeeklyReportPercentTableService` |

**Pravilo:** ako se odgovor računa (`MIN`, `AVG`, `COUNT`, JOIN) → **MySQL**. Ako se traži sadržaj dokumenta ili sličan tekst → **Qdrant**.

---

## Primer: Procurement AI pitanja

| Pitanje | MySQL | Qdrant |
|---------|-------|--------|
| Ko je najbolji dobavljač armature u poslednje dve godine? | Da — agregacija `placeni_materijali_stavke` + ocene `partner_ratings` | Ne (osim ako ima reklamacije u slobodnom tekstu) |
| Ko daje najniže cene za beton C30/37? | Da — unit price po artiklu/partneru | Ne |
| Ko najčešće kasni sa isporukama? | Da — datumi isporuke vs plan | Opciono — emailovi o kašnjenju |
| Koji dobavljači odobravaju plaćanje na 90 dana? | Da — `broj_dana_placanja` | Da — dopuna iz ugovornog teksta u dokumentima |
| Koja ponuda ima najbolji odnos cena–rok–kvalitet? | Da — `lista_ponudas` + rokovi | Da — kvalitet iz PDF ponuda |
| Koliko smo uštedeli pregovorima? | Da — `evoluacije_ponudas`, početna vs finalna vrednost | Ne |

---

## Arhitektura na postojećem kodu

Trenutno stanje u `collision`:
- **Postoji:** `ProjectDeadlineAssistantService` — regex router + JSON kontekst iz MySQL + Ollama
- **Nedostaje:** Qdrant, embeddings, Document ingestion, multi-agent orchestrator
- **Stub:** `NullPredmerAiEnrichmentAgent`, Drive index nije povezan

### Predloženi slojevi (unutar Laravel monolita + Python sidecar za vision)

1. **`config/ai.php`** — Qdrant URL, embedding model, agent registry, ingestion pravila
2. **`app/Services/Ai/Ingest/`** — job-ovi za chunk + embed + upsert u Qdrant
3. **`app/Services/Ai/Rag/QdrantClient.php`** — pretraga po `project_id` / `tender_id` filterima
4. **`app/Services/Ai/Agents/`** — jedan interfejs po agentu (`ProcurementAgent`, `DocumentAgent`, …)
5. **`app/Services/Ai/Orchestrator/AiSupervisor.php`** — klasifikacija pitanja → delegacija agentu
6. **Python FastAPI sidecar** (lokalno) — PaddleOCR, Florence-2, YOLO11, Whisper; Laravel šalje fajl/putanju, dobija tekst/bbox

---

## Faza 0 — Infrastruktura (lokalni razvoj na WSL)

**Dva odvojena projekta na istom WSL-u** — isti princip kao produkcija (app + AI), samo lokalno:

| Projekat | Putanja | Sadržaj |
|----------|---------|---------|
| **collision** | `~/collision` | Laravel, MySQL, Redis, Qdrant klijent u PHP |
| **collision-ai** | `~/collision-ai` | Docker: Ollama, Qdrant, FastAPI |

**Qdrant — jedna zajednička baza, puni se iz obe aplikacije**

| Ko piše | Izvor | `source_type` |
|---------|-------|---------------|
| **collision** | MySQL tekst | `mysql_communication`, `mysql_report`, `mysql_procurement` |
| **collision-ai** | OCR, Whisper, vision | `document`, `meeting_transcript`, `site_vision` |

---

## Kako puniti vektorsku bazu (embedding pipeline)

1. **Tekst** — iz MySQL (Laravel) ili OCR/Whisper (AI stack)
2. **Chunk** — ~500–800 tokena, 10–15% preklapanja
3. **Embed** — `POST http://127.0.0.1:11434/api/embeddings` sa `nomic-embed-text`
4. **Upsert** — `PUT http://127.0.0.1:6333/collections/collision_rag/points` sa metadata (`project_id`, `source_type`, `content_hash`)

Idempotentni ID: `{source_type}:{source_id}:{chunk_index}`

---

## Deployment (produkcija)

- **App server** (Hetzner CX/CCX): Laravel, MySQL, Redis, Qdrant
- **AI server** (Hetzner GEX44): Ollama, Whisper, YOLO, OCR
- Privatna mreža (vSwitch), AI portovi ne na internetu

---

## Faze

| Faza | Sadržaj |
|------|---------|
| 0 | WSL: collision-ai docker, config/ai.php |
| 1 | Document AI + Chat RAG |
| 2 | Procurement AI (SQL + RAG) |
| 3 | Meeting AI (Whisper + predlozi) |
| 4 | Quantity, Planning, Progress, Site, Risk |

---

## Šta ne raditi

- Dump cele MySQL baze u Qdrant
- SQL agregacije zameniti RAG-om
- Automatski upis Meeting AI predloga bez potvrde
