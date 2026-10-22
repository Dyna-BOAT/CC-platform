# Collision Clean — product / marketing site

Landing + presentation for the **Collision Clean** product.

Deploy to subdomain: **collisionclean.tacticupster.com**  
Company site (Tacticupster) lives in `docs/tacticupster-site/` → **tacticupster.com**

```text
docs/website/                 ← upload this folder to the subdomain docroot
  index.html                  ← landing
  styles.css
  site.js
  assets/
  prezentacija/
    index.html                ← deck (/prezentacija/)
    assets/
```

## Local preview

```bash
npx --yes serve docs/website
```

Then open `/` and `/prezentacija/`.

## Deploy (Loopia)

1. Create subdomain `collisionclean` for `tacticupster.com`.
2. Upload contents of `docs/website/` into that subdomain’s folder.
3. Keep presentation at `/prezentacija/`.

Company root (`tacticupster.com`) should get `docs/tacticupster-site/`, not this folder.

## Contact form

1. Create a form at [formspree.io](https://formspree.io).
2. Set the endpoint in `site.js`:

```js
const FORMSPREE_ENDPOINT = "https://formspree.io/f/xxxxxx";
```

Until set, the form opens the user’s email client (`mailto:`).

## Links

- Landing → presentation: `prezentacija/`
- Presentation → landing: `../index.html`
- Footer → company: `https://tacticupster.com/`
