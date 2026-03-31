# 📋 TENDERSKI PROCES I UPRAVLJANJE PROJEKTIMA

## 🎯 Pregled Sistema

Sistem za upravljanje tenderskim procesima i projektima omogućava kompletnu kontrolu od prijave tendera do realizacije projekta. Ovaj dokument opisuje sve korake i funkcionalnosti.

---

## 📂 DODAVANJE PROJEKATA NA LISTU

### Metoda 1: Kreiranje Novog Projekta

#### Korak 1: Pristup Formi
- Idite na **Dashboard** → **Projekti**
- Kliknite dugme **"+ Novi Projekat"**

#### Korak 2: Osnovni Podaci
Popunite sledeća polja:

**OBAVEZNO:**
- ✅ **Naziv projekta** - Pun naziv projekta
- ✅ **Investitor** - Izaberite investitora iz liste ili dodajte novog
- ✅ **Status** - Izaberite status projekta:
  - U pripremi
  - Aktivno
  - Završeno
  - Otkazano
  - Na čekanju

**OPCIONO:**
- Lokacija projekta
- Opis projekta
- Vrednost projekta
- Početak realizacije
- Planirani završetak
- Napomene

#### Korak 3: Folder Struktura
Sistem automatski kreira Google Drive folder strukturu:
```
Projekat_Naziv/
├── 1.0 Administracija/
│   ├── 1.01 Tender/
│   ├── 1.02 Ugovori sa investitorom/
│   ├── 1.03 Dozvole i Saglasnosti/
│   ├── 1.04 Ugovori/
│   │   └── Podizvođači/
│   └── 1.10 Ponude/
│       ├── 1.10.1 Zahtev za ponudu ( poslato kooperantima )/
│       └── 1.10.2 Ulazne ponude ( od kooperanata )/
├── 2.0 Projekat/
├── 3.0 Izvodjenje/
├── 4.0 Situacije/
└── 5.0 Arhiva/
```

#### Korak 4: Dodeljene Osobe
- Izaberite **Rukovodioca projekta**
- Dodajte članove tima (opciono)

#### Korak 5: Potvrda
- Kliknite **"Sačuvaj Projekat"**
- Projekat se dodaje na listu projekata

---

### Metoda 2: Konverzija iz Tendera

Kada se tender dobije, možete ga pretvoriti u projekat:

1. Idite na **Tenderi**
2. Pronađite tender koji je dobijen
3. Kliknite **"Konvertuj u Projekat"**
4. Sistem automatski prenosi:
   - Naziv tendera → Naziv projekta
   - Naručilac → Investitor
   - Vrednost ponude → Vrednost projekta
   - Sve dokumente iz tendera

---

## 🏛️ TENDERSKI PROCES

### 1️⃣ PRIJAVLJIVANJE TENDERA

#### Dodavanje Novog Tendera

**Pristup:**
- Dashboard → **Tenderi** → **"+ Novi Tender"**

**Osnovni Podaci:**
- **Naziv tendera** ✅
- **Naručilac/Investitor** ✅
- **Tip tendera:**
  - Javna nabavka
  - Direktna pogodba
  - Interni poziv
  - Drugi
- **Status tendera:**
  - U pripremi
  - Podnet
  - U ocenjivanju
  - Dobijen
  - Izgubljen
  - Odbijen

**Rokovi:**
- Rok za prijavu/predaju
- Datum otvaranja ponuda
- Planirani početak radova

**Finansijski Podaci:**
- Procenjena vrednost
- Vrednost naše ponude
- Garancija (ako je potrebna)

**Dokumentacija:**
- Upload tenderske dokumentacije
- Upload naše ponude
- Dodatni dokumenti

#### Korak 2: Praćenje Tendera
- Tenderi se automatski sortiraju po statusu
- Filtriranje po:
  - Status
  - Naručilac
  - Datum
  - Vrednost

---

### 2️⃣ SLANJE UPITA KOOPERANTIMA

#### Kreiranje Zahteva za Ponudu

1. Otvori tender → **"Pošalji Upit"**
2. Izaberi kooperante iz liste:
   - Pretraga po nazivu
   - Filter po tipu partnera
   - Multi-select za grupno slanje

3. Kreiraj email:
   ```
   Predmet: Zahtev za ponudu - [Naziv Tendera]
   
   Poštovani,
   
   U prilogu vam dostavljamo zahtev za ponudu za projekat:
   [Naziv projekta/tendera]
   
   Rok za dostavljanje ponude: [Datum]
   
   Detalji u prilogu.
   
   Srdačan pozdrav,
   [Vaš potpis]
   ```

4. Priloži dokumente:
   - Tenderska dokumentacija
   - Predmer radova
   - Tehnička specifikacija
   - Uslovi

5. Klikni **"Pošalji"**

#### Upload Fajlova
Automatski se čuvaju u:
```
1.0 Administracija/1.10 Ponude/
└── 1.10.1 Zahtev za ponudu ( poslato kooperantima )/
```

---

### 3️⃣ PRIJEM PONUDA OD KOOPERANATA

#### Dodavanje Ponude

**Način 1: Ručno Unošenje**
1. Projekat → **Lista Ponuda** → **"Dodaj Ponudu"**
2. Popuni:
   - Kooperant ✅
   - Grupa radova ✅
   - Vrsta radova
   - Pozicija radova
   - Vrednost ponude ✅
   - Datum prijema
   - Rok važenja ponude
   - Status ponude:
     - Pristigla
     - U razmatranju
     - Odobrena
     - Odbijena

**Način 2: Excel Import**
1. Klikni **"Import iz Excela"**
2. Odaberi fajl sa ponudama
3. Mapiranje kolona:
   - Kooperant → Kolona A
   - Grupa radova → Kolona B
   - Vrednost → Kolona C
4. Klikni **"Uvezi"**

#### Upload Dokumentacije
Sistem automatski čuva u:
```
1.0 Administracija/1.10 Ponude/
└── 1.10.2 Ulazne ponude ( od kooperanata )/
```

#### Pregled i Analiza Ponuda

**Filteri:**
- Po kooperantu
- Po grupi radova
- Po vrednosti
- Po statusu

**Sortiranje:**
- Najniža vrednost
- Najviša vrednost
- Datum prijema
- Kooperant

**Analiza:**
- Klikni **"Analiza Ponuda"**
- Vidi poređenje po:
  - Grupi radova
  - Kooperantima
  - Vrednostima
- Export u Excel

---

### 4️⃣ ODOBRAVANJE PONUDA

#### Proces Odobravanja

1. **Selekcija Ponuda:**
   - Pregledaj sve primljene ponude
   - Uporedi vrednosti
   - Proveri uslove

2. **Označi kao Odobrenu:**
   - Otvori ponudu
   - Klikni **"Odobri Ponudu"**
   - Potvrdi akciju

3. **Status se Menja:**
   - Oznaka "Finalna" ✅
   - Boja pozadine → Zelena
   - Automatski prelazi u Plan Ugovaranja

4. **Ostale Ponude:**
   - Klikni **"Odbij Ponudu"**
   - Navedi razlog (opciono)
   - Obavesti kooperanta (opciono)

---

### 5️⃣ FORMIRANJE PLANA UGOVARANJA

#### Automatski Prenos

Kada se ponuda odobri:
1. Automatski se kreira stavka u **Plan Ugovaranja**
2. Prenose se:
   - Kooperant
   - Grupa radova
   - Vrsta radova
   - Pozicija radova
   - Vrednost radova
   - Link na ponudu

#### Ručno Dodavanje

1. Projekat → **Plan Ugovaranja**
2. Klikni **"Dodaj Stavku"**
3. Popuni:
   - Grupa radova ✅
   - Vrsta radova
   - Pozicija radova
   - Kooperant
   - Vrednost radova
   - Krajnji datum odobrenja podizvođača
   - Početak izvođenja
   - Kraj izvođenja
   - Potpisivanje ugovora
   - Status:
     - Nije ugovoreno
     - U toku ugovaranja
     - Ugovoreno

4. Upload Dokumenata:
   - **Predlog ugovaranja** (svi korisnici)
   - **Ugovor** (samo Rukovodilac pravne službe)

---

### 6️⃣ PRIPREMA I UPLOAD UGOVORA

#### Upload Predloga Ugovaranja

1. Plan Ugovaranja → Pronađi stavku
2. U koloni **"Predlog ugovaranja"**:
   - Klikni **"Choose File"**
   - Odaberi dokument
   - Klikni **"Sačuvaj izmene"**

**Automatsko Čuvanje:**
```
1.0 Administracija/1.10 Ponude/
└── 1.10.2 Ulazne ponude ( od kooperanata )/
    └── [timestamp]_naziv_fajla.pdf
```

**Prikaz:**
- Pojavljuje se link **"Pogledaj predlog"**
- Direktan link na Google Drive

#### Upload Ugovora (Samo Pravna Služba)

**Dozvoljene Uloge:**
- ✅ Rukovodilac pravne službe
- ✅ Admin

**Proces:**
1. Plan Ugovaranja → Pronađi stavku
2. **VAŽNO:** Mora biti unet **Kooperant**
3. U koloni **"Ugovor"**:
   - Klikni **"Choose File"**
   - Odaberi ugovor
   - Klikni **"Sačuvaj izmene"**

**Automatsko Čuvanje:**
```
1.0 Administracija/1.04 Ugovori/
└── Podizvođači/
    └── [timestamp]_naziv_ugovora.pdf
```

**Sistem:**
- Povezuje ugovor sa kooperantom (PoslovniPartner)
- Čuva Google File ID
- Prikazuje link **"Pogledaj ugovor"**
- Datum upload-a

**Greške:**
- ❌ Ako kooperant nije unet → Crvena poruka: "Morate uneti kooperanta pre upload-a ugovora!"
- ❌ Ako kooperant ne postoji u bazi → Crvena poruka: "Kooperant '[naziv]' ne postoji u bazi!"

---

### 7️⃣ DINAMIKA IZVOĐENJA

#### Povezivanje sa Planom Ugovaranja

1. **Kreiranje Dinamike:**
   - Projekat → **Dinamika Izvođenja**
   - Dodaj stavke ručno ili importuj

2. **Povezivanje:**
   - Polje **"Šifra ugovaranja"** ✅
   - Automatsko mapiranje na Plan Ugovaranja

3. **Sinhronizacija sa Planom:**
   - Prilikom kreiranja nove verzije
   - Prilikom potvrđivanja verzije
   - Checkbox: **"Ažuriraj Plan Ugovaranja"** (podrazumevano ON)

**Šta se sinhronizuje:**
- ✅ **Početak izvođenja** → Min(pocetak_ir) iz dinamike
- ✅ **Kraj izvođenja** → Max(kraj_ir) iz dinamike
- ✅ **Napomene** → Spojene napomene (separator: " | ")

**Filter:**
- Sinhronizuju se samo stavke gde je `sifra_ugovaranja` popunjena

---

## 📊 IZVEŠTAJI I PREGLEDI

### Lista Projekata
- Prikaz svih projekata
- Statusi sa bojama
- Brzi pristup svim sekcijama

### Dashboard Projekta
- Pregled ključnih informacija
- Statistika:
  - Ukupna vrednost
  - Broj kooperanata
  - Broj odobrenih ponuda
  - Status ugovaranja
- Direktni linkovi na:
  - Ponude
  - Plan Ugovaranja
  - Dinamika Izvođenja
  - Dokumentacija

### Export Mogućnosti
- Excel export:
  - Lista ponuda
  - Plan ugovaranja
  - Dinamika izvođenja
- PDF export (u pripremi)

---

## 🔐 ULOGE I DOZVOLE

### Admin
- ✅ Pun pristup svim funkcijama
- ✅ Upravljanje korisnicima
- ✅ Upload svih dokumenata

### Rukovodilac Projekta
- ✅ Upravljanje projektom
- ✅ Dodavanje ponuda
- ✅ Plan ugovaranja
- ✅ Dinamika izvođenja
- ✅ Upload predloga ugovaranja
- ❌ Upload ugovora (samo pravna služba)

### Rukovodilac Pravne Službe
- ✅ Pregled svih projekata
- ✅ **Upload i zamena ugovora sa podizvođačima**
- ✅ Upravljanje ugovorima

### Clan Tima
- ✅ Pregled dodeljenih projekata
- ✅ Unos podataka
- ❌ Odobravanje ponuda
- ❌ Upload ugovora

---

## 🛠️ ČESTE GREŠKE I REŠENJA

### Problem: Ugovor se ne prikazuje nakon upload-a

**Uzrok:** Kooperant nije unet ili ne postoji u bazi

**Rešenje:**
1. Proverite da li je polje **"Nominovani Kooperant"** popunjeno
2. Proverite da li kooperant postoji u **Poslovni Partneri**
3. Ako ne postoji, dodajte ga prvo:
   - Dashboard → **Poslovni Partneri** → **"+ Novi"**
4. Osvežite stranicu (F5)
5. Link bi trebalo da se prikaže

### Problem: Ponuda nije dostupna u Planu Ugovaranja

**Uzrok:** Ponuda nije označena kao "Finalna"

**Rešenje:**
1. Idite na **Lista Ponuda**
2. Pronađite ponudu
3. Kliknite **"Odobri Ponudu"**
4. Status → **Odobrena**
5. Osvežite Plan Ugovaranja

### Problem: Dinamika se ne sinhronizuje sa Planom

**Uzrok:** Polje "sifra_ugovaranja" nije popunjeno

**Rešenje:**
1. Otvori stavku dinamike
2. Popuni polje **"Šifra ugovaranja"**
3. Potvrdi verziju sa checkboxom **"Ažuriraj Plan Ugovaranja"** ✅

---

## 📞 PODRŠKA

Za dodatna pitanja i tehničku podršku:
- Email: support@structura.rs
- Dokumentacija: [interni link]
- Video tutorijali: [link]

---

**Verzija:** 1.0  
**Datum:** 16.01.2026  
**Autor:** Structura Tim
