# Collision Clean

Portal za tenderski proces i vođenje građevinskih projekata (**Structura Concept** / Structura Portal).  
Repozitorijum: [Dyna-BOAT/collision-clean](https://github.com/Dyna-BOAT/collision-clean).

## Šta radi

Od prijave tendera do izvođenja:

| Faza | Funkcionalnosti |
|------|-----------------|
| **Partneri** | Investitori, kooperanti / podizvođači, kontakti |
| **Tender** | Evidencija, dokumentacija, TEP 0 (uklj. **FI %**), tim, upiti za ponudu |
| **Analiza ponuda** | Ulazne ponude, saglasnosti, **poređenje Excel** (predmer × ponude, FI, formule, rekapitulacija) |
| **Projekat** | Konverzija sa „Dobijen“, lična karta, plan (pod)ugovaranja, Gantt, dinamika, nabavka, nedeljni / mesečni izveštaji |

Interne uputstva u aplikaciji: ruta `uputstvo` (npr. analiza ponuda — poređenje).

## Tehnologije

- **PHP** 8.2+ / **Laravel** 12  
- **MySQL** (produkcija); lokalno i SQLite po `.env`  
- **Vite** + Tailwind / Bootstrap UI  
- **PhpSpreadsheet** / Maatwebsite Excel — predmer i izlazne ponude  
- **Spatie Permission** — uloge  
- Opciono: Google Drive / Gmail, Filament, AI / OCR moduli  

## Brze grane

| Remote | Namena |
|--------|--------|
| `origin` → `Dyna-BOAT/collision-clean` | Glavni timski repo |
| `predrag` | Opcioni fork |

Radna grana za demo / Loopia tok često je **`prod`**.

```bash
git clone https://github.com/Dyna-BOAT/collision-clean.git
cd collision-clean
git checkout prod
git pull origin prod
```

## Lokalni setup

```bash
composer install
cp .env.example .env   # ili prilagodi postojeći .env
php artisan key:generate
# podesi DB_* u .env
php artisan migrate
# opciono lokalni test nalozi:
# php artisan db:seed --class=LocalTestUsersSeeder
npm ci
npm run dev            # ili: npm run build
php artisan serve
```

Test korisnici (samo lokalno): [`docs/LOCAL_TEST_USERS.md`](docs/LOCAL_TEST_USERS.md).

## Deploy (Loopia)

Demo / produkcijski poddomen: `collisionclean.tacticupster.com`.

Detaljan vodič: [`docs/DEPLOY_LOOPIA_CC.md`](docs/DEPLOY_LOOPIA_CC.md).

Kratko:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
bash scripts/prepare-loopia-zip.sh
```

Zatim FTP u folder poddomena + `.env` iz `.env.production.example`.  
**Ne commit-uj** `.env`, lozinke ni produkcione tokene.

## Korisni dokumenti

| Fajl | Sadržaj |
|------|---------|
| [`TENDERSKI_PROCES_I_PROJEKTI.md`](TENDERSKI_PROCES_I_PROJEKTI.md) | Tok tender → projekat |
| [`docs/DEPLOY_LOOPIA_CC.md`](docs/DEPLOY_LOOPIA_CC.md) | Deploy na Loopiu |
| [`docs/LOCAL_TEST_USERS.md`](docs/LOCAL_TEST_USERS.md) | Lokalni test nalozi |
| [`docs/DEMO_FIRMA_4_FAZE.html`](docs/DEMO_FIRMA_4_FAZE.html) | Demo scenario (4 faze) |
| [`docs/PREDMER_PARSING.md`](docs/PREDMER_PARSING.md) | Parsiranje predmera |
| [`DINAMIKA_UPUTSTVO.md`](DINAMIKA_UPUTSTVO.md) | Dinamika izvođenja |

## Analiza / poređenje Excel (kratko)

Na projektu: **Analiza ponuda** → **Poređenje Excel**.

- **FI %** dolazi sa TEP 0 tendera (obavezno za izbor cene)  
- Postavke kolona: **opis** (uparivanje), jedinična / količina / ukupno, rekapitulacija  
- Dupli klik bira cenu; formule se preračunaju (uklj. rekapitulacija)  
- Pretraga u gridu: Ctrl/Cmd+F; digitron podržava zagrade  

Više u aplikaciji: *Uputstvo → Analiza ponuda — poređenje Excela*.

## Testovi

```bash
./vendor/bin/phpunit
```

## Napomene

- Folder `publish/` se generiše pri deploy-u — ne menjati ručno u gitu.  
- `docs/outreach-contacted.csv` i slični lokalni fajlovi ne idu u remote bez dogovora.  
- Commit / push / FTP na Loopiu samo na eksplicitan zahtev.
