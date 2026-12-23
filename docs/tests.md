# Testovi

Ručni kejs se dopisuje ovde kad prođemo funkcionalnost. Automatski test (PHPUnit) se ne piše dok tok nije dovoljno prođen.

Kejs nije vezan za jedan postojeći projekat. Svaki prolaz kreće od novog projekta. Ime projekta iz današnjeg prolaza je samo beleška, nije deo testa.

## TC-01 — Novi projekat bez tendera

Projekat se kreira bez tendera. Mail se ne šalje.

| Korak | Akcija | Očekivano |
|---|---|---|
| 1 | Lista projekata → **Novi projekat**, bez tendera. Upiši zavodni broj i naziv | Projekat je na listi, status aktivan, nema tender |
| 2 | Otvori dinamiku i dodaj stavke (opis radova + grupa) → **Sačuvaj** | Stavke su na listi dinamike |
| 3 | Plan podugovaranja: izaberi stavke → **Dodaj na plan** | Stavke su na jednoj stavci plana |
| 4 | Otvori plan ugovaranja projekta | Vidi se kartica plana (grupa, status). Konkretni radovi nisu na kartici, nego na dinamici tog plana |
| 5 | Radni prostor projekta | **Slanje upita za ponudu** postoji iako projekat nije prošao tender |
| 6 | Na dinamici klikni **Mail komunikacija** | Otvara se komunikacija, tekst iz te stavke. To nije upit za ponudu |
| 7 | Čekiraj **Za upit** i klikni **Pošalji upit za ponudu** | Otvara se forma. Stavke su u tekstu. Partner još nije izabran |
| 8 | Izaberi partnera → **Pošalji upite** | Novi red na listi upita, status poslat. Mail nije otišao. **Prikaži odgovore** pokazuje fiktivnu ponudu tog partnera (185.000,00 RSD po stavci) |
| 9 | Na listi klikni **+ Novi upit** | Nova forma sa istim stavkama. Partner je prazan |

Beleška prolaza (6. 12. 2026.): 00012 Festival Beer Fest. Dva upita, stavke standovi sa pićem i standovi sa hranom, partneri Građevina A i Demo Invest.

Automatski test: ne još. Čeka ugovor, odobrenje i vezu odgovora sa planom.

## TC-02 — Tender, upit, cena, kategorija, lokalni dokument

Ovo je prolaz koji smo ručno prošli: tender na koji se mi javljamo, dve ponude za isti rad, poređenje cena, fajl ponude na lokalnom disku.

Prijava: `http://127.0.0.1:8000`, nalog `pecabegd@gmail.com` / `TempPass123!` (superadmin). Posle prijave levi meni mora imati Ponude, Tenderi, Partnere i Kategorije radova. Ako stoji samo „Dobro došli“ i pomoćna rečenica, nalog nema ulogu i kejs staje.

Svaki novi prolaz koristi novi naziv tendera i nove PIB-ove. Prvi prolaz (26. 11. 2026.) je bio tender **Demo adaptacija**, investitor **Demo Invest d.o.o.**, kooperanti **Građevina A** i **Instalacije B**. Te firme već postoje; za ponovni prolaz ih samo izaberi, ne kreiraj ponovo.

### Partneri

| Korak | Akcija | Očekivano |
|---|---|---|
| 1 | Poslovni partneri → Dodavanje. Investitor: naziv, PIB, tip investitor, mesto Beograd, država Srbija | Partner je na listi |
| 2 | Isti ekran, još dve firme tipa podizvođač, različit PIB | Obe firme se mogu izabrati kasnije u upitu |

### Tender na koji se javljamo

Investitor na tenderu je naručilac. Ovo nije tender u kome se neko javlja nama.

| Korak | Akcija | Očekivano |
|---|---|---|
| 3 | Lista tendera → **Upiši tender**. Naziv, investitor, projektant, vrsta projekta, bar jedan sektor | Tender je na listi, status Aktivan |
| 4 | Na kartici tendera pogledaj dugmad | Ima **Pošalji upite** i **Lista upita i ponuda**. Google Disk preskoči |

### Upit i cena na postojećem redu

| Korak | Akcija | Očekivano |
|---|---|---|
| 5 | **Pošalji upite**, izaberi prvu firmu, pošalji | Nastaje jedan red upita. Mail lokalno ne mora da ode |
| 6 | Otvori **Lista upita i ponuda** sa kartice tendera, ne stavku menija **Lista upita za ponudu** | Adresa je `/lista-upita-ponuda/{id tendera}`. Naslov je lista poslatih upita za taj tender. Vidi se jedan red |
| 7 | Ne koristi **+ Dodaj ponudu na listu** | To pravi novi red, ne upisuje cenu na poslati upit |
| 8 | Na redu klikni **Izmeni** pored **Obriši** (kolona Akcije, desna ivica). Upiši cenu, npr. `150.000,00`, valuta RSD, **Sačuvaj promene** | Isti red, cena upisana. Broj redova se ne povećava |
| 9 | **Izmeni** pored padajuće liste „Rad“ | Menja samo tip angažovanja. Ne otvara cenu |

### Druga ponuda i poređenje

| Korak | Akcija | Očekivano |
|---|---|---|
| 10 | Ponovo **Pošalji upite** drugoj firmi | Drugi red na istoj listi |
| 11 | Na tom redu **Izmeni** pored **Obriši**, druga cena, npr. `148.000,00` RSD | Dva reda, dve različite cene |
| 12 | Gore desno **Saglasnosti na ponude** | `/analiza-ponuda/{id}`. Obe cene su u koloni Vrednost |

### Kategorije, isti rad

Dve ponude se porede samo kad imaju istu kategoriju. Različit posao ide na posebnu karticu i ne poredi se.

| Korak | Akcija | Očekivano |
|---|---|---|
| 13 | Meni **Kategorije radova**, `/kategorije`. Ako je šifrarnik prazan, dodaj jednu grupu, jednu vrstu, jednu poziciju i jednu podpoziciju. **Otvori sve** | Stablo se vidi od grupe do podpozicije |
| 14 | Na saglasnostima, olovka u koloni **Kategorije**, na oba reda ista grupa, vrsta i pozicija. Sačuvaj | Obe firme su na jednoj kartici te grupe. Kolona Vrednost i dalje pokazuje obe cene |
| 15 | Olovka pored vrednosti, izmeni jednu cenu i sačuvaj | Nova cena je na saglasnostima. **Izmeni** na listi upita pokazuje isti iznos |

### Dokument i jeftinija ponuda

Izbor jeftinije ponude nije olovka pored cene. Kućica **Odobrena** postoji tek kad red ima fajl. Dok Google Drive nije povezan, fajl ostaje na lokalnom disku.

| Korak | Akcija | Očekivano |
|---|---|---|
| 16 | Na listi upita, na redu jeftinije firme, **Dodaj ponudu** (ne **+ Dodaj ponudu na listu**) | Prozor **Dodaj dokument ponude**, polje **Izaberi dokumente** |
| 17 | Izaberi fajl. Cenu u prozoru ne menjaj. **Upload** | Fajl je na tom istom redu. Nema poruke da Google Disk nije povezan |
| 18 | Saglasnosti, kolona Dokumenti na tom redu | Više ne piše **Nema fajlova**. Vidi se fajl i kućica **Odobrena** |
| 19 | Čekiraj **Odobrena**, na dnu kartice **Sačuvaj odobrenu ponudu** | Ta ponuda je odobrena. Druga ostaje bez odobrenja |

Tender posle ovoga ostaje tender. U aktivni projekat se ne prebacuje u ovom kejsu.

Automatski test: ne još.
