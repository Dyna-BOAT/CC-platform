Plan Ugovaranja — Pravila Importa Dinamike Izvođenja

Svrha
- Ovaj dokument opisuje kako radi import fajla "Dinamika izvođenja" kada se pokreće sa strane `Plan ugovaranja`.
- Cilj importa je kreiranje nove verzije stavki u `DinamikaIzvodjenja`, bez automatskog uparivanja sa `PlanUgovaranja`.

Gde se pokreće
- Forma za import je u `resources/views/plan/ugovaranja/filteri.blade.php`.
- Submit ide na rutu `route('dinamika.import')`.
- Kontroler: `app/Http/Controllers/DinamikaIzvodjenjaController.php`.
- Import klasa: `app/Imports/DinamikaIzvodjenjaImport.php`.

Osnovna validacija
- Dozvoljeni formati fajla:
- `xlsx`
- `xls`
- `csv`

Ulazni parametri iz forme
- `project_id`
- `tender_id`
- `user_id`
- `verzija_br`
- `current_path`
- `file`

Pravila verzionisanja
- Import uvek pravi novu verziju dinamike za dati projekat.
- Poslednja verzija se traži po `project_id`.
- Nova verzija je:
- `last_verzija_br + 1`
- ili `1` ako ne postoji prethodni import.

Čuvanje import fajla
- Pre samog importa, fajl se uploaduje na Google Drive.
- Folder:
- `4.0 Izvođenje/4.07 Dinamički planovi/4.07.3 Importi za plan ugovaranja`
- U dinamici se pamte:
- `import_file_name`
- `import_file_google_id`
- `import_date`

Ključno poslovno pravilo
- Import dinamike NE radi automatsko uparivanje sa `PlanUgovaranja`.
- Import samo kreira novu verziju stavki dinamike.
- Ručno uparivanje se radi kasnije kroz UI na strani plana.

Važno pravilo za redove
- Import koristi `WithHeadingRow`, što znači da prvi red mora biti zaglavlje kolona.
- Red se razmatra samo ako sadrži bar jedno od:
- `sifra`
- `sifra_ugovaranja`
- Za kreiranje same stavke dinamike praktično je potrebna `sifra`.
- Ako red nema `sifra`, red se preskače.

Mapiranje kategorija
- Kolona `sifra` se normalizuje:
- trim
- uklanjanje završnih tačaka
- uklanjanje viška razmaka
- Zatim se traži kategorija ovim redom:
- `PodpozicijaRadova`
- `PozicijaRadova`
- `VrstaRadova`
- `GrupaRadova`
- Ako nijedna kategorija nije pronađena, a `sifra` postoji, dinamika i dalje može biti kreirana.

Očekivane kolone
- Glavne kolone:
- `sifra_ugovaranja`
- `sifra`
- `opis_aktivnosti`
- `napomene`
- `cena`

- Datumi:
- `planirani_pocetak`
- `planirani_kraj`
- `datum_ugovaranja`
- `datum_pocetka_radova`
- `datum_kraja_radova`

- Količine i jedinice:
- `kolicina`
- `jedinica_mere`

- Lokacija:
- `lokacija_na_objektu_opis`
- `lokacija_na_objektu_slika`
- `lokacija_pin_x`
- `lokacija_pin_y`

- Izlazna ponuda:
- `vrednost_izlazna_ponuda`

Podržani aliasi zaglavlja
- Za `planirani_pocetak`:
- `planirani početak`
- `pocetak`
- `pocetak_ir`
- `planirani_start`

- Za `planirani_kraj`:
- `planirani kraj`
- `kraj`
- `kraj_ir`
- `planirani_end`

- Za izlaznu ponudu:
- `izlazna_ponuda`
- `vrednost_ponude`
- `ponuda`
- `izlazna`
- `vrednost_izlazne_ponude`

Pravila za datume
- Datumi mogu biti:
- Excel numeričke vrednosti
- string datumi
- U bazi se čuvaju kao `Y-m-d`.

Pravila za cenu
- Kolona `cena` prihvata i lokalni format, npr:
- `2.275.596,78`
- Import normalizuje:
- tačke kao separatore hiljada
- zarez kao decimalni separator

Šta se upisuje u DinamikaIzvodjenja
- `project_id`
- `tender_id`
- `user_id`
- `plan_ugovaranja_id` (ako je prosleđen)
- `sifra`
- `sifra_ugovaranja`
- `grupa_radova_id`
- `vrsta_radova_id`
- `pozicija_radova_id`
- `podpozicija_radova_id`
- `opis_radova` <= `opis_aktivnosti`
- `kolicina`
- `jedinica_mere`
- `pocetak_ir`
- `kraj_ir`
- `potpisivanje_ugovora`
- `realni_pocetak`
- `realni_kraj`
- `napomene`
- `lokacija_na_objektu_opis`
- `lokacija_na_objektu_slika`
- `lokacija_pin_x`
- `lokacija_pin_y`
- `planirana_vrednost_radova` <= `cena`
- `vrednost_radova_izlazna_ponuda`
- `verzija_br`
- `tip_verzije = import`
- `copied_from_id` ako postoji prethodna verzija
- `is_changed` ako postoji prethodna verzija i detektovana promena
- `import_file_name`
- `import_file_google_id`
- `import_date`

Praćenje prethodne verzije
- Ako postoji prethodna verzija za isti projekat:
- traži se prethodna stavka po:
- `project_id`
- `verzija_br`
- `sifra`
- `napomene`
- Ako se pronađe:
- `copied_from_id` pokazuje na prethodni red
- `is_changed` se računa poređenjem bitnih polja

Šta import NE radi
- Ne pravi automatski `PlanUgovaranja`
- Ne radi automatsko uparivanje sa planom
- Ne potvrđuje plan
- Ne menja postojeće plan stavke direktno

Napomena za view/formu
- U `resources/views/plan/ugovaranja/filteri.blade.php` trenutno postoje dva uzastopna otvaranja `<form>` taga za import.
- To izgleda kao markup greška i može praviti nepredvidivo ponašanje u browseru.

Preporučeni minimalni template kolona
- `sifra_ugovaranja`
- `sifra`
- `opis_aktivnosti`
- `planirani_pocetak`
- `planirani_kraj`
- `datum_ugovaranja`
- `datum_pocetka_radova`
- `datum_kraja_radova`
- `kolicina`
- `jedinica_mere`
- `cena`
- `napomene`

Napomene za developere
- Ako menjate pravila importa, proverite oba mesta:
- `app/Http/Controllers/DinamikaIzvodjenjaController.php`
- `app/Imports/DinamikaIzvodjenjaImport.php`
- Ako korisnici prijavljuju da se redovi ne uvoze:
- prvo proveriti da li postoji `sifra`
- zatim proveriti zaglavlja kolona
- zatim proveriti format datuma i cene

Kontakt
- Ako treba, sledeći korak može biti dodavanje gotovog Excel template-a za korisnike.
