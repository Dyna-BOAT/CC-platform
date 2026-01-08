# Sistem Pristupa Folderima Prema Ulogama

## Pregled
Implementiran je **fleksibilan i slojevit sistem** kontrole pristupa folderima na osnovu korisnčevih uloga. Sistem koristi:

1. **Tabelu u bazi (`folder_roles`)** - Za specifične dodijele po projektu
2. **Config fajl (`config/access-rules.php`)** - Za fallback pravila

Struktura ima **202 foldera** sa hijearhijom - od glavnih (000 Administracija, 100 Komunikacija) do pod-foldera (000 Administracija/040 Ugovori/Investitor).

## Kako Funkcionira - Tok Provjere?

```
Korisnik želi pristupiti folderu
         ↓
Je li superadmin/admin? → DA → Vidi sve ✅
         ↓ NE
Postoji li folder u folder_roles tabeli za ovaj projekt i ulogu korisnika?
         ↓ DA → Vidi folder ✅
         ↓ NE  
Postoji li folder u config/access-rules.php za ulogu korisnika?
         ↓ DA → Vidi folder ✅
         ↓ NE
Nema pristupa ❌
```

## Struktura Sistema

### Sloj 1: Baza Podataka (Prioritet)
```
folder_roles tabela
├── project_id  (koji projekat)
├── path        (putanja foldera: "000 Administracija/040 Ugovori/Investitor")
├── folder_id   (ID foldera)
└── role_id     (ID uloge koja ima pristup)
```

### Sloj 2: Konfiguracija (Fallback)
```php
return [
    'access_rules' => [
        'Naziv_Pravila' => [
            'roles' => ['uloga1', 'uloga2*'], // * = prefix match
            'folders' => ['folder1', 'folder2']
        ]
    ]
];
```

## Postojeća Pravila

### Pravilo 1: "Rukovodioci"
Sve uloge koje **počinju sa "Rukovodilac"** (npr. "Rukovodilac izvođenja", "Rukovodilac projekta", itd.)

**Dozvoljeni folderi:**
- `000 Administracija`
- `300 Izvođenje`
- `600 BZnR`
- `400 Izmene`

```php
'Rukovodioci' => [
    'roles' => ['Rukovodilac*'], // * znači prefix match
    'folders' => [
        '000 Administracija',
        '300 Izvođenje',
        '600 BZnR',
        '400 Izmene',
    ]
]
```

### Pravilo 2: "Koordinatori"
Uloga **"Koordinator projekta"** (egzaktno poklapanje)

**Dozvoljeni folderi:**
- `500 Planiranje`
- `700 Izveštavanje`

```php
'Koordinatori' => [
    'roles' => ['Koordinator projekta'],
    'folders' => [
        '500 Planiranje',
        '700 Izveštavanje',
    ]
]
```

## Dozvoljene Uloge za Svakoga

### Superadmin / Admin
✅ **Pristup:** SVI folderi (bez ograničenja)

### Ostali korisnici
Pristup samo folderima definisanim u `config/access-rules.php` koji se podudaraju sa njihovim ulogama

## Primjeri

### Primjer 1: Rukovodilac Izvođenja
- **Uloga:** "Rukovodilac izvođenja"
- **Dostupni folderi:** 000 Administracija, 300 Izvođenje, 600 BZnR, 400 Izmene
- **Razlog:** Uloga počinje sa "Rukovodilac" (prefix match)

### Primjer 2: Koordinator Projekta
- **Uloga:** "Koordinator projekta"
- **Dostupni folderi:** 500 Planiranje, 700 Izveštavanje
- **Razlog:** Egzaktno poklapanje sa "Koordinator projekta"

### Primjer 3: Saradnik
- **Uloga:** "Saradnik"
- **Dostupni folderi:** NEMA (nije definisan u pravilima)
- **Rezultat:** Vidi praznu listu foldera

## Kako Dodati Novo Pravilo?

### Korak 1: Otvorite `config/access-rules.php`

Tražite `access_rules` niz:

```php
return [
    'access_rules' => [
        'Rukovodioci' => [ ... ],
        'Koordinatori' => [ ... ],
        // Vaše novo pravilo ide ovdje ↓
    ]
];
```

### Korak 2: Dodajte Novo Pravilo

**Primjer: Dodavanje pravila za "Projektante"**

```php
'Projektanti' => [  // NOVO PRAVILO
    'roles' => ['Projektant*'],  // Ili: ['Projektant vizuelni', 'Projektant konstrukcijski']
    'folders' => [
        '200 Projektovanje',
        '800 Opšta dokumentacija',
    ]
]
```

### Korak 3: Definišite Foldere

- **Za prefix match:** Koristite `'uloga*'` (npr. `'Rukovodilac*'`)
- **Za egzaktno poklapanje:** Koristite potpuno ime (npr. `'Koordinator projekta'`)

## Kako Koristiti Sistem?

### Za Administratore - Admin Panel

**Pristupite:** `http://localhost/panel/{project_id}/folders`

Koraci:
1. Odaberi projekt
2. Vidiš sve foldere
3. Za svaki folder klikni "Dodeli rolu"
4. Izaberi ulogu i dodijeli
5. Folder se sada vidi korisnicima sa tom ulogom

### Za Programere - Config Fajl

Trebate da dodate osnovna pravila? Editujte `config/access-rules.php`:

```php
'NazvoPravila' => [
    'roles' => ['Uloga1*', 'Uloga2'],
    'folders' => ['000 Administracija', '100 Komunikacija']
]
```

### Za Programere - Query iz Baze

Trebate da provjerite ko ima pristup folderu?

```php
use App\Models\FolderRole;

// Sve uloge za određeni folder i projekt
$roles = FolderRole::where('project_id', $projectId)
    ->where('path', '000 Administracija/040 Ugovori/Investitor')
    ->with('role')
    ->get();
```

## Prioritet Provjere

```
1. Superadmin/Admin? → ✅ SVI folderi
2. Postoji li u folder_roles tabeli? → ✅ Prikaži
3. Postoji li u config/access-rules.php? → ✅ Prikaži
4. Nisu zadovoljeni uslovi? → ❌ Nema pristupa
```

## Kako Funkcionira Interno?

### Tok Izvršavanja

1. Korisnik otvori projekt → `show()` metoda
2. Sistema dohvata sve foldere iz Google Drive-a
3. Za svaki folder poziva `canAccessFolder($user, $folderName)`
4. Metoda provjerava:
   - Da li je korisnik superadmin/admin → ✅ Prikaži
   - Da li korisnik ima ulogu iz `config/access-rules.php` → Provjeri foldere
   - Da li je folder u dozvoljenim folderima → ✅ Prikaži
5. Prikazuju se samo folderi na koje korisnik ima pristup

### Metoda `canAccessFolder()` - `app/Http/Controllers/ProjectController.php`

```php
private function canAccessFolder($user, $folderName)
{
    if (!$user) return false;
    
    // Superadmin/admin vidi sve
    if ($user->hasRole(['superadmin', 'admin'])) {
        return true;
    }
    
    // Dohvati pravila iz konfiguracije
    $accessRules = config('access-rules.access_rules', []);
    
    // Provjeri sva pravila
    foreach ($accessRules as $ruleName => $rule) {
        // Provjeri uloge...
        // Provjeri foldere...
        if ($userHasRequiredRole && folderInAllowedList) {
            return true;
        }
    }
    
    return false;
}
```

## Gdje je Kod Implementiran?

### Backend Logika
**Fajl:** `app/Http/Controllers/ProjectController.php`
- **Metoda:** `canAccessFolder($user, $folderName, Project $project)` - Provjera dozvole
- **Logika:** 
  1. Provjerava `folder_roles` tabelu
  2. Ako nije u bazi, provjerava `config/access-rules.php`
- **Korišćenje:** U `show()` metodi (root folderi) i `folder()` metodi (podfolderi)

### Admin Panel
**Fajl:** `resources/views/panel/documents/index.blade.php`
**Ruta:** `/panel/{project}/folders`
**Kontroler:** `app/Http/Controllers/PanelDocumentController.php`

Omogućava administratorima da:
- 📋 Vide sve foldere projekta
- 🔐 Dodjele uloge po folderu
- ✅ Dodijeljene uloge se čuvaju u `folder_roles` tabeli

## Cache

Sistem koristi Laravel Cache sa 120 sekundu TTL. Ako trebate da odmah ažurirate pristup:

```bash
php artisan cache:clear
```

## Sigurnost

✅ **Sve provjere se vrše na backend-u** - Korisnik ne može zaobići sistem na klijentskoj strani  
✅ **Koristi se `Auth::check()`** - Provjera da li je korisnik prijavljen  
✅ **Koristi se `Spatie\Permission`** - Za upravljanje ulogama  
✅ **Duplo provjeravamo** - I u bazi i u config-u  
✅ **SQL injections zaštita** - Koristi Laravel Query Builder  

## Dostupni Folderi (Root Nivoi)

```
000 Administracija (202 pod-foldera)
100 Komunikacija
200 Projektovanje
Izvođenje/300 Izvođenje
Izvođenje/400 Izmene
Izvođenje/500 Planiranje
600 BZnR
Izvođenje/700 Izveštavanje
900 Tehnički prijem
Foto dokumentacija
Nabavka
Ponude
Snag liste
Tehnicka Priprema
Tender
```

## FAQ

### P: Zašto korisnik ne vidi folder?
**O:** 
1. Provjerite je li korisnik ima ulogu
2. Provjerite `folder_roles` tabelu
3. Provjerite `config/access-rules.php`
4. Očistite cache: `php artisan cache:clear`

### P: Kako dodati novi folder sa pristupom?
**O:** 
- Idite na `/panel/{project_id}/folders`
- Pronađite folder
- Klikni "Dodeli rolu"
- Izaberi ulogu

### P: Šta ako trebam pristup za sve korisnike?
**O:** Ne postoji opcija za "svi korisnici". Trebate da dodate čitavom segmentu (npr. sve Rukovodioca).

## Zaključak

Sistem omogućava:
- ✅ **Fleksibilnost** - Može se konfigurirati na dva nivoa (baza + config)
- ✅ **Bezbjedinost** - Sve provjere na backend-u
- ✅ **Skalabilnost** - Podržava 200+ foldera sa hijerarhijom
- ✅ **Admin kontrola** - Panel za upravljanje pristupom
- ✅ **Performance** - Cache za brže učitavanje

