# Tacticupster — company site

Company landing for **tacticupster.com** (developer team).  
Collision Clean lives on the subdomain and keeps its own presentation.

```text
docs/tacticupster-site/          ← upload to tacticupster.com web root
  index.html
  styles.css
  site.js
  assets/
```

Collision Clean product site stays in `docs/website/` → deploy to **collisionclean.tacticupster.com**.

## Local preview

```bash
npx --yes serve docs/tacticupster-site
```

Optional: point product links to a local CC preview:

```text
http://localhost:3000/?cc=http://localhost:3001
```

## Deploy (Loopia)

1. **DNS**
   - `tacticupster.com` → existing hosting
   - `collisionclean.tacticupster.com` → subdomain (A/CNAME same host)

2. **Folders**
   - Company site → domain root (`public_html/` or the folder bound to `tacticupster.com`)
   - Collision Clean → subdomain folder (`collisionclean.tacticupster.com/` or equivalent)

3. **Do not overwrite** `/platform` (Laravel admin) if it shares the same host — upload company files beside it, or put marketing in a dedicated docroot.

## Contact form

The form posts to `contact.php` on the same host. PHP `mail()` delivers to `admin@tacticupster.com` (Reply-To = visitor).

Deploy `contact.php` together with `index.html` / `site.js`.

Optional: Formspree override in `site.js`:

```js
const FORMSPREE_ENDPOINT = "https://formspree.io/f/xxxxxx";
```

## Links

| From | To |
|------|----|
| Tacticupster → product | `https://collisionclean.tacticupster.com/` |
| Tacticupster → deck | `https://collisionclean.tacticupster.com/prezentacija/` |
| Collision Clean → company | `https://tacticupster.com/` (footer) |
