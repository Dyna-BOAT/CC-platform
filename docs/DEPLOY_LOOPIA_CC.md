# Deploy Collision Clean na Loopia (`collisionclean.tacticupster.com`)

## Preduslovi

- Poddomen UNIX PHP 8.5 + „Koristi SSL“
- Let's Encrypt za poddomen
- MySQL: `tacticupster_com_db_1` @ `mysql384.loopia.se` + user sa DDL pravima
- FTP: `ftpcluster.loopia.se` (ceo nalog) → folder `collisionclean.tacticupster.com`

## Lokalno (pre upload-a)

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
bash scripts/prepare-loopia-zip.sh
```

## Na serveru (FTP)

1. Isprazni / upload sadržaj zip-a u `collisionclean.tacticupster.com/`
2. Kopiraj `deploy/loopia-root.htaccess` → `.htaccess` u **root** tog foldera (pored `app/`, `public/`)
3. Kopiraj `.env.production.example` → `.env` i popuni:
   - `APP_KEY=` (prazno — installer generiše, ili lokalno `php artisan key:generate --show`)
   - `DB_USERNAME` / `DB_PASSWORD`
   - `CC_INSTALL_TOKEN=` (dugačak random string)
4. Prava: `storage/` i `bootstrap/cache/` writable (775 ili kako Loopia dozvoli)

## Install (jednom)

Otvori:

`https://collisionclean.tacticupster.com/cc_install_once.php?token=TVOJ_TOKEN`

Unesi email + lozinku za Marijanu i Predraga → Submit.

Skripta: `migrate` + `RoleSeeder` + 2× `superadmin` + `storage:link`, pa se obriše.

Login: `https://collisionclean.tacticupster.com/login`

Posle toga: ukloni `CC_INSTALL_TOKEN` iz `.env`. Ako fajl nije obrisan — obriši ručno `public/cc_install_once.php`.

## Ne dirati

- Bazu `tacticupster_com` (platforma)
- Marketing sajt / `tacticupster-web`
