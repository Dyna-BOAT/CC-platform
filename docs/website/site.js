/**
 * Collision Clean marketing site — i18n, reveal, contact form.
 *
 * Form delivery: set FORMSPREE_ENDPOINT below (https://formspree.io/f/xxxxx)
 * or leave empty to fall back to mailto.
 */
(function () {
  "use strict";

  // Leave empty until you have a real Formspree URL (https://formspree.io/f/xxxxx).
  // Empty = open mail client to CONTACT_EMAIL (Gmail OK, no domain needed).
  const FORMSPREE_ENDPOINT = "";

  const CONTACT_EMAIL = "predragbgd1980@gmail.com";

  function hasFormspree() {
    const ep = (FORMSPREE_ENDPOINT || "").trim();
    return (
      ep.startsWith("https://formspree.io/f/") &&
      !ep.includes("xxxxxx") &&
      ep.length > "https://formspree.io/f/".length + 3
    );
  }

  // Company Page (+ personal profiles below).
  const COMPANY_LINKEDIN = "https://www.linkedin.com/company/collision-clean";

  const TEAM = [
    
    {
      name: "Marijana Filipović",
      linkedin: "https://www.linkedin.com/in/marijana-filipovic-software-developer",
    },
    {
      name: "Predrag Ćurdić",
      linkedin: "https://www.linkedin.com/in/predrag-curdic",
    },
  ];

  const STRINGS = {
    sr: {
      "nav.problem": "Problem",
      "nav.modules": "Moduli",
      "nav.contact": "Kontakt",
      "hero.brand": "Collision Clean",
      "hero.h1": "Jedan tok za projekat — ne pet izvora istine.",
      "hero.lead":
        "Koordinacija tendera, nabavke, ugovaranja, izvođenja i komunikacije na istom mestu.",
      "hero.cta": "Pošaljite upit",
      "hero.deck": "Pogledajte prezentaciju",
      "problem.eyebrow": "Zašto",
      "problem.h2": "Status projekta nije nestao — rasut je.",
      "problem.lead":
        "Excel, mejl, folderi, chat i beleške. Tim ponovo gradi isto stanje svakog ponedeljka.",
      "problem.aside": "Jedan project thread umesto pet izvora istine.",
      "modules.eyebrow": "Platforma",
      "modules.h2": "Isti projekat. Isti šifrarnik. Manje lova.",
      "modules.lead":
        "Ne mora ceo sistem odjednom — prilagodimo module koji vama trebaju.",
      "m1.t": "Tenderi",
      "m1.d": "Dokumentacija i evidencija na jednom mestu",
      "m2.t": "Ponude",
      "m2.d": "Upiti, odgovori, poređenje i odobravanje",
      "m3.t": "Ugovaranje",
      "m3.d": "Plan podugovaranja od pozicije do ugovora",
      "m4.t": "Izvođenje",
      "m4.d": "Dinamika, Gantt i praćenje količina",
      "m5.t": "Komunikacija",
      "m5.d": "Matrica učesnika i trag odluka",
      "m6.t": "Finansije",
      "m6.d": "Situacije i obaveze u toku projekta",
      "contact.eyebrow": "Kontakt",
      "contact.h2": "Recite nam kako vodite projekte.",
      "contact.lead": "Kratak upit je dovoljan. Odgovaramo radnim danima.",
      "form.name": "Ime i prezime",
      "form.company": "Firma",
      "form.email": "Email",
      "form.phone": "Telefon",
      "form.optional": "(opciono)",
      "form.message": "Poruka",
      "form.note": "Podatke koristimo samo da odgovorimo na upit.",
      "form.submit": "Pošalji",
      "form.ok": "Hvala — poruka je poslata. Javićemo se uskoro.",
      "form.err": "Slanje nije uspelo. Probajte ponovo ili pišite direktno na email.",
      "form.mailto": "Otvara se email klijent — pošaljite poruku odatle.",
      "form.invalid": "Popunite obavezna polja.",
      "footer.tag":
        "Jedno mesto za tender, ponude, ugovaranje, izvođenje i komunikaciju.",
      "footer.team": "Naš tim",
      "footer.linkedin": "LinkedIn",
      "footer.by": "Proizvod tima",
      "meta.title": "Collision Clean — koordinacija građevinskih projekata",
      "meta.description":
        "Collision Clean — platforma za koordinaciju građevinskih projekata. Tender, nabavka, ugovaranje, izvođenje i komunikacija u jednom toku.",
    },
    en: {
      "nav.problem": "Problem",
      "nav.modules": "Modules",
      "nav.contact": "Contact",
      "hero.brand": "Collision Clean",
      "hero.h1": "One project thread — not five sources of truth.",
      "hero.lead":
        "Coordinate tendering, procurement, contracting, execution and communication in one place.",
      "hero.cta": "Send an inquiry",
      "hero.deck": "View the deck",
      "problem.eyebrow": "Why",
      "problem.h2": "Project status isn’t missing — it’s scattered.",
      "problem.lead":
        "Spreadsheets, email, folders, chat and notes. The team rebuilds the same state every Monday.",
      "problem.aside": "One project thread instead of five sources of truth.",
      "modules.eyebrow": "Platform",
      "modules.h2": "Same project. Same codebook. Less chasing.",
      "modules.lead":
        "You don’t need the whole system on day one — we tailor the modules you actually need.",
      "m1.t": "Tenders",
      "m1.d": "Documentation and records in one place",
      "m2.t": "Offers",
      "m2.d": "Inquiries, replies, comparison and approval",
      "m3.t": "Contracting",
      "m3.d": "Subcontracting plan from BoQ item to contract",
      "m4.t": "Execution",
      "m4.d": "Schedule, Gantt and quantity tracking",
      "m5.t": "Communication",
      "m5.d": "Stakeholder matrix and decision trail",
      "m6.t": "Finance",
      "m6.d": "Payment applications and project obligations",
      "contact.eyebrow": "Contact",
      "contact.h2": "Tell us how you run projects.",
      "contact.lead": "A short note is enough. We reply on business days.",
      "form.name": "Full name",
      "form.company": "Company",
      "form.email": "Email",
      "form.phone": "Phone",
      "form.optional": "(optional)",
      "form.message": "Message",
      "form.note": "We only use your details to reply to this inquiry.",
      "form.submit": "Send",
      "form.ok": "Thank you — your message was sent. We’ll be in touch soon.",
      "form.err": "Could not send. Please try again or email us directly.",
      "form.mailto": "Your email app will open — send the message from there.",
      "form.invalid": "Please fill in the required fields.",
      "footer.tag":
        "One place for tendering, offers, contracting, execution and communication.",
      "footer.team": "Our team",
      "footer.linkedin": "LinkedIn",
      "footer.by": "A product by",
      "meta.title": "Collision Clean — construction project coordination",
      "meta.description":
        "Collision Clean — a platform for coordinating construction projects. Tendering, procurement, contracting, execution and communication in one thread.",
    },
  };

  let lang = "sr";

  function t(key) {
    return (STRINGS[lang] && STRINGS[lang][key]) || STRINGS.sr[key] || key;
  }

  const LINKEDIN_ICON =
    '<span class="footer-li-icon" aria-hidden="true">' +
    '<svg viewBox="0 0 24 24" width="20" height="20" focusable="false">' +
    '<path fill="currentColor" d="M20.45 20.45h-3.55v-5.57c0-1.33-.02-3.04-1.85-3.04-1.85 0-2.14 1.45-2.14 2.94v5.67H9.35V9h3.41v1.56h.05c.47-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28zM5.34 7.43a2.06 2.06 0 1 1 0-4.12 2.06 2.06 0 0 1 0 4.12zM7.12 20.45H3.56V9h3.56v11.45zM22.23 0H1.77C.79 0 0 .77 0 1.73v20.54C0 23.23.79 24 1.77 24h20.46c.98 0 1.77-.77 1.77-1.73V1.73C24 .77 23.21 0 22.23 0z"/>' +
    "</svg></span>";

  function renderTeam() {
    const company = document.getElementById("footer-company");
    if (company && COMPANY_LINKEDIN) {
      company.href = COMPANY_LINKEDIN;
      company.setAttribute("aria-label", "Collision Clean LinkedIn");
    }

    const list = document.getElementById("footer-team");
    if (!list) return;
    list.innerHTML = "";
    TEAM.forEach((member) => {
      if (!member || !member.name) return;
      const li = document.createElement("li");
      const url = (member.linkedin || "").trim();
      const hasUrl = url && !url.endsWith("linkedin.com/in/");
      const body =
        `<span class="footer-team-name">${member.name}</span>${LINKEDIN_ICON}`;
      if (hasUrl) {
        const a = document.createElement("a");
        a.href = url;
        a.target = "_blank";
        a.rel = "noopener noreferrer";
        a.setAttribute("aria-label", `${member.name} LinkedIn`);
        a.innerHTML = body;
        li.appendChild(a);
      } else {
        li.innerHTML = body;
      }
      list.appendChild(li);
    });
  }

  function setMeta(name, content, attr) {
    attr = attr || "name";
    const el = document.querySelector(`meta[${attr}="${name}"]`);
    if (el) el.setAttribute("content", content);
  }

  function applyDocumentMeta() {
    const title = t("meta.title");
    const desc = t("meta.description");
    document.title = title;
    setMeta("description", desc);
    setMeta("og:title", title, "property");
    setMeta("og:description", desc, "property");
    setMeta("og:locale", lang === "en" ? "en_US" : "sr_RS", "property");
    setMeta("twitter:title", title);
    setMeta("twitter:description", desc);
  }

  function applyI18n() {
    document.documentElement.lang = lang;
    document.querySelectorAll("[data-i18n]").forEach((el) => {
      const key = el.getAttribute("data-i18n");
      if (key) el.textContent = t(key);
    });
    document.querySelectorAll(".lang-btn").forEach((btn) => {
      btn.classList.toggle("is-active", btn.getAttribute("data-lang") === lang);
    });
    applyDocumentMeta();
    renderTeam();
  }

  function initLang() {
    const saved = localStorage.getItem("cc-lang");
    if (saved === "en" || saved === "sr") lang = saved;
    applyI18n();
    document.querySelectorAll(".lang-btn").forEach((btn) => {
      btn.addEventListener("click", () => {
        lang = btn.getAttribute("data-lang") || "sr";
        localStorage.setItem("cc-lang", lang);
        applyI18n();
      });
    });
  }

  function initReveal() {
    const nodes = document.querySelectorAll(".reveal");
    if (!nodes.length) return;
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      nodes.forEach((n) => n.classList.add("is-in"));
      return;
    }
    const io = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add("is-in");
            io.unobserve(entry.target);
          }
        });
      },
      { threshold: 0.12, rootMargin: "0px 0px -8% 0px" }
    );
    nodes.forEach((n) => io.observe(n));
    // Hero is above the fold — show immediately
    document.querySelectorAll(".hero .reveal").forEach((n) => n.classList.add("is-in"));
  }

  function showStatus(el, message, ok) {
    el.hidden = false;
    el.textContent = message;
    el.classList.toggle("is-ok", !!ok);
    el.classList.toggle("is-err", !ok);
  }

  function initForm() {
    const form = document.getElementById("contact-form");
    const status = document.getElementById("form-status");
    if (!form || !status) return;

    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      status.hidden = true;

      const fd = new FormData(form);
      if ((fd.get("_gotcha") || "").toString().trim()) return;

      const name = (fd.get("name") || "").toString().trim();
      const company = (fd.get("company") || "").toString().trim();
      const email = (fd.get("email") || "").toString().trim();
      const phone = (fd.get("phone") || "").toString().trim();
      const message = (fd.get("message") || "").toString().trim();

      if (!name || !company || !email || !message) {
        showStatus(status, t("form.invalid"), false);
        return;
      }

      const payload = {
        name,
        company,
        email,
        phone,
        message,
        _subject: `Collision Clean inquiry — ${company}`,
      };

      if (!hasFormspree()) {
        const body = [
          `Name: ${name}`,
          `Company: ${company}`,
          `Email: ${email}`,
          phone ? `Phone: ${phone}` : "",
          "",
          message,
        ]
          .filter(Boolean)
          .join("\n");
        window.location.href =
          `mailto:${CONTACT_EMAIL}` +
          `?subject=${encodeURIComponent(payload._subject)}` +
          `&body=${encodeURIComponent(body)}`;
        showStatus(status, t("form.mailto"), true);
        return;
      }

      const btn = form.querySelector('[type="submit"]');
      if (btn) btn.disabled = true;

      try {
        const res = await fetch(FORMSPREE_ENDPOINT.trim(), {
          method: "POST",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
          },
          body: JSON.stringify(payload),
        });
        if (!res.ok) throw new Error("send failed");
        form.reset();
        showStatus(status, t("form.ok"), true);
      } catch {
        showStatus(status, t("form.err"), false);
      } finally {
        if (btn) btn.disabled = false;
      }
    });
  }

  document.getElementById("year").textContent = String(new Date().getFullYear());
  initLang();
  initReveal();
  initForm();
})();
