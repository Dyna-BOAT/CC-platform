# Panel za Dinamiku Izvođenja

## Opis

Kompletan sistem za upravljanje dinamikom izvođenja radova po projektima sa integracijom kategorija radova iz baze podataka.

## Glavne Funkcionalnosti

### ✅ 1. Upravljanje po Projektima
- Lista svih projekata sa osnovnim informacijama
- Pristup panelu dinamike za svaki projekat
- Povezano sa tenderima i lokacijama

### ✅ 2. Verzionisanje Dinamike
- Podrška za multiple verzije dinamike po projektu
- Kreiranje nove verzije na osnovu postojeće
- Prikaz poslednje verzije automatski
- Prebacivanje između verzija

### ✅ 3. Kategorije Radova
Integrisano sa 4 nivoa kategorija iz baze:
- **Grupa radova** (obavezno)
- **Vrsta radova** (opciono)
- **Pozicija radova** (opciono)
- **Podpozicija radova** (opciono)

### ✅ 4. Polja za Stavke Dinamike

**Osnovna polja:**
- Šifra ugovaranja (obavezno)
- Opis radova
- Napomene

**Kategorije:**
- Grupa / Vrsta / Pozicija / Podpozicija radova

**Vremenski okvir:**
- Početak IR (planiran)
- Kraj IR (planiran)
- Realni početak
- Realni kraj

**Finansije:**
- Planirana vrednost radova

**Status:**
- Planirano / U toku / Završeno / Odloženo

### ✅ 5. Export u Excel
- Generisanje Excel fajla sa svim podacima
- Formatiran header
- Naziv fajla: `Dinamika_Izvodjenja_{Projekat}_v{Verzija}_{Datum}.xlsx`
- Podaci uključuju sve kategorije i vremenske okvire

### ✅ 6. CRUD Operacije
- **Dodavanje** novih stavki dinamike
- **Izmena** postojećih stavki
- **Brisanje** stavki sa potvrdom
- **Pregled** svih stavki u tabeli

## Struktura

### Fajlovi

**Controller:**
```
app/Http/Controllers/Dinamika/DinamikaIzvodjenjaController.php
```

**Model:**
```
app/Models/DinamikaIzvodjenja.php (ažuriran)
```

**Export:**
```
app/Exports/DinamikaIzvodjenjaExport.php
```

**Views:**
```
resources/views/dinamika/panel/
├── index.blade.php (lista projekata)
├── manage.blade.php (glavni panel)
└── form.blade.php (forma za dodavanje/izmenu)
```

**Migration:**
```
database/migrations/2026_01_15_000001_add_sifra_ugovaranja_to_dinamika_izvodjenja.php
```

### Rute

```php
// Lista projekata
GET /dinamika

// Panel za upravljanje
GET /dinamika/project/{project}?verzija={broj}

// CRUD operacije
POST   /dinamika/project/{project}
PUT    /dinamika/project/{project}/stavka/{dinamika}
DELETE /dinamika/project/{project}/stavka/{dinamika}

// Verzionisanje
POST /dinamika/project/{project}/new-version

// Export
GET /dinamika/project/{project}/export/{verzija}
```

## Korišćenje

### 1. Pristup Panelu

Sa kontrolnog panela ili navigacije:
- Kliknite na "Dinamika izvođenja"
- Izaberite projekat iz liste

### 2. Dodavanje Stavki

1. Kliknite "Dodaj stavku"
2. Popunite obavezna polja:
   - Šifra ugovaranja
   - Grupa radova
3. Opciono dodajte:
   - Vrstu, poziciju, podpoziciju
   - Opise i napomene
   - Datume i vrednosti
4. Kliknite "Sačuvaj"

### 3. Izmena Stavki

1. Kliknite na ikonu olovke (✏️) pored stavke
2. Izmenite željene podatke
3. Kliknite "Ažuriraj"

### 4. Kreiranje Nove Verzije

1. Kliknite "Kreiraj novu verziju"
2. Potvrdi akciju
3. Nova verzija se kreira sa svim stavkama iz trenutne verzije
4. Možete je dalje uređivati

### 5. Export u Excel

1. Izaberite verziju koju želite da exportujete
2. Kliknite "Export u Excel"
3. Fajl se automatski preuzima

## Permissions

Panel je dostupan korisnicima sa ulogama:
- admin
- superadmin
- izvrsni direktor
- tehnicki direktor
- direktor
- Project Manager
- Koordinator projekta
- Referent tehnicke pripreme

## Baza Podataka

### Tabela: dinamika_izvodjenjas

**Nove kolone:**
- `sifra_ugovaranja` (string, nullable)
- `podpozicija_radova_id` (bigint, nullable, foreign key)

**Postojeće kolone:**
- project_id
- tender_id
- user_id
- grupa_radova_id
- vrsta_radova_id
- pozicija_radova_id
- opis_radova
- napomene
- pocetak_ir
- kraj_ir
- realni_pocetak
- realni_kraj
- status_aktivnosti
- planirana_vrednost_radova
- verzija_br

## Tehnički Detalji

### Export Excel

Export koristi `maatwebsite/excel` paket sa:
- `WithHeadings` - Header kolone
- `WithMapping` - Formatiranje podataka
- `WithStyles` - Stilizovanje
- `WithTitle` - Naziv sheet-a

### Verzionisanje

- Verzije se broje od 1
- Svaka nova verzija kopira sve stavke iz odabrane verzije
- User koji kreira verziju se beleži
- Timestamp kreacije se čuva

### Validacija

Sva obavezna polja su validirana:
- `sifra_ugovaranja` - required, string, max 255
- `grupa_radova_id` - required, exists in grupa_radovas
- Sva ostala polja su opciona ali tipski validirana

## Migracija

Pokrenite migraciju:

```bash
php artisan migrate
```

## Testiranje

1. Pristupite /dinamika
2. Izaberite projekat
3. Dodajte nekoliko stavki
4. Testirajte export
5. Kreirajte novu verziju
6. Testirajte izmenu i brisanje

## Budući Razvoj

Moguća proširenja:
- Import Excel fajlova
- Gant chart prikaz
- Povezivanje sa planom ugovaranja
- Automatsko generisanje izveštaja
- Email notifikacije za rokove
- Kalendar prikaz aktivnosti
