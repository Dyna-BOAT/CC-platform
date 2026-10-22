/**
 * Tacticupster company site — i18n, reveal, contact form.
 *
 * Form posts to contact.php on the same host (Loopia mail()).
 * Optional override: FORMSPREE_ENDPOINT = "https://formspree.io/f/xxxxx"
 */
(function () {
  "use strict";

  const FORMSPREE_ENDPOINT = "";
  const CONTACT_ENDPOINT = "contact.php";
  const CONTACT_EMAIL = "admin@tacticupster.com";

  // Product URLs (subdomain). Override locally via ?cc=http://localhost:3000 if needed.
  const CC_ORIGIN = "https://collisionclean.tacticupster.com";

  const TEAM = [
    {
      name: "Marijana Filipović",
      linkedin: "https://www.linkedin.com/in/marijana-filipovic-software-developer",
    },
    {
      name: "Predrag Ćurdić",
      linkedin: "https://www.linkedin.com/in/predrag-curdic",
    },
    {
      name: "Damjan Živaljević",
      linkedin: "https://www.linkedin.com/in/damjanzivaljevic/?",
    },
  ];

  const STRINGS = {
    sr: {
      "nav.work": "Usluge",
      "nav.stack": "Tehnologije",
      "nav.product": "Proizvod",
      "nav.contact": "Kontakt",
      "hero.h1": "Software development studio. Od ideje do softvera.",
      "hero.lead":
        "Gradimo web platforme, mobilne aplikacije i softverska rešenja — za firme koje žele da unaprede svoje poslovanje.",
      "hero.cta": "Pošaljite upit",
      "hero.stack": "Šta koristimo",
      "work.eyebrow": "Naše usluge",
      "work.h2": "Profesionalan tim. Direktna komunikacija. Softver koji se koristi.",
      "work.lead":
        "Radimo blizu vas: razumemo problem, predložimo pristup i isporučimo softver koji vaši ljudi mogu odmah da koriste — bez slojeva između vas i tima koji radi.",
      "w1.t": "Web platforme",
      "w1.d": "Aplikacije i sistemi koji povežu procese i podatke na jednom mestu, sa jasnim tokom rada.",
      "w2.t": "Mobilne aplikacije",
      "w2.d": "Aplikacije za telefon koje prate ljude u terenu, prodaji ili servisu — povezane sa ostatkom sistema.",
      "w3.t": "Konsalting i rešenja",
      "w3.d": "Pomažemo da definišete šta treba, pa gradimo ili prilagođavamo softver po meri firme.",
      "stack.eyebrow": "Tehnologije",
      "stack.h2": "Šta koristimo da rešenje radi u praksi.",
      "stack.lead":
        "Biramo alate prema problemu — ne prema modi. Integracije, cloud i jezici moraju da podrže posao, a ne da komplikuju uvođenje.",
      "stack.int.t": "Integracije",
      "stack.int.api": "Finansijski API-ji",
      "stack.arch.t": "Arhitekturna rešenja",
      "stack.arch.custom": "Softver po meri",
      "stack.cloud.t": "Cloud",
      "stack.lang.t": "Programski jezici i alati",
      "product.eyebrow": "Proizvod",
      "product.lead":
        "Platforma za <strong>koordinaciju građevinskih projekata</strong> — <strong>jedan tok</strong> umesto pet izvora istine.",
      "product.body":
        "<strong>Excel</strong>, <strong>mejl</strong>, folderi i chat često drže isti projekat na više mesta. Collision Clean spaja <strong>tender</strong>, <strong>nabavku</strong>, <strong>ugovaranje</strong>, <strong>izvođenje</strong>, <strong>komunikaciju</strong> i <strong>finansije</strong> — da svi vide <strong>isti status</strong>, <strong>isti šifrarnik</strong> i <strong>iste odluke</strong>.",
      "product.body2":
        "Ne mora ceo sistem odjednom: krenete od <strong>modula</strong> koji vama trebaju, pa proširujete kako rastu potrebe.",
      "product.p1": "<strong>Tenderi</strong> i dokumentacija na jednom mestu",
      "product.p2": "<strong>Ponude</strong>, upiti i poređenje",
      "product.p3": "<strong>Ugovaranje</strong> od pozicije do ugovora",
      "product.p4": "<strong>Izvođenje</strong> — dinamika i količine",
      "product.p5": "<strong>Komunikacija</strong> i trag odluka",
      "product.p6": "<strong>Finansije</strong> i situacije u toku projekta",
      "product.cta": "Otvori sajt proizvoda",
      "product.deck": "Prezentacija",
      "contact.eyebrow": "Kontakt",
      "contact.h2": "Sledeći korak počinje ovde.",
      "contact.lead": "Kratak opis je dovoljan.",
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
      "form.sending": "Šaljemo…",
      "form.invalid": "Popunite obavezna polja.",
      "footer.tag": "Software development studio.",
      "footer.explore": "Istraži",
      "footer.product": "Proizvod",
      "footer.team": "Tim",
      "meta.title": "TacticUpster — software development studio",
      "meta.description":
        "TacticUpster — software development studio. Gradimo web platforme, mobilne aplikacije i softverska rešenja za firme koje žele da unaprede poslovanje.",
    },
    en: {
      "nav.work": "Services",
      "nav.stack": "Tech",
      "nav.product": "Product",
      "nav.contact": "Contact",
      "hero.h1": "Software development studio. From idea to software.",
      "hero.lead":
        "We build web platforms, mobile apps and software solutions — and offer consulting for companies that want to improve how they work.",
      "hero.cta": "Send an inquiry",
      "hero.stack": "What we use",
      "work.eyebrow": "Our services",
      "work.h2": "A professional team. Direct communication. Software people actually use.",
      "work.lead":
        "We work close to you: understand the problem, propose an approach and deliver software your people can start using right away — with no layers between you and the team doing the work.",
      "w1.t": "Web platforms",
      "w1.d": "Apps and systems that connect processes and data in one place, with a clear workflow.",
      "w2.t": "Mobile apps",
      "w2.d": "Phone apps that support people in the field, sales or service — connected to the rest of the system.",
      "w3.t": "Consulting and solutions",
      "w3.d": "We help you define what’s needed, then build or tailor software to your company.",
      "stack.eyebrow": "Technology",
      "stack.h2": "What we use to make the solution work in practice.",
      "stack.lead":
        "We pick tools for the problem — not for the trend. Integrations, cloud and languages should support the work, not make adoption harder.",
      "stack.int.t": "Integrations",
      "stack.int.api": "Financial APIs",
      "stack.arch.t": "Architecture solutions",
      "stack.arch.custom": "Custom software",
      "stack.cloud.t": "Cloud",
      "stack.lang.t": "Programming languages and tools",
      "product.eyebrow": "Product",
      "product.lead":
        "A platform for <strong>coordinating construction projects</strong> — <strong>one thread</strong> instead of five sources of truth.",
      "product.body":
        "<strong>Spreadsheets</strong>, <strong>email</strong>, folders and chat often hold the same project in different places. Collision Clean brings together <strong>tendering</strong>, <strong>procurement</strong>, <strong>contracting</strong>, <strong>execution</strong>, <strong>communication</strong> and <strong>finance</strong> — so everyone sees the <strong>same status</strong>, <strong>same codebook</strong> and <strong>same decisions</strong>.",
      "product.body2":
        "You don’t need the whole system on day one: start with the <strong>modules</strong> you need, then expand as requirements grow.",
      "product.p1": "<strong>Tenders</strong> and documentation in one place",
      "product.p2": "<strong>Offers</strong>, inquiries and comparison",
      "product.p3": "<strong>Contracting</strong> from BoQ item to contract",
      "product.p4": "<strong>Execution</strong> — schedule and quantities",
      "product.p5": "<strong>Communication</strong> and decision trail",
      "product.p6": "<strong>Finance</strong> and payment applications during the project",
      "product.cta": "Open product site",
      "product.deck": "Presentation",
      "contact.eyebrow": "Contact",
      "contact.h2": "The next step starts here.",
      "contact.lead": "A short note is enough.",
      "form.name": "Full name",
      "form.company": "Company",
      "form.email": "Email",
      "form.phone": "Phone",
      "form.optional": "(optional)",
      "form.message": "Message",
      "form.note": "We only use your details to reply to the inquiry.",
      "form.submit": "Send",
      "form.ok": "Thanks — message sent. We’ll get back soon.",
      "form.err": "Sending failed. Try again or email us directly.",
      "form.sending": "Sending…",
      "form.invalid": "Please fill in the required fields.",
      "footer.tag": "Software development studio.",
      "footer.explore": "Explore",
      "footer.product": "Product",
      "footer.team": "Team",
      "meta.title": "TacticUpster — software development studio",
      "meta.description":
        "TacticUpster — a software development studio. We build web platforms, mobile apps and software solutions for companies that want to improve how they work.",
    },
  };

  let lang = localStorage.getItem("tu_lang") || "sr";

  function t(key) {
    return (STRINGS[lang] && STRINGS[lang][key]) || STRINGS.sr[key] || key;
  }

  function setMeta(name, content, attr) {
    attr = attr || "name";
    var el = document.querySelector("meta[" + attr + '="' + name + '"]');
    if (el) el.setAttribute("content", content);
  }

  function applyDocumentMeta() {
    var title = t("meta.title");
    var desc = t("meta.description");
    document.title = title;
    setMeta("description", desc);
    setMeta("og:title", title, "property");
    setMeta("og:description", desc, "property");
    setMeta("og:locale", lang === "en" ? "en_US" : "sr_RS", "property");
    setMeta("twitter:title", title);
    setMeta("twitter:description", desc);
  }

  function applyLang() {
    document.documentElement.lang = lang;
    document.querySelectorAll("[data-i18n]").forEach(function (el) {
      const key = el.getAttribute("data-i18n");
      if (!key) return;
      el.textContent = t(key);
    });
    document.querySelectorAll("[data-i18n-html]").forEach(function (el) {
      const key = el.getAttribute("data-i18n-html");
      if (!key) return;
      el.innerHTML = t(key);
    });
    document.querySelectorAll(".lang-btn").forEach(function (btn) {
      btn.classList.toggle("is-active", btn.getAttribute("data-lang") === lang);
    });
    applyDocumentMeta();
  }

  function wireLang() {
    document.querySelectorAll(".lang-btn").forEach(function (btn) {
      btn.addEventListener("click", function () {
        lang = btn.getAttribute("data-lang") || "sr";
        localStorage.setItem("tu_lang", lang);
        applyLang();
      });
    });
  }

  function wireReveal() {
    const nodes = document.querySelectorAll(".reveal");
    if (!("IntersectionObserver" in window)) {
      nodes.forEach(function (n) {
        n.classList.add("is-in");
      });
      return;
    }
    const io = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (e) {
          if (e.isIntersecting) {
            e.target.classList.add("is-in");
            io.unobserve(e.target);
          }
        });
      },
      { threshold: 0.12, rootMargin: "0px 0px -6% 0px" }
    );
    nodes.forEach(function (n) {
      io.observe(n);
    });
  }

  const LINKEDIN_ICON =
    '<span class="footer-li-icon" aria-hidden="true">' +
    '<svg viewBox="0 0 24 24" width="18" height="18" focusable="false">' +
    '<path fill="currentColor" d="M20.45 20.45h-3.55v-5.57c0-1.33-.02-3.04-1.85-3.04-1.85 0-2.14 1.45-2.14 2.94v5.67H9.35V9h3.41v1.56h.05c.47-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28zM5.34 7.43a2.06 2.06 0 1 1 0-4.12 2.06 2.06 0 0 1 0 4.12zM7.12 20.45H3.56V9h3.56v11.45zM22.23 0H1.77C.79 0 0 .77 0 1.73v20.54C0 23.23.79 24 1.77 24h20.46c.98 0 1.77-.77 1.77-1.73V1.73C24 .77 23.21 0 22.23 0z"/>' +
    "</svg></span>";

  function wireTeam() {
    const list = document.getElementById("footer-team");
    if (!list) return;
    list.innerHTML = "";
    TEAM.forEach(function (person) {
      if (!person || !person.name) return;
      const li = document.createElement("li");
      const url = (person.linkedin || "").trim();
      const body =
        '<span class="footer-team-name">' +
        person.name +
        "</span>" +
        LINKEDIN_ICON;
      if (url) {
        const a = document.createElement("a");
        a.href = url;
        a.target = "_blank";
        a.rel = "noopener noreferrer";
        a.setAttribute("aria-label", person.name + " LinkedIn");
        a.innerHTML = body;
        li.appendChild(a);
      } else {
        li.innerHTML = body;
      }
      list.appendChild(li);
    });
  }

  function wireProductLinks() {
    const params = new URLSearchParams(window.location.search);
    const origin = (params.get("cc") || CC_ORIGIN).replace(/\/$/, "");
    const site = document.getElementById("cc-site-link");
    const deck = document.getElementById("cc-deck-link");
    const footerCc = document.getElementById("footer-cc-link");
    if (site) site.href = origin + "/";
    if (deck) deck.href = origin + "/prezentacija/";
    if (footerCc) footerCc.href = origin + "/";
  }

  function hasFormspree() {
    const ep = (FORMSPREE_ENDPOINT || "").trim();
    return (
      ep.startsWith("https://formspree.io/f/") &&
      !ep.includes("xxxxxx") &&
      ep.length > "https://formspree.io/f/".length + 3
    );
  }

  function showFormStatus(el, msg, ok) {
    el.hidden = false;
    el.classList.remove("is-ok", "is-err");
    el.classList.add(ok ? "is-ok" : "is-err");
    el.textContent = msg;
  }

  async function postContact(payload, formData) {
    if (hasFormspree()) {
      const res = await fetch(FORMSPREE_ENDPOINT.trim(), {
        method: "POST",
        headers: { Accept: "application/json" },
        body: formData,
      });
      if (!res.ok) throw new Error("formspree");
      return;
    }

    const res = await fetch(CONTACT_ENDPOINT, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify({
        name: payload.name,
        company: payload.company,
        email: payload.email,
        phone: payload.phone,
        message: payload.message,
      }),
    });
    const json = await res.json().catch(function () {
      return {};
    });
    if (!res.ok || !json.ok) throw new Error("contact");
  }

  function wireForm() {
    const form = document.getElementById("contact-form");
    const status = document.getElementById("form-status");
    if (!form || !status) return;
    const submitBtn = form.querySelector('[type="submit"]');

    form.addEventListener("submit", async function (e) {
      e.preventDefault();
      status.hidden = true;
      status.classList.remove("is-ok", "is-err");

      if (!form.checkValidity()) {
        showFormStatus(status, t("form.invalid"), false);
        form.reportValidity();
        return;
      }

      const data = new FormData(form);
      if ((data.get("_gotcha") || "").toString().trim() !== "") {
        showFormStatus(status, t("form.ok"), true);
        form.reset();
        return;
      }

      const payload = {
        name: (data.get("name") || "").toString().trim(),
        company: (data.get("company") || "").toString().trim(),
        email: (data.get("email") || "").toString().trim(),
        phone: (data.get("phone") || "").toString().trim(),
        message: (data.get("message") || "").toString().trim(),
        _subject: "TacticUpster — upit sa sajta",
      };

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = t("form.sending");
      }

      try {
        await postContact(payload, data);
        showFormStatus(status, t("form.ok"), true);
        form.reset();
      } catch (err) {
        showFormStatus(status, t("form.err"), false);
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = t("form.submit");
        }
      }
    });
  }

  document.getElementById("year").textContent = String(new Date().getFullYear());
  wireLang();
  applyLang();
  wireReveal();
  wireTeam();
  wireProductLinks();
  wireForm();
})();
