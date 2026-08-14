# PDF normativi → Qdrant

## Opseg prve faze

Panel **AI → Baza građevinskih normativa** služi za:

1. masovni upload PDF normativa u privatni Laravel storage;
2. detekciju duplikata po SHA-256 sadržaja;
3. OCR skenova u nastavivim paketima strana;
4. čuvanje teksta svake strane u MySQL-u;
5. spajanje kompletnog dokumenta u `ai_documents`;
6. embedding i upis u Qdrant kolekciju `scp_normativi`.

Predlozi grupa, vrsta, pozicija i podpozicija nisu deo prve faze. Oni će se
generisati tek kada se završi unos izvora, uz obaveznu ljudsku potvrdu pre
izmene šifarnika.

## Preduslovi

- izvršene Laravel migracije;
- aktivan database queue worker;
- dostupan Ollama embedding servis;
- dostupan PaddleOCR API;
- PaddleOCR API verzija 1.2+ sa `start_page`, `end_page` i `include_pages`.

Primer konfiguracije je u `.env.ai.example`.

## Nastavak posle greške

Svaka OCR strana se čuva u `normativ_document_pages`. Ponovna obrada traži
prvu nedostajuću stranu i ne ponavlja uspešno sačuvane pakete. Kada su sve
strane završene, dokument prelazi na Qdrant indeksiranje.

## Izvor istine

- originalni PDF: privatni disk `storage/app/private/ai/normativi`;
- OCR i status obrade: MySQL;
- semantička pretraga: Qdrant `scp_normativi`;
- potvrđene kategorije i buduća mapiranja: MySQL.
