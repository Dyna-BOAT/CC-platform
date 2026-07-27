---
title: Prioritet JM i količine pri spajanju redova
tags: kolicina, jm, merger, kutija, kom
---

# JM i količina — pravila pri spajanju

## Prioritet jedinice mere

Kada merger spaja dva reda iste stavke, bira JM po prioritetu:

1. `kom`
2. `m2` / `m²`
3. `m'` / `m´`
4. `kg`, `t`
5. `paušalno` / `pausalno`
6. `komplet`, `kpl`
7. `kutija` (rezervni materijal / pakovanje — ne glavna količina radova)

## Količina nula

- `JM` kao tekst u koloni jedinice (header echo) — ignorisati
- Količina 0 sa `needs_ai` — proveriti da li je red nastavak koji treba spojiti, ne nova stavka

## Derivacija iz ukupno / cena

Ako je količina prazna ali postoje jedinična cena i ukupno:

`kolicina = ukupno / cena` (`PredmerQuantityResolver`, status `derived_from_total`).

## Tip angažovanja (AI)

- **materijal**: nabavka, isporuka, „Nabavka materijala i…” bez dominantnog rada
- **rad**: demontaža, čišćenje, montaža ako je eksplicitno samo rad
- **radimaterijal**: većina građevinskih pozicija (ugradnja + materijal)
