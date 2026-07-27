---
title: Više sheet-ova u jednom predmeru
tags: sheet, krov, fasada, spoljasnje, sortiranje
sheet_keywords: krov, fasada, spoljasnje, eksterijer
---

# Više sheet-ova — KROV, ENTERIJER, SPOLJAŠNJE

## Problem mešanja pozicija

Isti broj pozicije na različitim sheet-ovima **nije ista stavka**:

| Sheet | Poz 1 može biti |
|-------|-----------------|
| ENTERIJER | Demontaža mobilijara restorana |
| KROV I FASADA | Demontaža drvenih letvica fasade |
| SPOLJAŠNJE UREĐENJE | Demontaža nameštaja bašte |

Sort i match **uvek unutar sheet-a / grupe radova**, nikad globalno samo po broju.

## Mapiranje na pripremi predmera

Za svaki sheet na formi izabrati odgovarajuću **grupu radova** iz šifarnika.  
Bez mape (`grupa_radova_id` prazno) stavke idu u dinamiku bez kategorije.

## AI faza podugovaranja po sheet-u (predlog)

| Sheet | Tipična faza u napomeni |
|-------|-------------------------|
| KROV I FASADA | Krov / fasada / hidroizolacija |
| ENTERIJER | Enterijer / opremanje |
| SPOLJAŠNJE | Spoljašnje uređenje / bašta |

Prvi deo napomene (pre zareza) koristi plan podugovaranja za grupisanje stavki.
