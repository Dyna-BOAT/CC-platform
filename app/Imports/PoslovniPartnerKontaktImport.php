<?php

namespace App\Imports;

use App\Models\KontaktOsoba;
use App\Models\PoslovniPartner;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class PoslovniPartnerKontaktImport implements ToCollection, WithHeadingRow, SkipsEmptyRows
{
    private int|null $actorUserId;

    private int $partnersCreated = 0;
    private int $partnersUpdated = 0;
    private int $contactsCreated = 0;

    /** @var array<int, array{row:int,error:string}> */
    private array $errors = [];

    public function __construct(?int $actorUserId)
    {
        $this->actorUserId = $actorUserId;
    }

    public function collection(Collection $rows)
    {
        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2; // heading row is 1

            try {
                $partnerNaziv = $this->s($row['partner_naziv'] ?? null);
                $partnerTip = $this->s($row['partner_tip'] ?? null);
                $partnerEmail = $this->s($row['partner_email'] ?? null);
                $partnerPib = $this->s($row['partner_pib'] ?? null);
                $partnerIdent = $this->s($row['partner_identifikacioni_broj'] ?? null);
                $partnerMesto = $this->s($row['partner_mesto'] ?? null);
                $partnerDrzava = $this->s($row['partner_drzava'] ?? null);

                $subcategoryId = $this->intOrNull($row['partner_subcategory_id'] ?? null);
                $brojDanaPlacanja = $this->intOrNull($row['partner_broj_dana_placanja'] ?? null);
                $datumPlacanja = $this->dateOrNull($row['partner_datum_placanja'] ?? null);

                if ($partnerNaziv === '' || $partnerMesto === '' || $partnerDrzava === '' || $partnerPib === '' || $partnerIdent === '') {
                    $this->errors[] = ['row' => $rowNumber, 'error' => 'Nedostaju obavezna polja partnera (naziv/mesto/drzava/pib/identifikacioni_broj).'];
                    continue;
                }

                if ($partnerTip !== '' && ! in_array($partnerTip, ['investitor', 'podizvodjac', 'dobavljac', 'projektant', 'ostalo'], true)) {
                    $this->errors[] = ['row' => $rowNumber, 'error' => "Neispravan partner_tip: {$partnerTip}"];
                    continue;
                }

                $lookup = ['pib' => $partnerPib];
                if ($partnerPib === '') {
                    $lookup = ['naziv' => $partnerNaziv];
                }

                $data = [
                    'naziv' => $partnerNaziv,
                    'email' => $partnerEmail !== '' ? $partnerEmail : null,
                    'pib' => $partnerPib !== '' ? $partnerPib : null,
                    'identifikacioni_broj' => $partnerIdent,
                    'mesto' => $partnerMesto,
                    'drzava' => $partnerDrzava,
                    'tip' => $partnerTip !== '' ? $partnerTip : null,
                    'subcategory_id' => $subcategoryId,
                    'broj_dana_placanja' => $brojDanaPlacanja,
                    'datum_placanja' => $datumPlacanja,
                    'user_id' => $this->actorUserId,
                ];

                $partner = PoslovniPartner::query()->where($lookup)->first();
                if ($partner) {
                    $partner->fill($data);
                    $partner->save();
                    $this->partnersUpdated++;
                } else {
                    $partner = PoslovniPartner::create($data);
                    $this->partnersCreated++;
                }

                $kontaktIme = $this->s($row['kontakt_ime'] ?? null);
                $kontaktPrezime = $this->s($row['kontakt_prezime'] ?? null);
                $kontaktEmail = $this->s($row['kontakt_email'] ?? null);
                $kontaktTelefon = $this->s($row['kontakt_telefon'] ?? null);
                $kontaktPozicija = $this->s($row['kontakt_pozicija'] ?? null);

                $kontaktPunoIme = trim($kontaktIme);
                if ($kontaktPrezime !== '' && ($kontaktPunoIme === '' || ! str_contains(mb_strtolower($kontaktPunoIme), mb_strtolower($kontaktPrezime)))) {
                    $kontaktPunoIme = trim($kontaktPunoIme . ' ' . $kontaktPrezime);
                }

                $hasAnyKontakt = ($kontaktPunoIme !== '' || $kontaktEmail !== '' || $kontaktTelefon !== '' || $kontaktPozicija !== '');
                if ($hasAnyKontakt) {
                    if ($kontaktPunoIme === '') {
                        $this->errors[] = ['row' => $rowNumber, 'error' => 'Kontakt je delimično popunjen (ime i prezime su obavezni ako postoji kontakt).'];
                        continue;
                    }

                    $contactQuery = KontaktOsoba::query()->where('partner_id', $partner->id);
                    if ($kontaktEmail !== '') {
                        $contactQuery->where('email', $kontaktEmail);
                    } else {
                        $contactQuery->where('ime', $kontaktPunoIme);
                    }

                    $existing = $contactQuery->first();
                    if (!$existing) {
                        $partner->kontakti()->create([
                            'ime' => $kontaktPunoIme,
                            'prezime' => null,
                            'email' => $kontaktEmail !== '' ? $kontaktEmail : null,
                            'telefon' => $kontaktTelefon !== '' ? $kontaktTelefon : null,
                            'pozicija' => $kontaktPozicija !== '' ? $kontaktPozicija : null,
                        ]);
                        $this->contactsCreated++;
                    }
                }
            } catch (\Throwable $e) {
                $this->errors[] = ['row' => $rowNumber, 'error' => $e->getMessage()];
            }
        }
    }

    public function result(): array
    {
        return [
            'partners_created' => $this->partnersCreated,
            'partners_updated' => $this->partnersUpdated,
            'contacts_created' => $this->contactsCreated,
            'errors' => $this->errors,
        ];
    }

    private function s($value): string
    {
        if ($value === null) return '';
        $v = trim((string) $value);
        return Str::of($v)->replace("\u{00A0}", ' ')->trim()->toString();
    }

    private function intOrNull($value): ?int
    {
        $v = $this->s($value);
        if ($v === '') return null;
        if (!ctype_digit($v)) return null;
        return (int) $v;
    }

    private function dateOrNull($value): ?string
    {
        $v = $this->s($value);
        if ($v === '') return null;
        // Expect YYYY-MM-DD from template
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        return $v;
    }
}

