# Asistent projekta — status implementacije

Poslednje ažuriranje: jul 2026.

## Svrha

Chat asistent po projektu koji odgovara na pitanja o rokovima, ugovaranju, dinamici, komunikaciji i izveštajima. Koristi podatke iz portala (MySQL) jednom po sesiji; opciono LLM (Ollama / OpenAI-kompatibilan API) za opšta pitanja.

Ulaz: **Pregled projekta** → kartica **Asistent projekta** → `/projects/{id}/assistant`.

---

## Šta je urađeno (MVP)

### Faza 1 — Sesija konteksta

- [`config/assistant.php`](../config/assistant.php) — provider, TTL, uloge, putanje izveštaja na Drive-u
- [`ProjectAssistantContextSessionStore`](../app/Services/ProjectAssistant/ProjectAssistantContextSessionStore.php) — `context_token`, keš `assistant_ctx:{projectId}:{token}`, verzija `assistant_ctx_version:{projectId}`
- [`ProjectDeadlineContextBuilder`](../app/Services/ProjectAssistant/ProjectDeadlineContextBuilder.php) — `buildFresh()` učitava kontekst jednom pri otvaranju sesije
- Rute: `projects.assistant`, `projects.assistant.chat`, `projects.assistant.refresh`
- UI: [`resources/views/projects/assistant.blade.php`](../resources/views/projects/assistant.blade.php) — rokovi + chat sa `context_token`

### Faza 2 — Invalidacija keša

- [`ProjectAssistantCacheObserver`](../app/Observers/ProjectAssistantCacheObserver.php) na: plan ugovaranja, dinamika, ugovori, matrica komunikacije, mesečno praćenje, lična karta, nedeljni izveštaj, prilozi komunikacije
- Registrovan u [`AppServiceProvider`](../app/Providers/AppServiceProvider.php)
- Dugme **Osveži podatke** na stranici asistenta

### Faza 3 — Rutiranje i kompozitna pretraga

- [`ProjectAssistantQuestionRouter`](../app/Services/ProjectAssistant/ProjectAssistantQuestionRouter.php) — tip pitanja (ugovaranje, rokovi, tim, dinamika, izvodjenje, dokumentacija, …)
- [`ProjectAssistantCompositeSearch`](../app/Services/ProjectAssistant/ProjectAssistantCompositeSearch.php) — paralelna pretraga 4 stuba iz keša
- [`ProjectCompositeAnswerBuilder`](../app/Services/ProjectAssistant/ProjectCompositeAnswerBuilder.php) — spojen odgovor po sekcijama
- Deterministički builderi: [`ProjectUgovaranjeAnswerBuilder`](../app/Services/ProjectAssistant/ProjectUgovaranjeAnswerBuilder.php), [`ProjectSpecializedAnswers`](../app/Services/ProjectAssistant/ProjectSpecializedAnswers.php), plus pojedinačni fajlovi za rokove/tim/finansije/komunikaciju

### Kontekst — četiri stuba portala

| Stub | Loader / izvor | Sekcija u kontekstu |
|------|----------------|---------------------|
| Dinamika | `ProjectDeadlineContextBuilder` | `radovi_i_izvrsioci`, `verzija_dinamike`, `rokovi` |
| Ugovori | isto | `plan_podugovaranja`, `ugovori_podizvodjaca`, `ugovaranje_pregled`, `finansijska_rekapitulacija` |
| Komunikacija | [`ProjectAssistantKomunikacijaLoader`](../app/Services/ProjectAssistant/ProjectAssistantKomunikacijaLoader.php) | `komunikacija` (sve `project_comm_mail_*` + prilozi) |
| Izveštaji | [`ProjectAssistantIzvestajiLoader`](../app/Services/ProjectAssistant/ProjectAssistantIzvestajiLoader.php) | `izvestaji.iz_baze` (nedeljni, mesečno, % izvršenja) |

### Pristup

- [`ProjectAssistantAccess`](../app/Support/ProjectAssistantAccess.php)
  - **Ko otvara asistenta:** uloge iz `config('assistant.allowed_roles')` + pristup projektu (matrica / direkcija / admin…)
  - **Čitanje podataka:** `ASSISTANT_ADMIN_SCOPE=true` (podrazumevano) — pun obim projekta, bez filtera po folderima korisnika

### LLM

- [`OllamaChatClient`](../app/Services/ProjectAssistant/OllamaChatClient.php), [`OpenAiCompatibleChatClient`](../app/Services/ProjectAssistant/OpenAiCompatibleChatClient.php), [`LlmChatClientFactory`](../app/Services/ProjectAssistant/LlmChatClientFactory.php)
- Deterministička pitanja (ugovaranje, rokovi, dinamika, kompozit „kako idu X radovi”) **ne zahtevaju** LLM
- **Dinamika iz baze / promene verzija:** tipovi `dinamika` i `dinamika_promene` — pregled verzija, stavki i audit loga (`DinamikaStavkaChange`) bez kompozitne pretrage po ključnim rečima
- **Briefing projekta:** `ProjectBriefBuilder` — jedan pregled (problemi, rokovi, dinamika, ugovaranje, izveštaji) prikazan na stranici asistenta; tip `briefing` u chatu
- **Odobrene ponude kooperanata:** `OdobrenePonudeSearchService` — pretraga `lista_ponudas` (`finalna=yes`) po kategoriji radova iz pitanja, svi projekti, grupisano po projektu i datumu; tip `kooperant_ponude`

---

## Delimično urađeno (Faza 5 — Drive)

| Komponenta | Status |
|------------|--------|
| [`ProjectDriveDocumentIndexService`](../app/Services/ProjectAssistant/ProjectDriveDocumentIndexService.php) | Postoji — skeniranje sa budžetom vremena, keš `assistant_drive_index:{projectId}` |
| [`ProjectDriveDocumentAnswerBuilder`](../app/Services/ProjectAssistant/ProjectDriveDocumentAnswerBuilder.php) | Postoji u kodu |
| [`ProjectAssistantIzvestajiMerger`](../app/Services/ProjectAssistant/ProjectAssistantIzvestajiMerger.php) | Postoji u kodu |
| Povezivanje u `ProjectDeadlineAssistantService` za tip `dokumentacija` | **Još stub** — vraća poruku da indeks nije spreman |
| `drive-index-status` ruta | Stub u kontroleru |
| Spajanje izveštaja baza + Drive u kompozitnoj pretrazi | **Nije u potpunosti povezano** — `izvestaji.sa_drivea` ostaje prazan dok se indeks ne pozove |

---

## Nije urađeno (planirano kasnije)

- **Faza 6 — RAG:** pretraga sadržaja PDF/DOCX, vektorska baza
- **Faza 4 — modularni keš sekcija** (opciono): posebni keš ključevi po sekciji
- UI kartica „Dokumentacija na Drive-u” + dugme „Osveži indeks Drive-a”
- Potpuno mapiranje pitanja → `structure_folders` (folder resolver po uputstvu)
- `web_view_link` u Drive indeksu (trenutno path + name)

---

## Konfiguracija (`.env`)

```env
ASSISTANT_PROVIDER=ollama
OLLAMA_BASE_URL=http://host.docker.internal:11434/v1
OLLAMA_MODEL=llama3.1:8b
OLLAMA_TIMEOUT=120

ASSISTANT_CONTEXT_CACHE_SECONDS=3600
ASSISTANT_SESSION_TTL=3600
ASSISTANT_ADMIN_SCOPE=true
ASSISTANT_DRIVE_INDEX_TTL=3600
ASSISTANT_DRIVE_SCAN_MAX_SECONDS=12
ASSISTANT_MAX_CONCURRENT=1

# Produkcija: preporučeno Redis za deljenje sesija između PHP workera
# CACHE_STORE=redis
```

---

## Arhitektura (pojednostavljeno)

```
GET /assistant
  → ProjectAssistantAccess::authorize
  → ContextSessionStore::create → buildFresh (jednom)
  → view + context_token

POST /assistant/chat
  → get(context_token) iz keša
  → QuestionRouter → deterministički / kompozit / LLM
  → odgovor (bez novog DB upita u sesiji)

Observer na model → bumpVersion → stara sesija nevažeća
```

### Kompozitna pretraga (npr. „Kako idu betonski radovi?”)

Istovremeno filtrira iz keša: **dinamika** + **ugovori** + **komunikacija** + **izveštaji** (baza; Drive kada bude povezan).

---

## Ključni fajlovi

```
app/Support/ProjectAssistantAccess.php
app/Http/Controllers/ProjectDeadlineAssistantController.php
app/Observers/ProjectAssistantCacheObserver.php
app/Services/ProjectAssistant/
  ProjectDeadlineContextBuilder.php
  ProjectDeadlineAssistantService.php
  ProjectAssistantContextSessionStore.php
  ProjectAssistantQuestionRouter.php
  ProjectAssistantCompositeSearch.php
  ProjectCompositeAnswerBuilder.php
  ProjectUgovaranjeAnswerBuilder.php
  ProjectAssistantKomunikacijaLoader.php
  ProjectAssistantIzvestajiLoader.php
  ProjectDriveDocumentIndexService.php   # delimično
config/assistant.php
resources/views/projects/assistant.blade.php
routes/web.php                           # rute assistant.*
```

---

## Testiranje

1. Ulogovati se kao korisnik sa dozvoljenom ulogom (npr. Koordinator projekta, admin).
2. Otvoriti aktivan projekat → **Asistent projekta**.
3. Probati:
   - „Imamo li dinamiku?” — deterministički pregled verzija
   - „Dinamika iz baze” / „Koje su promene u dinamikama?” — pregled stavki ili istorija izmena
   - „Kako idu betonski radovi?” — kompozitna pretraga
   - Opšte pitanje — zahteva Ollama / OpenAI

Ako chat vrati 503, proveriti da li Ollama radi na `OLLAMA_BASE_URL`.

---

## Sledeći koraci (prioritet)

1. Povezati `ProjectDriveDocumentAnswerBuilder` i `ProjectDriveDocumentIndexService` u `ProjectDeadlineAssistantService` (tip `dokumentacija`).
2. U kompozitnoj pretrazi pozvati `ProjectAssistantIzvestajiMerger` (baza + Drive `4.08.*`).
3. UI za status Drive indeksa i ručno osvežavanje.
4. (Opciono) Redis za `CACHE_STORE` na produkciji.
