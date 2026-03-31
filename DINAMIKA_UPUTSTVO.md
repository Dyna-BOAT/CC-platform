# 📋 PANEL ZA DINAMIKU IZVOĐENJA - Uputstvo

## 🎯 Šta je Dinamika Izvođenja?

Panel za upravljanje vremenskim planom izvođenja radova na projektu, organizovan po kategorijama radova iz baze.

---

## 🚀 Kako Pristupiti

**Sa Kontrolnog Panela:**
- Kliknite na "Dinamika izvođenja"

**Iz Navigacije Projekta:**
- Kada ste u projektu, kliknite "Dinamika izvođenja" u navigaciji

---

## 📝 Dodavanje Stavki Dinamike

### Korak 1: Izaberite Projekat
- Na listi projekata kliknite "Upravljaj dinamikom"

### Korak 2: Dodaj Novu Stavku
1. Kliknite dugme **"Dodaj stavku"**
2. Popunite formu:

**OBAVEZNO:**
- ✅ **Šifra ugovaranja** - Jedinstveni identifikator stavke
- ✅ **Grupa radova** - Izaberite iz liste

**OPCIONO:**
- Vrsta radova
- Pozicija radova
- Podpozicija radova
- Opis radova
- Napomene
- Početak IR (planirani datum početka)
- Kraj IR (planirani datum završetka)
- Realni početak (stvarni datum početka)
- Realni kraj (stvarni datum završetka)
- Status aktivnosti (planirano/u toku/završeno/odloženo)
- Planirana vrednost radova

3. Kliknite **"Sačuvaj"**

---

## ✏️ Izmena Stavke

1. Pronađite stavku u tabeli
2. Kliknite ikonu **✏️ (olovka)**
3. Izmenite podatke
4. Kliknite **"Ažuriraj"**

---

## 🗑️ Brisanje Stavke

1. Pronađite stavku u tabeli
2. Kliknite ikonu **🗑️ (korpa)**
3. Potvrdite brisanje

---

## 📊 Verzije Dinamike

### Zašto Verzije?

Dinamika izvođenja se menja tokom projekta. Verzije vam omogućavaju da:
- Čuvate istoriju izmena
- Uporedite različite planove
- Vratite se na prethodno stanje

### Kako Kreirati Novu Verziju?

1. Kliknite **"Kreiraj novu verziju"**
2. Potvrdi akciju
3. Nova verzija se kreira sa kopijom svih stavki iz trenutne verzije
4. Možete je dalje uređivati

### Prebacivanje Između Verzija

- Koristite dropdown meni **"Verzija dinamike"**
- Izaberite verziju koju želite da vidite
- Poslednja verzija je automatski označena

---

## 📥 Export u Excel

1. Izaberite verziju koju želite da exportujete
2. Kliknite **"Export u Excel"** (zeleno dugme)
3. Excel fajl se automatski preuzima

**Excel sadrži:**
- Sve stavke dinamike
- Šifre i nazive kategorija radova
- Sve datume i vrednosti
- Ko je uneo stavku i kada

**Naziv fajla:** `Dinamika_Izvodjenja_[Naziv_Projekta]_v[Broj_Verzije]_[Datum].xlsx`

---

## 🎨 Razumevanje Interfejsa

### Tabela Stavki

| Kolona | Opis |
|--------|------|
| **Šifra ugov.** | Šifra ugovaranja stavke |
| **Grupa radova** | Šifra + Naziv grupe |
| **Vrsta radova** | Šifra + Naziv vrste |
| **Pozicija radova** | Šifra + Naziv pozicije |
| **Podpozicija** | Naziv podpozicije |
| **Opis radova** | Detaljan opis |
| **Početak IR** | Planirani početak |
| **Kraj IR** | Planirani kraj |
| **Status** | Trenutni status aktivnosti |
| **Vrednost** | Planirana vrednost |
| **Akcije** | Dugmad za izmenu i brisanje |

### Boje Statusa

- 🟢 **Završeno** - Zelena
- 🟡 **U toku** - Žuta
- ⚪ **Planirano** - Siva
- 🔵 **Odloženo** - Plava

---

## 💡 Saveti za Korišćenje

### ✅ Best Practices

1. **Jedinstvene šifre** - Koristite logične i jedinstvene šifre ugovaranja
2. **Jasni opisi** - Dodajte detaljne opise radova
3. **Ažurne datume** - Redovno ažurirajte realne datume
4. **Verzionisanje** - Kreirajte novu verziju pri velikim promenama
5. **Export** - Exportujte redovno za čuvanje kopija

### ⚠️ Šta Treba Izbegavati

- ❌ Ne brišite stavke ako nisu pogrešne - radije promenite status
- ❌ Ne kreirajte previše verzija bez razloga
- ❌ Ne zaboravite da izaberete grupu radova (obavezno)

---

## 🔐 Prava Pristupa

Panel je dostupan sledećim ulogama:
- Admin / Superadmin
- Izvršni direktor
- Tehnički direktor
- Direktor
- Project Manager
- Koordinator projekta
- Referent tehničke pripreme

---

## 🆘 Česta Pitanja

### Q: Mogu li obrisati verziju?
**A:** Ne, verzije se ne mogu brisati. Možete obrisati pojedinačne stavke unutar verzije.

### Q: Šta se dešava kada kreiram novu verziju?
**A:** Nova verzija dobija sve stavke iz trenutne verzije koje možete dalje uređivati. Originalna verzija ostaje nepromenjena.

### Q: Zašto je grupa radova obavezna?
**A:** Grupa je najviši nivo kategorije i omogućava organizaciju svih stavki.

### Q: Mogu li importovati dinamiku iz Excel-a?
**A:** Trenutno ne, ali funkcionalnost može biti dodata u budućnosti.

### Q: Gde se čuvaju podaci?
**A:** Svi podaci se čuvaju u bazi podataka sistema.

---

## 📞 Podrška

Za dodatna pitanja ili probleme kontaktirajte IT podršku ili administratora sistema.
