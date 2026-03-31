Plan Ugovaranja — README

Svrha
- Kratki opis: model `PlanUgovaranja` predstavlja stavke plana ugovaranja na projektu (grupa/vrsta/pozicija, datumi, vrednosti, napomene, veze ka dokumentima i dinamici).

Ključna polja
- `project_id`, `user_id`
- `grupa_radova_id`, `vrsta_radova_id`, `pozicija_radova_id`
- `opis`, `napomene`
- `pocetak_ir`, `kraj_ir`, `potpisivanje_ugovora`
- `vrednost_radova`, `sifra`, `sifra_ugovaranja`
- `verzija_dinamike_br`

Relacije
- `dinamike()` → `DinamikaIzvodjenja` (one-to-many)
- `grupaRadova()`, `vrstaRadova()`, `pozicijaRadova()`
- `files()` → `PlanUgovaranjaFile` (dokumenti: `odobrena_ponuda`, `analiza`, `ponuda`)
- `ugovoriPodizvodjaca()` → `UgovorPodizvodjac`

Bitne metode / pravila
- `createIfHasSifra(array $data)` — nova centralizovana tvornička metoda. Kreira model samo ako polje `sifra_ugovaranja` postoji i nije prazno. Vraća `null` ako je kreiranje preskočeno.
- `popuniAktivnosti()` — popunjava polja plana na osnovu povezanih dinamika.

Ko kreira planove
- Import: `app/Imports/DinamikaIzvodjenjaImport.php` — koristi `createIfHasSifra` i kreira Plan samo kada red sadrži `sifra_ugovaranja`.
- UI/controller: `app/Http/Controllers/PlanUgovaranjaController::store` — sada koristi `createIfHasSifra` (ili preskače kreiranje) kako bi se poštovalo pravilo.
- Sinhronizacija iz dinamike: `DinamikaIzvodjenjaController::syncToPlanUgovaranja` — automatsko kreiranje planova onemogućeno (skippuje i loguje). Time se sprečava da potvrđivanje/kreiranje verzije dinamike neželjeno generiše nove planove.

Dokumenti i valuta
- Upload dokumenta čuva zapis u `PlanUgovaranjaFile`. Postoji kontroler `PlanUgovaranjaController::uploadDocument` i `downloadDocument` / `deleteDocument`.
- Postoji metoda `updateDocumentCurrency` i odgovarajući PATCH route za uređivanje `currency` vrednosti fajla.
- TODO: dodati `currency` u `$fillable` modela `PlanUgovaranjaFile` (trenutno pending).

Napomene za developere
- Pravilo: Planovi se kreiraju SAMO kad postoji `sifra_ugovaranja`. Ako imate posebne slučajeve, koristite `PlanUgovaranja::createIfHasSifra()` ili promenite logiku centralno u modelu.
- Logovanje: preskočene kreacije i sinkronizacije se loguju (`Log::info`) radi audit-a.
- Gde gledati kada se plan pojavi neočekivano: pretražite pozive ka `create()` u repo-u ili proverite logove za poruke o preskakanju.

Brzi primer (korišćenje tvorničke metode)
- `\App\Models\PlanUgovaranja::createIfHasSifra($data);` — koristi se umesto `create($data)`.

Kontakt
- Ako treba dodatna dokumentacija (ER dijagram, polja baze, migracije), recite pa dodajem.
