<?php

namespace App\Imports;

use App\Models\KontaktOsoba;
use App\Models\PoslovniPartner;
use App\Services\Partners\NoviPoslovniPartnerNotifier;
use App\Services\Partners\PoslovniPartnerActivityLogger;
use App\Support\PoslovniPartnerTaxonomy;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class PoslovniPartnerKontaktImport implements ToCollection, WithHeadingRow, SkipsEmptyRows
{
    private int|null $actorUserId;

    private bool $canImportResearchFields;

    private PoslovniPartnerActivityLogger $activity;

    private int $partnersCreated = 0;

    private int $partnersUpdated = 0;

    private int $contactsCreated = 0;

    /** @var array<int, array{row:int,error:string}> */
    private array $errors = [];

    public function __construct(?int $actorUserId, bool $canImportResearchFields = false)
    {
        $this->actorUserId = $actorUserId;
        $this->canImportResearchFields = $canImportResearchFields;
        $this->activity = app(PoslovniPartnerActivityLogger::class);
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

                $tipPartneraRaw = $this->s($row['partner_tip_partnera'] ?? $row['tip_partnera'] ?? null);
                $delatnostRaw = $this->s($row['partner_delatnost'] ?? $row['delatnost'] ?? null);
                $primarnaDelatnost = $this->s($row['partner_primarna_delatnost'] ?? $row['primarna_delatnost'] ?? null);
                $partnerStatus = $this->s($row['partner_status'] ?? null);
                $partnerStatusKomentar = $this->s($row['partner_status_komentar'] ?? null);

                if ($partnerNaziv === '' || $partnerMesto === '' || $partnerDrzava === '' || $partnerPib === '' || $partnerIdent === '') {
                    $this->errors[] = ['row' => $rowNumber, 'error' => 'Nedostaju obavezna polja partnera (naziv/mesto/drzava/pib/identifikacioni_broj).'];
                    continue;
                }

                if ($partnerTip !== '' && ! in_array($partnerTip, ['investitor', 'podizvodjac', 'dobavljac', 'projektant', 'ostalo'], true)) {
                    $this->errors[] = ['row' => $rowNumber, 'error' => "Neispravan partner_tip (uloga): {$partnerTip}"];
                    continue;
                }

                $allowedStatuses = ['proveriti_bilanse', 'aktivan', 'potencijalni_partner', 'nije_za_saradnju'];
                if ($partnerStatus !== '' && ! in_array($partnerStatus, $allowedStatuses, true)) {
                    $this->errors[] = ['row' => $rowNumber, 'error' => "Neispravan partner_status: {$partnerStatus}"];
                    continue;
                }

                $tipResolved = PoslovniPartnerTaxonomy::resolveTipPartneraKeys($tipPartneraRaw !== '' ? $tipPartneraRaw : null);
                if ($tipResolved['invalid'] !== []) {
                    $this->errors[] = [
                        'row' => $rowNumber,
                        'error' => 'Neispravan tip partnera: '.implode(', ', $tipResolved['invalid'])
                            .' (koristite ključ ili naziv; više vrednosti odvojite sa | ili ;)',
                    ];
                    continue;
                }

                $delatnostResolved = PoslovniPartnerTaxonomy::resolveDelatnostKeys($delatnostRaw !== '' ? $delatnostRaw : null);
                if ($delatnostResolved['invalid'] !== []) {
                    $this->errors[] = [
                        'row' => $rowNumber,
                        'error' => 'Neispravna delatnost: '.implode(', ', $delatnostResolved['invalid'])
                            .' (koristite ključ ili naziv; više vrednosti odvojite sa | ili ;)',
                    ];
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
                    'tip_partnera' => $tipResolved['ok'] !== [] ? $tipResolved['ok'] : null,
                    'delatnost' => $delatnostResolved['ok'] !== [] ? $delatnostResolved['ok'] : null,
                    'primarna_delatnost' => $primarnaDelatnost !== '' ? $primarnaDelatnost : null,
                    'partner_status' => $partnerStatus !== '' ? $partnerStatus : null,
                    'partner_status_komentar' => $partnerStatusKomentar !== '' ? $partnerStatusKomentar : null,
                    'subcategory_id' => $subcategoryId,
                    'broj_dana_placanja' => $brojDanaPlacanja,
                    'datum_placanja' => $datumPlacanja,
                    'user_id' => $this->actorUserId,
                ];

                if ($this->canImportResearchFields) {
                    $prihod = $this->decimalOrNull($row['partner_prihod_2025'] ?? $row['prihod_2025'] ?? null);
                    $brojZaposlenih = $this->intOrNull($row['partner_broj_zaposlenih'] ?? $row['broj_zaposlenih'] ?? null);
                    $data['prihod_2025'] = $prihod;
                    $data['broj_zaposlenih'] = $brojZaposlenih;
                }

                $partner = PoslovniPartner::query()->where($lookup)->first();
                if ($partner) {
                    $before = $this->activity->partnerSnapshot($partner);
                    $partner->fill($data);
                    $partner->save();
                    $partner->refresh();
                    $changes = $this->activity->diffAttributes(
                        $before,
                        $this->activity->partnerSnapshot($partner)
                    );
                    if ($changes !== []) {
                        $this->activity->log($partner, 'import', 'Ažuriranje partnera preko Excel importa', [
                            'changes' => $changes,
                        ], null, $this->actorUserId);
                    }
                    $this->partnersUpdated++;
                } else {
                    $partner = PoslovniPartner::create($data);
                    $this->activity->log($partner, 'import', 'Kreiranje partnera preko Excel importa', [
                        'snapshot' => $this->activity->partnerSnapshot($partner),
                    ], null, $this->actorUserId);
                    $this->partnersCreated++;
                    app(NoviPoslovniPartnerNotifier::class)->notify($partner);
                }

                $kontaktIme = $this->s($row['kontakt_ime'] ?? null);
                $kontaktPrezime = $this->s($row['kontakt_prezime'] ?? null);
                $kontaktEmail = $this->s($row['kontakt_email'] ?? null);
                $kontaktTelefon = $this->s($row['kontakt_telefon'] ?? null);
                $kontaktPozicija = $this->s($row['kontakt_pozicija'] ?? null);

                $kontaktPunoIme = trim($kontaktIme);
                if ($kontaktPrezime !== '' && ($kontaktPunoIme === '' || ! str_contains(mb_strtolower($kontaktPunoIme), mb_strtolower($kontaktPrezime)))) {
                    $kontaktPunoIme = trim($kontaktPunoIme.' '.$kontaktPrezime);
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
                    if (! $existing) {
                        $created = $partner->kontakti()->create([
                            'ime' => $kontaktPunoIme,
                            'prezime' => null,
                            'email' => $kontaktEmail !== '' ? $kontaktEmail : null,
                            'telefon' => $kontaktTelefon !== '' ? $kontaktTelefon : null,
                            'pozicija' => $kontaktPozicija !== '' ? $kontaktPozicija : null,
                        ]);
                        $this->activity->logKontaktCreated($partner, $created);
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
        if ($value === null) {
            return '';
        }
        $v = trim((string) $value);

        return Str::of($v)->replace("\u{00A0}", ' ')->trim()->toString();
    }

    private function intOrNull($value): ?int
    {
        $v = $this->s($value);
        if ($v === '') {
            return null;
        }
        if (preg_match('/^\d+(\.0+)?$/', $v)) {
            return (int) $v;
        }
        if (! ctype_digit($v)) {
            return null;
        }

        return (int) $v;
    }

    private function decimalOrNull($value): ?string
    {
        $v = $this->s($value);
        if ($v === '') {
            return null;
        }
        $normalized = str_replace([' ', "\u{00A0}"], '', $v);
        if (str_contains($normalized, ',') && str_contains($normalized, '.')) {
            $normalized = str_replace('.', '', $normalized);
            $normalized = str_replace(',', '.', $normalized);
        } else {
            $normalized = str_replace(',', '.', $normalized);
        }
        if (! is_numeric($normalized)) {
            return null;
        }

        return number_format((float) $normalized, 2, '.', '');
    }

    private function dateOrNull($value): ?string
    {
        $v = $this->s($value);
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }

        return $v;
    }
}
