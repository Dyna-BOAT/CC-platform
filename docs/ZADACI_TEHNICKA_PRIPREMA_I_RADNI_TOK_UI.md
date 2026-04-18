# Zadaci: tehnička priprema i radni tok kroz UI (dugmad / linkovi)

Ovaj dokument sumira **šta tehnička priprema (IT / dev)** treba da obezbedi pre produkcije, i **koje su glavne radne tačke** koje korisnik pokreće preko dugmadi ili linkova u aplikaciji. Bazirano na `routes/web.php`, navigaciji (`resources/views/layouts/navigation.blade.php`) i ključnim modulima.

---

## 1) Tehnička priprema (zadaci za IT / devops / developera)

| # | Zadatak | Šta treba uraditi / proveriti | Zašto |
|---|---------|-------------------------------|-------|
| 1 | Okruženje (`.env`) | `APP_URL`, `APP_ENV`, `APP_DEBUG`, `APP_KEY`, vremenska zona, locale | Ispravni URL-ovi, keš, sigurnost |
| 2 | Baza aplikacije (MySQL/MariaDB) | konekcija, migracije, seed ako postoji, backup politika | stabilan rad portala |
| 3 | Eksterni SQL Server (finansije) | `DB_FIN_*` host/port/baza/korisnik, enkripcija, firewall do web servera, `LoginTimeout` u `config/database.php` | stranica Finansije ne sme da “visi” na 504 |
| 4 | PHP ekstenzije | `pdo_sqlsrv` (ako se koristi finansijski SQL Server), `gd`/`intl` po potrebi, upload limiti | importi, slike, SQL |
| 5 | Web server (Nginx) | `client_max_body_size`, timeout-i za duge upite, HTTPS | upload IFC / dokumenata |
| 6 | PHP-FPM / worker | restart posle deploy-a, `opcache`, broj procesa | primena config izmene |
| 7 | Laravel keš | `php artisan config:cache` (kad je spremno za prod) | izbegavanje zastarelih env vrednosti |
| 8 | Skladište fajlova | `storage:link`, diskovi (`public`/`local`/S3 ako postoji), prava na `storage/` i `bootstrap/cache` | upload/download |
| 9 | Google Drive integracija | OAuth redirect URI, kredencijali, servisni nalog ako postoji, kvote | dokumentacija projekta |
| 10 | Gmail / Google user OAuth | rute `google/redirect-user`, `google/callbackOut` ispravno registrovane u Google Cloud | notifikacije / povezivanje naloga |
| 11 | Redovi / scheduler (ako se koriste) | `queue:work`, `supervisor`, `cron` za `schedule:run` | asinhroni poslovi |
| 12 | Mejl (SMTP) | `.env` mail drajver, test slanja | upiti, alarmi, obaveštenja |
| 13 | Front-end build (Vite) | `npm ci` / `npm install`, `npm run build`, verzionisanje `public/build` | novi JS/CSS u produkciji |
| 14 | IFC / WASM | `public/js/web-ifc*.wasm` na očekivanoj putanji, keširanje statike | 3D pregledač |
| 15 | Docker (ako se koristi) | mreža kontejnera ka LAN SQL Serveru, `ip_forward`, NAT/FORWARD pravila, DOCKER-USER | konekcije iz kontejnera |
| 16 | Bezbednost | HTTPS, `SESSION_*`, CSRF, rate limit gde treba, ACL za finansije (`CheckFinanceAccess`) | kontrola pristupa |
| 17 | Monitoring | logovi (Laravel + Nginx), alerting na 5xx i sporost | brza dijagnostika |
| 18 | Backup / DR | baza + `storage` + konfiguracija | oporavak |

---

## 2) Rad na portalu – glavne UI tačke (dugmad / linkovi po modulima)

Napomena: u pojedinim ekranima postoji **mnogo** formi; ovde su navedene **ulazne tačke** i najčešći radni zadaci. Detalji unutar ekrana prate iste nazive akcija na formama.

### 2.1 Globalno (svi ulogovani)

| # | Gde u UI | Akcija | Šta korisnik postiže |
|---|----------|--------|----------------------|
| G1 | Navigacija (mobilni meni) | **Kontrolni panel** | ulaz na `dashboard` |
| G2 | Navigacija | **Upravljaj nalogom** | profil, lozinka |
| G3 | Navigacija | **Log Out** | odjava |
| G4 | Navigacija | **Notifikacije** (dropdown) | pregled, označi pročitano / nepročitano, “Vidi sve” |
| G5 | Navigacija | **Tema** (🌙) | promena tamnog/svetlog prikaza (lokalno u browseru) |

### 2.2 Projekat – gornja traka (kada postoji `$project`)

| # | Dugme / link | Ruta (ime) | Namena |
|---|--------------|------------|--------|
| P1 | **Plan (pod)ugovaranja** | `plan-ugovaranja-projekta` | planiranje i praćenje ugovaranja za projekat (uloge ograničavaju vidljivost) |
| P2 | **Dinamika izvođenja** | `dinamika.manage` | upravljanje dinamikom; ako nema unet plan, klik blokira alertom |
| P3 | **Matrica komunikacije** | `projects.communication-plan` | plan komunikacije za projekat |
| P4 | **Finansije** (uloge) | `finances.finansijskiPresek` | finansijski presek projekta (SQL Server) |
| P5 | **Tenderska dokumentacija** (ako postoji odobrena ponuda) | `tender.folder` | ulaz u Drive folder tendra |
| P6 | **Dokumentacija** | `projects.folder` | pregled foldera/dokumenata projekta na Drive-u |
| P7 | **← Nazad** | `history.back()` | povratak u browser istoriji |
| P8 | **Breadcrumb segmenti** | `projects.folder` / `tender.folder` | skok na viši nivo u stablu foldera |

### 2.3 Projekat – ekran “koren” dokumentacije (`projects.show`)

| # | Dugme / akcija | Namena (radni zadatak) |
|---|----------------|------------------------|
| D1 | **Dodaj dokument** (modal) | priprema upload forme |
| D2 | **Upload na Google Drive** (submit u modalu) | slanje fajlova na Drive (`google.upload`) |
| D3 | **Dodaj šemu dokumentacije** | kreiranje strukture foldera (`structure.create`) |
| D4 | **Ažuriranje ugovaranja** (uloge) | ulaz u modul podugovaranja (`plan.podugovaranja.index`) |
| D5 | **Ažuriranje plana podugovaranja** (uloge) | plan po fazama (`plan.podugovaranja.plan`) |
| D6 | **Vidi sva obaveštenja** (po folderu) | pregled istorije obaveštenja za folder |
| D7 | **Napravi obaveštenje** → **Sačuvaj** | kreiranje alarma (`alarms.store`) za folder |

### 2.4 Dinamika izvođenja (`/dinamika/project/{project}`)

| # | Tipična akcija | Namena |
|---|----------------|--------|
| DN1 | Unos / izmena stavki | vođenje dinamike po verzijama |
| DN2 | Potvrda verzije | zaključavanje verzije (`dinamika.confirmVersion`) |
| DN3 | Novi export / import | rad preko `dinamika.export`, `dinamika-import` (posebna ruta) |
| DN4 | Plan fajlovi | upload plan dokumenata (`dinamika.plan-files.upload`) |

*(Detaljna dugmad su u Blade šablonima modula; backend rute su u `routes/web.php` prefiks `dinamika`.)*

### 2.5 Plan nabavke (`plan-nabavka/project/{project}`)

| # | Akcija | Namena |
|---|--------|--------|
| NB1 | Preuzimanje šablona | `plan-nabavka.template.download` |
| NB2 | Import Excel/CSV | `plan-nabavka.import` |
| NB3 | Ažuriranje stavki / potvrda verzije | `plan_nabavkas.update`, `plan-nabavka.confirmVersion` |

### 2.6 Nabavke – nalozi (`nabavke/*`)

| # | Akcija | Namena |
|---|--------|--------|
| N1 | Kreiranje / izvoz naloga | `nabavke.nalog.export` |
| N2 | Evidencija računa, otpremnica, status | rute `nabavke.nalog.*` |

### 2.7 Tenderi i ponude

| # | Akcija | Namena |
|---|--------|--------|
| T1 | Lista tendera | `tenders.index` |
| T2 | Folder tendra, upload/brisanje | `tenders.folder`, `tenders.file.upload`, `tenders.file.delete` |
| T3 | Lista upita ponuda | `lista-upita-ponuda` |
| T4 | Slanje upita | `upit.sendMail`, `projects.sendUpitPonuda` |
| T5 | Analiza ponuda | `analiza.ponuda`, upload, saglasnosti, odobrenja (`ponude.odobri`) |

### 2.8 Finansije (lista + projekat)

| # | Akcija | Namena |
|---|--------|--------|
| F1 | **Finansije** (lista projekata) | `finances.finansije` |
| F2 | **Finansijski presek** po projektu | `finances.finansijskiPresek` |

### 2.9 Situacije (fakture / izlazna)

| # | Akcija | Namena |
|---|--------|--------|
| S1 | Ulazne fakture po projektu | `lista-faktura-ulazna` |
| S2 | Izlazna situacija | `lista-situacija-izlazna`, generisanje fakture `situacija.izlazna.generateInvoice` |

### 2.10 IFC / 3D pregled (`/model/{project}/ifc-preview`)

Ovo je **viewer u JS-u** (toolbar), ne Laravel dugmad:

| # | Kontrola | Namena |
|---|----------|--------|
| I1 | **Pick** | izbor elementa, info |
| I2 | **Measure** | merenje |
| I3 | **Pan** | pomeranje scene |
| I4 | **Section** | sečenje modela |
| I5 | **Clash** | izbor modela A/B, **Run / Clear / Export**, opcije (soft mm, group mm, precizno v2, spojnice), izolacija |
| I6 | **Modeli** (debug) | fokus / izolacija modela, dijagnostika poravnanja |
| I7 | Kopiranje ref / dimenzija / merenja | pomoć pri radu u terenu / izveštajima |

### 2.11 Uputstva (sabloni i procesi)

| # | Stranica | Namena |
|---|----------|--------|
| U1 | `uputstvo.index` i podstranice | interna dokumentacija korisnika |
| U2 | `uputstvo.template.download` | preuzimanje šablona iz `storage/public/sabloniIzvodjenje` |

### 2.12 Admin / šifrarnici

| # | Modul | Namena |
|---|-------|--------|
| A1 | Korisnici i uloge | `admin.users.index`, dodela uloga |
| A2 | Pravila pristupa | `admin.access-rules.index` |
| A3 | Pretplate na notifikacije | `admin.notifications.subscriptions` |
| A4 | Kategorije radova (šifarnik) | `kategorije.*` rute za CRUD |
| A5 | Partner meta | `admin.partners.meta.*` |

---

## 3) Kako koristiti ovaj dokument

- **Tehnička priprema (tabela 1)** služi kao checklist pred produkcijom i pred uvođenje novog okruženja (staging/prod).
- **Radni tok UI (tabela 2)** služi kao “mapa posla” za obuku korisnika: od navigacije projekta do ključnih modula (dokumentacija, dinamika, tender, finansije, IFC).

Ako želiš, sledeći korak je da se tabela 2 proširi do **nivoa svakog ekrana posebno** (npr. posebno za `dinamika.manage` i `plan-nabavka`) uz screenshot-e – to zahteva prolazak kroz konkretne Blade fajlove po modulu.
