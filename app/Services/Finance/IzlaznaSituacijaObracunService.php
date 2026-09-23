<?php

namespace App\Services\Finance;

use App\Models\Project;
use App\Models\SituacijaIzlazna;
use App\Models\UgovorInvestitor;
use App\Support\SituacijaObracunHelper;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class IzlaznaSituacijaObracunService
{
    public const LIMIT_PRE_PRIMOPREDAJA = 0.90;

    public function ugovorenaVrednost(?UgovorInvestitor $ugovor): float
    {
        if (! $ugovor) {
            return 0.0;
        }

        $base = (float) ($ugovor->vrednost_ugovora ?? 0);
        $anexi = $ugovor->relationLoaded('anexi')
            ? (float) $ugovor->anexi->sum('vrednost_ugovora')
            : (float) $ugovor->anexi()->sum('vrednost_ugovora');

        return round($base + $anexi, 2);
    }

    /** Da li se na privremenim situacijama zadržava depozit (garancija dobro izvršenje). */
    public function imaZadrzavanjeDepozita(UgovorInvestitor $ugovor): bool
    {
        return $this->depozitProcenat($ugovor) > 0;
    }

    /**
     * Procenat depozita sa ugovora investitora (polje depozit %, pa garancija dobro izvršenje).
     */
    public function depozitProcenat(UgovorInvestitor $ugovor): float
    {
        if ($ugovor->depozit !== null && (float) $ugovor->depozit > 0) {
            return round(min(100.0, max(0.0, (float) $ugovor->depozit)), 2);
        }

        $p = $ugovor->retencija_dobro_izvrsenje_procenat ?? $ugovor->garancija_procenat ?? null;
        if ($p !== null && (float) $p > 0
            && ((bool) $ugovor->garancija_dobro_izvrsenje_posla || (bool) $ugovor->garancija_depozit)) {
            return round(min(100.0, max(0.0, (float) $p)), 2);
        }

        if ((bool) $ugovor->garancija_dobro_izvrsenje_posla) {
            return 10.0;
        }

        return 0.0;
    }

    /** @deprecated Koristiti depozitProcenat() — zadržano radi kompatibilnosti. */
    public function retencijaProcenat(UgovorInvestitor $ugovor): float
    {
        return $this->depozitProcenat($ugovor);
    }

    public function avansProcenat(UgovorInvestitor $ugovor): float
    {
        return max(0.0, min(100.0, (float) ($ugovor->avans ?? 0)));
    }

    public function imaPrimopredaju(UgovorInvestitor $ugovor): bool
    {
        if (! empty($ugovor->primopredaja_datum)) {
            return true;
        }

        return trim((string) ($ugovor->primopredaja ?? '')) !== '';
    }

    /**
     * @param  Collection<int, SituacijaIzlazna>  $situacije
     */
    public function buildSaldo(UgovorInvestitor $ugovor, Collection $situacije): array
    {
        $ugovoreno = $this->ugovorenaVrednost($ugovor);
        $avansProc = $this->avansProcenat($ugovor);
        $avansIznos = round($ugovoreno * $avansProc / 100, 2);

        $sorted = $situacije
            ->filter(fn (SituacijaIzlazna $s) => in_array((string) ($s->tip ?? ''), ['avans', 'privremena', 'konacna'], true))
            ->sortBy(fn (SituacijaIzlazna $s) => $this->sortKey($s))
            ->values();

        $columns = [];
        $sumBruto = 0.0;
        $sumOpravdanAvans = 0.0;
        $sumZadrzavanjeOstalo = 0.0;
        $sumZaNaplatu = 0.0;
        $prethodniKumProc = 0.0;
        $prethodniKumZaOpis = 0.0;
        $zatvorenAvans = 0.0;
        $ukupnoRetencija = 0.0;
        $sumBrutoRadova = 0.0;
        $ukupnoZadrzaniDepozit = 0.0;
        $depozitProc = $this->depozitProcenat($ugovor);

        foreach ($sorted as $s) {
            $obr = is_array($s->obracun_json) ? $s->obracun_json : [];
            if ($obr === [] && $s->vrednost !== null) {
                $obr = $this->reconstructFromStored($ugovor, $s);
            }

            $tip = (string) ($s->tip ?? '');
            $bruto = (float) ($obr['bruto'] ?? 0);

            $col = $this->columnFromObracun($s, $obr);
            $col['opis'] = $this->opisObracuna(
                $tip,
                $obr,
                $ugovoreno,
                $prethodniKumZaOpis,
                $avansProc,
                $avansIznos,
                $depozitProc,
                $this->imaZadrzavanjeDepozita($ugovor),
            );
            $columns[] = $col;

            $sumBruto += $bruto;
            if ($tip !== 'avans') {
                $sumBrutoRadova += $bruto;
            }
            if (in_array($tip, ['privremena', 'konacna'], true)) {
                $sumOpravdanAvans += (float) ($obr['odbitak_avans_iznos'] ?? 0);
            }
            $sumZaNaplatu += $tip === 'avans'
                ? $bruto
                : (float) ($obr['za_naplatu'] ?? (float) ($s->vrednost ?? 0));
            if (in_array($tip, ['privremena', 'konacna'], true)) {
                $prethodniKumProc = max(
                    $prethodniKumProc,
                    (float) ($obr['kumulativni_procenat'] ?? $s->procenat_izvedenih_radova ?? 0)
                );
            }
            if ($tip === 'privremena') {
                $prethodniKumZaOpis = max(
                    $prethodniKumZaOpis,
                    (float) ($obr['kumulativni_procenat'] ?? $s->procenat_izvedenih_radova ?? 0)
                );
                $ukupnoZadrzaniDepozit += (float) ($obr['depozit_iznos'] ?? $obr['retencija'] ?? 0);
            }
        }

        if ($sumOpravdanAvans > 0.0001) {
            foreach ($columns as &$col) {
                if ((string) ($col['tip'] ?? '') !== 'avans') {
                    continue;
                }
                $col['opravdan_avans'] = round($sumOpravdanAvans, 2);
                $col['odbitak_avans'] = null;
                $col['zadrzavanje_ostalo'] = 0.0;
                $col['retencija'] = 0.0;
                break;
            }
            unset($col);
        } else {
            SituacijaObracunHelper::applyAvansColumnStanje($columns, $avansIznos, $prethodniKumProc);
            foreach ($columns as $col) {
                if ((string) ($col['tip'] ?? '') === 'avans') {
                    $sumOpravdanAvans = SituacijaObracunHelper::opravdanAvansUKoloni($col);
                    $sumZadrzavanjeOstalo = (float) ($col['zadrzavanje_ostalo'] ?? $col['retencija'] ?? 0);
                    $ukupnoRetencija = SituacijaObracunHelper::pocetnaRetencijaNaAvansu($col);
                    break;
                }
            }
        }

        if ($ukupnoZadrzaniDepozit > 0) {
            $ukupnoRetencija = round($ukupnoZadrzaniDepozit, 2);
        }

        $zatvorenAvans = $sumOpravdanAvans;
        $iskoriscenoDoPrimopredaje = $sumZaNaplatu + $sumZadrzavanjeOstalo + $ukupnoZadrzaniDepozit;
        $limit90 = round($ugovoreno * self::LIMIT_PRE_PRIMOPREDAJA, 2);

        return [
            'ugovoreno' => $ugovoreno,
            'valuta' => $ugovor->valutaKod(),
            'avans_procenat' => $avansProc,
            'avans_iznos' => $avansIznos,
            'depozit_procenat' => $depozitProc,
            'retencija_procenat' => $depozitProc,
            'primopredaja' => $this->imaPrimopredaju($ugovor),
            'limit_90' => $limit90,
            'iskorisceno_do_primopredaje' => round($iskoriscenoDoPrimopredaje, 2),
            'preostalo_do_limita_90' => round(max(0, $limit90 - $iskoriscenoDoPrimopredaje), 2),
            'zatvoren_avans' => round($zatvorenAvans, 2),
            'preostali_avans' => round(max(0, $avansIznos - $zatvorenAvans), 2),
            'ukupno_retencija' => round($ukupnoRetencija, 2),
            'ukupno_depozit' => round($ukupnoZadrzaniDepozit, 2),
            'ukupno_za_naplatu' => round($sumZaNaplatu, 2),
            'preostalo_za_fakturisanje' => round(max(0, $ugovoreno - $sumBrutoRadova), 2),
            'kumulativni_procenat' => $prethodniKumProc,
            'columns' => $columns,
            'sums' => [
                'bruto' => round($sumBruto, 2),
                'bruto_radova' => round($sumBrutoRadova, 2),
                'opravdan_avans' => round($sumOpravdanAvans, 2),
                'odbitak_avans_iznos' => round($sumOpravdanAvans, 2),
                'retencija' => round($sumZadrzavanjeOstalo, 2),
                'za_naplatu' => round($sumZaNaplatu, 2),
            ],
        ];
    }

    /**
     * @param  Collection<int, SituacijaIzlazna>  $postojece
     * @return array{ok: bool, errors: list<string>, obracun: array<string, mixed>, saldo?: array<string, mixed>}
     */
    public function preview(
        UgovorInvestitor $ugovor,
        Collection $postojece,
        string $tip,
        ?float $procenat = null,
        ?int $excludeId = null,
        ?float $brutoRucno = null,
    ): array {
        $errors = [];
        $ugovoreno = $this->ugovorenaVrednost($ugovor);
        if ($ugovoreno <= 0) {
            return ['ok' => false, 'errors' => ['Ugovorena vrednost nije definisana.'], 'obracun' => []];
        }

        $filtered = $postojece->filter(fn (SituacijaIzlazna $s) => $excludeId === null || (int) $s->id !== $excludeId);
        $saldo = $this->buildSaldo($ugovor, $filtered);

        try {
            $obracun = match ($tip) {
                'avans' => $this->obracunAvans($ugovor, $ugovoreno, $procenat, $filtered, $brutoRucno),
                'privremena' => $this->obracunPrivremena($ugovor, $ugovoreno, $procenat, $saldo, $brutoRucno),
                'konacna' => $this->obracunKonacna($ugovor, $ugovoreno, $saldo, $brutoRucno),
                default => throw new \InvalidArgumentException('Nepoznat tip situacije za obračun.'),
            };
        } catch (\InvalidArgumentException $e) {
            return ['ok' => false, 'errors' => [$e->getMessage()], 'obracun' => [], 'saldo' => $saldo];
        }

        if ($tip === 'privremena' && ! $this->imaPrimopredaju($ugovor)) {
            $novaIskoriscenost = $saldo['iskorisceno_do_primopredaje']
                + (float) $obracun['za_naplatu']
                + (float) ($obracun['retencija'] ?? 0)
                + (float) ($obracun['odbitak_avans_iznos'] ?? 0);
            if ($novaIskoriscenost > $saldo['limit_90'] + 0.01) {
                $errors[] = sprintf(
                    'Prekoračen limit od 90%% ugovorene vrednosti pre primopredaje (limit: %s, posle ove situacije: %s).',
                    SituacijaObracunHelper::formatIznosValuta((float) $saldo['limit_90'], $saldo['valuta'] ?? 'RSD'),
                    SituacijaObracunHelper::formatIznosValuta($novaIskoriscenost, $saldo['valuta'] ?? 'RSD')
                );
            }
        }

        if ($tip === 'konacna' && (float) $saldo['preostali_avans'] > 0.01) {
            $errors[] = 'Pre konačne situacije kumulativni % izvršenja mora biti 100% (zatvoren avans u koloni Avans).';
        }

        $novaBrutoRadova = (float) $saldo['sums']['bruto_radova'] + (float) ($obracun['bruto'] ?? 0);
        if ($tip !== 'avans' && $novaBrutoRadova > $ugovoreno + 0.01) {
            $errors[] = 'Ukupno fakturisano bi premašilo ugovorenu vrednost.';
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'obracun' => $obracun,
            'saldo' => $saldo,
        ];
    }

    /**
     * @param  Collection<int, SituacijaIzlazna>  $postojece
     * @return array<string, mixed>
     */
    private function obracunAvans(UgovorInvestitor $ugovor, float $ugovoreno, ?float $procenat, Collection $postojece, ?float $brutoRucno = null): array
    {
        if ($postojece->contains(fn (SituacijaIzlazna $s) => (string) $s->tip === 'avans')) {
            throw new \InvalidArgumentException('Avansna situacija za ovaj ugovor već postoji.');
        }

        $avansProc = $procenat !== null && $procenat > 0
            ? min(100.0, (float) $procenat)
            : $this->avansProcenat($ugovor);

        if ($brutoRucno !== null && $brutoRucno > 0) {
            $bruto = round($brutoRucno, 2);
            if ($avansProc <= 0 && $ugovoreno > 0) {
                $avansProc = min(100.0, round($bruto / $ugovoreno * 100, 2));
            }
        } else {
            if ($avansProc <= 0) {
                throw new \InvalidArgumentException('Unesite vrednost situacije (bruto) ili procenat avansa na ugovoru.');
            }
            $bruto = round($ugovoreno * $avansProc / 100, 2);
        }
        $zaNaplatu = round($bruto, 2);

        $obr = SituacijaObracunHelper::withOpravdanAvans([
            'tip' => 'avans',
            'kumulativni_procenat' => $avansProc,
            'bruto' => $bruto,
            'bruto_izvor' => ($brutoRucno !== null && $brutoRucno > 0) ? 'rucno' : 'procenat',
            'retencija' => 0.0,
            'za_naplatu' => $zaNaplatu,
            'oslobodjena_retencija' => 0.0,
        ], 0.0);
        $obr['retencija_pocetna'] = 0.0;
        $obr['opis'] = $this->opisObracuna(
            'avans',
            $obr,
            $ugovoreno,
            0.0,
            $avansProc,
            $bruto,
            0.0,
            false,
        );

        return $obr;
    }

    /**
     * @param  array<string, mixed>  $saldo
     * @return array<string, mixed>
     */
    private function obracunPrivremena(UgovorInvestitor $ugovor, float $ugovoreno, ?float $procenat, array $saldo, ?float $brutoRucno = null): array
    {
        $prethodniKum = (float) $saldo['kumulativni_procenat'];
        $tekuciKum = null;
        $brutoIzvor = 'procenat';

        if ($brutoRucno !== null && $brutoRucno > 0) {
            $bruto = round($brutoRucno, 2);
            $brutoIzvor = 'rucno';
            if ($procenat !== null && $procenat > 0) {
                $tekuciKum = min(100.0, (float) $procenat);
                if ($tekuciKum <= $prethodniKum + 0.0001) {
                    throw new \InvalidArgumentException('Kumulativni procenat mora biti veći od prethodnog (' . SituacijaObracunHelper::formatProcenat($prethodniKum) . '%).');
                }
            }
        } else {
            if ($procenat === null || $procenat <= 0) {
                throw new \InvalidArgumentException('Unesite vrednost situacije (bruto) ili kumulativni procenat izvedenih radova.');
            }

            $tekuciKum = min(100.0, (float) $procenat);
            if ($tekuciKum <= $prethodniKum + 0.0001) {
                throw new \InvalidArgumentException('Kumulativni procenat mora biti veći od prethodnog (' . SituacijaObracunHelper::formatProcenat($prethodniKum) . '%).');
            }

            $bruto = round($ugovoreno * ($tekuciKum - $prethodniKum) / 100, 2);
        }

        $zaNaplatu = $bruto;
        $avansProc = (float) $saldo['avans_procenat'];
        $depozitProc = $this->imaZadrzavanjeDepozita($ugovor) ? $this->depozitProcenat($ugovor) : 0.0;
        $odbitakAvansIznos = round($bruto * $avansProc / 100, 2);
        $depozitIznos = round($bruto * $depozitProc / 100, 2);
        if ($odbitakAvansIznos > 0 || $depozitIznos > 0) {
            $zaNaplatu = round(max(0, $bruto - $odbitakAvansIznos - $depozitIznos), 2);
        }

        $obr = SituacijaObracunHelper::withOpravdanAvans([
            'tip' => 'privremena',
            'bruto' => $bruto,
            'bruto_izvor' => $brutoIzvor,
            'odbitak_avans_iznos' => $odbitakAvansIznos,
            'depozit_procenat' => $depozitProc,
            'depozit_iznos' => $depozitIznos,
            'retencija' => $depozitIznos,
            'za_naplatu' => $zaNaplatu,
            'oslobodjena_retencija' => 0.0,
        ], 0.0);
        if ($tekuciKum !== null) {
            $obr['kumulativni_procenat'] = $tekuciKum;
        }
        $obr['opis'] = $this->opisObracuna(
            'privremena',
            $obr,
            $ugovoreno,
            $prethodniKum,
            (float) $saldo['avans_procenat'],
            (float) $saldo['avans_iznos'],
            $this->depozitProcenat($ugovor),
            $this->imaZadrzavanjeDepozita($ugovor),
        );

        return $obr;
    }

    /**
     * @param  array<string, mixed>  $saldo
     * @return array<string, mixed>
     */
    private function obracunKonacna(UgovorInvestitor $ugovor, float $ugovoreno, array $saldo, ?float $brutoRucno = null): array
    {
        if (! $this->imaPrimopredaju($ugovor)) {
            throw new \InvalidArgumentException('Konačna situacija zahteva unet datum primopredaje na ugovoru investitora.');
        }

        if (collect($saldo['columns'])->contains(fn ($c) => (string) ($c['tip'] ?? '') === 'konacna')) {
            throw new \InvalidArgumentException('Konačna situacija već postoji.');
        }

        if ($brutoRucno !== null && $brutoRucno > 0) {
            $brutoRadova = round($brutoRucno, 2);
            $brutoIzvor = 'rucno';
        } else {
            $brutoRadova = round(max(0, $ugovoreno - (float) $saldo['sums']['bruto_radova']), 2);
            $brutoIzvor = 'automatski';
        }
        $oslobodjenaRetencija = (float) $saldo['ukupno_retencija'];
        $zaNaplatu = round(max(0, $brutoRadova + $oslobodjenaRetencija), 2);
        $obr = SituacijaObracunHelper::withOpravdanAvans([
            'tip' => 'konacna',
            'kumulativni_procenat' => 100.0,
            'bruto' => $brutoRadova,
            'bruto_izvor' => $brutoIzvor,
            'retencija' => 0.0,
            'za_naplatu' => $zaNaplatu,
            'oslobodjena_retencija' => round($oslobodjenaRetencija, 2),
        ], 0.0);
        $obr['opis'] = $this->opisObracuna(
            'konacna',
            $obr,
            $ugovoreno,
            (float) $saldo['kumulativni_procenat'],
            (float) $saldo['avans_procenat'],
            (float) $saldo['avans_iznos'],
            $this->retencijaProcenat($ugovor),
            (bool) $ugovor->garancija_dobro_izvrsenje_posla,
        );

        return $obr;
    }

    /**
     * @param  array<string, mixed>  $obr
     */
    private function opisObracuna(
        string $tip,
        array $obr,
        float $ugovoreno,
        float $prethodniKumProc,
        float $avansProc,
        float $avansIznos,
        float $retencijaProc,
        bool $imaRetenciju,
    ): string {
        $f = fn (float $n) => SituacijaObracunHelper::formatIznos($n);

        return match ($tip) {
            'avans' => $this->opisAvans($obr, $ugovoreno, $avansProc, $retencijaProc, $imaRetenciju, $f),
            'privremena' => $this->opisPrivremena($obr, $ugovoreno, $prethodniKumProc, $avansIznos, $retencijaProc, $imaRetenciju, $f),
            'konacna' => sprintf(
                'Konačna situacija posle primopredaje. Preostali radovi (bruto) = %s. Oslobođena retencija = %s. Za naplatu = %s. Stanje avansa vidi u koloni Avans.',
                $f((float) ($obr['bruto'] ?? 0)),
                $f((float) ($obr['oslobodjena_retencija'] ?? 0)),
                $f((float) ($obr['za_naplatu'] ?? 0)),
            ),
            default => 'Ručni unos — automatski obračun nije primenjen.',
        };
    }

    /**
     * @param  array<string, mixed>  $obr
     * @param  callable(float): string  $f
     */
    private function opisAvans(
        array $obr,
        float $ugovoreno,
        float $avansProc,
        float $retencijaProc,
        bool $imaRetenciju,
        callable $f,
    ): string {
        $bruto = (float) ($obr['bruto'] ?? 0);
        $zaNaplatu = (float) ($obr['za_naplatu'] ?? $bruto);

        return sprintf(
            'Avansna situacija: %s%% od ugovorene vrednosti %s = bruto %s. Na avansnom računu nema zadržavanja (retencije). Za naplatu = bruto = %s. U koloni Avans se prati opravdan avans po kumulativnom %% izvršenja.',
            $f($avansProc),
            $f($ugovoreno),
            $f($bruto),
            $f($zaNaplatu),
        );
    }

    /**
     * @param  array<string, mixed>  $obr
     * @param  callable(float): string  $f
     */
    private function opisPrivremena(
        array $obr,
        float $ugovoreno,
        float $prethodniKumProc,
        float $avansIznos,
        float $retencijaProc,
        bool $imaRetenciju,
        callable $f,
    ): string {
        $tekuciKum = isset($obr['kumulativni_procenat']) ? (float) $obr['kumulativni_procenat'] : null;
        $bruto = (float) ($obr['bruto'] ?? 0);
        $zaNaplatu = (float) ($obr['za_naplatu'] ?? 0);
        $odbitakAvans = (float) ($obr['odbitak_avans_iznos'] ?? 0);
        $depozitIznos = (float) ($obr['depozit_iznos'] ?? $obr['retencija'] ?? 0);
        $depozitProc = (float) ($obr['depozit_procenat'] ?? $retencijaProc);

        if (($obr['bruto_izvor'] ?? '') === 'rucno') {
            $parts = [sprintf('Vrednost situacije (bruto) uneta ručno = %s.', $f($bruto))];
            if ($tekuciKum !== null && $tekuciKum > 0) {
                $parts[] = sprintf('Informativni kumulativni %% izvedenih radova: %s%%.', $f($tekuciKum));
            }
            $parts[] = 'Odbija se avans = bruto ove situacije × avans % (kao F35).';
            if ($odbitakAvans > 0) {
                $parts[] = sprintf('Odbitak avansa = %s.', $f($odbitakAvans));
            }
            if ($depozitIznos > 0) {
                $parts[] = sprintf('Zadržava se depozit %s%% = %s.', $f($depozitProc), $f($depozitIznos));
            }
            $parts[] = sprintf('Za naplatu = %s.', $f($zaNaplatu));

            return implode(' ', $parts);
        }

        $deltaProc = ($tekuciKum ?? 0) - $prethodniKumProc;

        $parts = [
            sprintf(
                'Kumulativni %% izvedenih radova %s%% − prethodni %s%% = %s%%.',
                $f($tekuciKum ?? 0),
                $f($prethodniKumProc),
                $f($deltaProc),
            ),
            sprintf('Vrednost situacije (bruto) = %s%% × %s = %s.', $f($deltaProc), $f($ugovoreno), $f($bruto)),
            'Odbitak avansa = bruto × avans % (F35).',
        ];
        if ($odbitakAvans > 0) {
            $parts[] = sprintf('Odbitak avansa = %s.', $f($odbitakAvans));
        }
        if ($depozitIznos > 0) {
            $parts[] = sprintf('Zadržava se depozit %s%% = %s.', $f($depozitProc), $f($depozitIznos));
        }
        $parts[] = sprintf('Za naplatu = %s.', $f($zaNaplatu));

        return implode(' ', $parts);
    }

    private function sortKey(SituacijaIzlazna $s): string
    {
        $d = $s->datum_izdavanja ?? $s->datum ?? $s->created_at;

        return ($d ? $d->format('Y-m-d') : '0000-00-00') . '-' . str_pad((string) $s->id, 8, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $obr
     * @return array<string, mixed>
     */
    private function columnFromObracun(SituacijaIzlazna $s, array $obr): array
    {
        $tip = (string) ($s->tip ?? '');
        $bruto = (float) ($obr['bruto'] ?? $s->vrednost ?? 0);
        $zaNaplatu = $tip === 'avans'
            ? $bruto
            : (float) ($obr['za_naplatu'] ?? $s->vrednost ?? 0);

        return [
            'id' => $s->id,
            'tip' => $s->tip,
            'naziv' => $s->naziv,
            'bar' => $s->bar,
            'datum' => optional($s->datum_izdavanja ?? $s->datum)->format('d.m.Y'),
            'kumulativni_procenat' => $obr['kumulativni_procenat'] ?? $s->procenat_izvedenih_radova,
            'bruto' => $obr['bruto'] ?? null,
            'retencija_pocetna' => $tip === 'avans' ? 0.0 : null,
            'opravdan_avans' => null,
            'odbitak_avans_iznos' => in_array($tip, ['privremena', 'konacna'], true)
                ? (float) ($obr['odbitak_avans_iznos'] ?? 0)
                : null,
            'depozit_iznos' => $obr['depozit_iznos'] ?? $obr['retencija'] ?? null,
            'retencija' => $obr['depozit_iznos'] ?? $obr['retencija'] ?? null,
            'za_naplatu' => $zaNaplatu,
            'oslobodjena_retencija' => $obr['oslobodjena_retencija'] ?? 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reconstructFromStored(UgovorInvestitor $ugovor, SituacijaIzlazna $s): array
    {
        $vrednost = (float) ($s->vrednost ?? 0);
        $proc = (float) ($s->procenat_izvedenih_radova ?? 0);
        $tip = (string) ($s->tip ?? '');

        if ($tip === 'avans') {
            return SituacijaObracunHelper::withOpravdanAvans([
                'kumulativni_procenat' => $proc > 0 ? $proc : $this->avansProcenat($ugovor),
                'bruto' => $vrednost,
                'retencija' => 0,
                'retencija_pocetna' => 0,
                'za_naplatu' => $vrednost,
                'oslobodjena_retencija' => 0,
            ], 0.0);
        }

        return SituacijaObracunHelper::withOpravdanAvans([
            'kumulativni_procenat' => $proc,
            'bruto' => $vrednost,
            'retencija' => 0,
            'za_naplatu' => $vrednost,
            'oslobodjena_retencija' => 0,
        ], 0.0);
    }

    /**
     * Naplaćeno / fakturisano ka investitoru iz izlaznih situacija (avans, privremena, konačna).
     *
     * @return array{eur: array<string, float>, rsd: array<string, float>, din: array<string, float>, count: int}
     */
    public function naplacenoGroupedByMonth(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $eurByMonth = [];
        $rsdByMonth = [];
        $dinByMonth = [];
        $count = 0;
        $eurRate = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 118);

        $ugovor = $project->ugovorInvestitora()->first();
        $defaultValuta = $ugovor ? $ugovor->valutaKod() : 'RSD';

        $query = SituacijaIzlazna::query()
            ->where('project_id', $project->id)
            ->whereIn('tip', ['avans', 'privremena', 'konacna']);

        if ($ugovor) {
            $query->where(function ($q) use ($ugovor) {
                $q->where('ugovor_investitor_id', $ugovor->id)
                    ->orWhereNull('ugovor_investitor_id');
            });
        }

        foreach ($query->get() as $situacija) {
            $monthKey = $this->situacijaMonthKey($situacija);
            if ($monthKey === null) {
                continue;
            }

            if ($from !== null || $to !== null) {
                try {
                    $monthStart = Carbon::createFromFormat('Y-m', $monthKey)->startOfMonth();
                } catch (\Throwable $e) {
                    continue;
                }
                if ($from !== null && $monthStart->lt($from->copy()->startOfMonth())) {
                    continue;
                }
                if ($to !== null && $monthStart->gt($to->copy()->startOfMonth())) {
                    continue;
                }
            }

            $amount = $this->situacijaNaplacenoIznos($situacija);
            if ($amount <= 0) {
                continue;
            }

            $count++;
            $valuta = $this->normalizeValuta((string) ($situacija->valuta ?? '') ?: $defaultValuta);

            if ($valuta === 'EUR') {
                $eurByMonth[$monthKey] = ($eurByMonth[$monthKey] ?? 0) + $amount;
                $dinByMonth[$monthKey] = ($dinByMonth[$monthKey] ?? 0) + ($amount * $eurRate);
            } else {
                $rsdByMonth[$monthKey] = ($rsdByMonth[$monthKey] ?? 0) + $amount;
                $dinByMonth[$monthKey] = ($dinByMonth[$monthKey] ?? 0) + $amount;
            }
        }

        return [
            'eur' => $eurByMonth,
            'rsd' => $rsdByMonth,
            'din' => $dinByMonth,
            'count' => $count,
        ];
    }

    /**
     * @return array<string, array{amount: float, valuta: string, label: string}>
     */
    public function naplacenoDisplayByMonth(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $grouped = $this->naplacenoGroupedByMonth($project, $from, $to);
        $keys = array_unique(array_merge(
            array_keys($grouped['eur']),
            array_keys($grouped['rsd'])
        ));
        sort($keys);

        $out = [];
        foreach ($keys as $monthKey) {
            $eur = (float) ($grouped['eur'][$monthKey] ?? 0);
            $rsd = (float) ($grouped['rsd'][$monthKey] ?? 0);
            $parts = [];
            if ($eur > 0) {
                $parts[] = number_format($eur, 0, ',', '.') . ' EUR';
            }
            if ($rsd > 0) {
                $parts[] = number_format($rsd, 0, ',', '.') . ' RSD';
            }
            if ($parts === []) {
                continue;
            }

            if ($eur > 0 && $rsd <= 0) {
                $out[$monthKey] = ['amount' => $eur, 'valuta' => 'EUR', 'label' => $parts[0]];
            } elseif ($rsd > 0 && $eur <= 0) {
                $out[$monthKey] = ['amount' => $rsd, 'valuta' => 'RSD', 'label' => $parts[0]];
            } else {
                $out[$monthKey] = [
                    'amount' => $rsd,
                    'valuta' => 'RSD+EUR',
                    'label' => implode(' + ', $parts),
                ];
            }
        }

        return $out;
    }

    /**
     * Iznos situacije za naplatu: za avans bruto, inače za_naplatu (fallback vrednost).
     */
    public function situacijaNaplacenoIznos(SituacijaIzlazna $s): float
    {
        $obr = is_array($s->obracun_json) ? $s->obracun_json : [];
        $tip = (string) ($s->tip ?? '');

        if ($tip === 'avans') {
            return round((float) ($obr['bruto'] ?? $obr['za_naplatu'] ?? $s->vrednost ?? 0), 2);
        }

        return round((float) ($obr['za_naplatu'] ?? $s->vrednost ?? 0), 2);
    }

    private function situacijaMonthKey(SituacijaIzlazna $s): ?string
    {
        try {
            $d = $s->datum_naplate
                ?? $s->datum_izdavanja
                ?? $s->datum_prometa
                ?? $s->datum;

            return $d ? Carbon::parse($d)->format('Y-m') : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function normalizeValuta(string $valuta): string
    {
        $v = strtoupper(trim($valuta));

        if (in_array($v, ['EUR', 'EURO', 'EVRO', '€'], true)) {
            return 'EUR';
        }

        return 'RSD';
    }
}
