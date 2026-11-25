# Realizacija: predmer → analiza → predlog ugovora

Korisničko uputstvo (**Predmer, analiza ponuda i predlog na saglasnost**): `/uputstvo/realizacija-predmer-analiza-ugovor`.

Mapa toka od prihvaćene **izlazne** tenderske ponude do predloga ugovora podizvođača, uz praćenje količina u Ganttu / GK / situacijama.

## Lanac dokumenata

| Korak | Dokument | Izvor | Gate |
|---|---|---|---|
| A | Predmer / predračun / ZIP | `TenderPonuda.prihvacena=da` → `OfferComparisonIzlaznaDraft` / Drive `Ponuda_n` | Faza 1 uvoz |
| B | Ulazna ponuda + saglasnost | `ListaPonuda` / `PonudaDokument` | Odobrenje |
| C | Čekiranje parametara pred predlog | `plan_ugovaranja_doc_checks` | Sve required = `ok` ili `ne_vazhi`+napomena |
| D | Predlog ugovora (upload Drive) | `plan_ugovaranjas.predlog_ugovaranja` | Samo posle C |
| E | Ugovor podizvođača | `UgovorPodizvodjac` | Posle D |

## Faza 0 — Čekiranje parametara

- Servis: `PlanUgovaranjaDocCheckService`
- UI: dugme **Čekiranje parametara** na stavci plana (`plan/ugovaranja`)
- Default: sistem auto-označava ispunjene parametre; korisnik može da promeni
- Potvrda snima snapshot + `doc_check_confirmed_at`
- Upload predloga je disabled dok `allRequiredPassed()` nije true (UI + `PlanUgovaranjaController::store`)

## Faza 1 — Uvoz BOQ iz izlazne

- Resolver: `IzlaznaPonudaBoqResolver`
- Akcija: **Uvezi iz izlazne** na plan ugovaranja projekta
- Kopija fajlova u `predmer_local/{project_id}`
- Parsiranje: `PredmerPrepareForAiService::prepare` → draft (`status=draft`, veza `tender_ponuda_id`)
- Potvrda: postojeći predmer-prepare tok

## Faza 2 — Analiza paketa (realizacija)

- Link **Analiza paketa (realizacija)** → `offer-comparison.create?project_id&tender_id&predmer_projekat=1`
- Preferira uvezeni projektni Excel iz `predmer_local` (meta `predmer_source=project_izlazna_boq`)
- Fallback: dokumenti finalne verzije tendera (kao ranije)

## Faza 3 — Prefill + predlog

- Prefill u modalu čekiranja parametara: partner, PIB, vrednost, valuta, grupa, predmet
- Upload predloga u Drive folder `…/Predlog ugovora` tek posle prolaska čekiranja parametara

## Faza 4 — Gantt / GK / situacije

- Import količina iz odobrene: `importGkKolicinaFromOdobrenaPonuda` → `ugovor_gk_kolicinas`
- Gantt payload: `buildGanttGkKolicinaByUgovorId`, realizacija po mesecu, situacije kooperanata
- Isti izvor pozicija (predmer / odobrena) služi za praćenje ugovorene vs izvedene količine

## Rute

- `GET/POST plan-ugovaranja-projekta/{project}/plan/{plan}/doc-check`
- `GET projekat/{project}/izlazna-boq`
- `POST projekat/{project}/izlazna-boq/import`

## Migracije

- `2026_11_25_140000_create_plan_ugovaranja_doc_checks_table`
- `2026_11_25_141000_add_tender_ponuda_id_to_predmer_prepare_drafts`
