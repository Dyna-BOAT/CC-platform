<?php

namespace App\Services\Finance;

use App\Models\SituacijaUlazna;
use App\Models\UgovorPodizvodjac;
use App\Support\SituacijaObracunHelper;
use Illuminate\Support\Collection;

class UlaznaSituacijaObracunService
{
    public const LIMIT_PRE_PRIMOPREDAJA = 0.90;

    public function ugovorenaVrednost(?UgovorPodizvodjac $ugovor): float
    {
        if (! $ugovor) {
            return 0.0;
        }

        return round((float) ($ugovor->vrednost ?? 0), 2);
    }

    public function retencijaProcenat(UgovorPodizvodjac $ugovor): float
    {
        if (! (bool) $ugovor->dobro_izvrsenje_posla) {
            return 0.0;
        }

        return max(0.0, min(100.0, $ugovor->garancijaProcenat()));
    }

    public function avansProcenat(UgovorPodizvodjac $ugovor): float
    {
        if (! $ugovor->imaAvans()) {
            return 0.0;
        }

        if ($ugovor->avansJeProcenat()) {
            return max(0.0, min(100.0, $ugovor->avansProcenat()));
        }

        // Fiksni iznos → efektivni % od osnovice (za obračun opravdanja avansa).
        $osnovica = $ugovor->avansOsnovica();
        $iznos = $ugovor->izracunatiAvansIznos();
        if ($osnovica <= 0 || $iznos <= 0) {
            return 0.0;
        }

        return max(0.0, min(100.0, round($iznos / $osnovica * 100, 4)));
    }

    public function avansIznos(UgovorPodizvodjac $ugovor): float
    {
        return $ugovor->izracunatiAvansIznos();
    }

    public function imaZavrsetakRadova(UgovorPodizvodjac $ugovor): bool
    {
        return ! empty($ugovor->kraj);
    }

    /**
     * @param  Collection<int, SituacijaUlazna>  $situacije
     */
    public function buildSaldo(UgovorPodizvodjac $ugovor, Collection $situacije): array
    {
        $ugovoreno = $this->ugovorenaVrednost($ugovor);
        $avansProc = $this->avansProcenat($ugovor);
        $avansIznos = $this->avansIznos($ugovor);

        $sorted = $situacije
            ->filter(fn (SituacijaUlazna $s) => in_array((string) ($s->tip ?? ''), ['avans', 'privremena', 'konacna'], true))
            ->sortBy(fn (SituacijaUlazna $s) => $this->sortKey($s))
            ->values();

        $columns = [];
        $sumBruto = 0.0;
        $sumOpravdanAvans = 0.0;
        $sumZadrzavanjeOstalo = 0.0;
        $sumZaIsplatu = 0.0;
        $prethodniKumProc = 0.0;
        $prethodniKumZaOpis = 0.0;
        $zatvorenAvans = 0.0;
        $ukupnoRetencija = 0.0;
        $sumBrutoRadova = 0.0;
        $retencijaProc = $this->retencijaProcenat($ugovor);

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
                $retencijaProc,
                (bool) $ugovor->dobro_izvrsenje_posla,
            );
            $columns[] = $col;

            $sumBruto += $bruto;
            if ($tip !== 'avans') {
                $sumBrutoRadova += $bruto;
            }
            $sumZaIsplatu += (float) ($obr['za_isplatu'] ?? $obr['za_naplatu'] ?? (float) ($s->vrednost ?? 0));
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
            }
        }

        SituacijaObracunHelper::applyAvansColumnStanje($columns, $avansIznos, $prethodniKumProc);

        foreach ($columns as $col) {
            if ((string) ($col['tip'] ?? '') === 'avans') {
                $sumOpravdanAvans = SituacijaObracunHelper::opravdanAvansUKoloni($col);
                $sumZadrzavanjeOstalo = (float) ($col['zadrzavanje_ostalo'] ?? $col['retencija'] ?? 0);
                $ukupnoRetencija = SituacijaObracunHelper::pocetnaRetencijaNaAvansu($col);
                break;
            }
        }

        $zatvorenAvans = $sumOpravdanAvans;
        $iskoriscenoDoZavrsetka = $sumZaIsplatu + $sumZadrzavanjeOstalo;
        $limit90 = round($ugovoreno * self::LIMIT_PRE_PRIMOPREDAJA, 2);

        return [
            'ugovoreno' => $ugovoreno,
            'valuta' => $ugovor->valuta ?? 'RSD',
            'avans_procenat' => $avansProc,
            'avans_iznos' => $avansIznos,
            'retencija_procenat' => $retencijaProc,
            'zavrsetak_radova' => $this->imaZavrsetakRadova($ugovor),
            'zavrsetak_datum' => $ugovor->kraj?->format('d.m.Y'),
            'limit_90' => $limit90,
            'iskorisceno_do_zavrsetka' => round($iskoriscenoDoZavrsetka, 2),
            'preostalo_do_limita_90' => round(max(0, $limit90 - $iskoriscenoDoZavrsetka), 2),
            'zatvoren_avans' => round($zatvorenAvans, 2),
            'preostali_avans' => round(max(0, $avansIznos - $zatvorenAvans), 2),
            'ukupno_retencija' => round($ukupnoRetencija, 2),
            'ukupno_za_isplatu' => round($sumZaIsplatu, 2),
            'preostalo_za_konacnu' => round(max(0, $ugovoreno - $sumBrutoRadova), 2),
            'kumulativni_procenat' => $prethodniKumProc,
            'columns' => $columns,
            'sums' => [
                'bruto' => round($sumBruto, 2),
                'bruto_radova' => round($sumBrutoRadova, 2),
                'opravdan_avans' => round($sumOpravdanAvans, 2),
                'retencija' => round($sumZadrzavanjeOstalo, 2),
                'za_isplatu' => round($sumZaIsplatu, 2),
            ],
        ];
    }

    /**
     * @param  Collection<int, SituacijaUlazna>  $postojece
     * @return array{ok: bool, errors: list<string>, obracun: array<string, mixed>, saldo?: array<string, mixed>}
     */
    public function preview(
        UgovorPodizvodjac $ugovor,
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

        $filtered = $postojece->filter(fn (SituacijaUlazna $s) => $excludeId === null || (int) $s->id !== $excludeId);
        $saldo = $this->buildSaldo($ugovor, $filtered);

        try {
            $obracun = match ($tip) {
                'avans' => $this->obracunAvans($ugovor, $ugovoreno, $procenat, $filtered, $brutoRucno),
                'privremena' => $this->obracunPrivremena($ugovor, $ugovoreno, $procenat, $saldo, $brutoRucno),
                'konacna' => $this->obracunKonacna($ugovor, $ugovoreno, $saldo, $brutoRucno),
                default => throw new \InvalidArgumentException('Nepoznat tip fakture za obračun.'),
            };
        } catch (\InvalidArgumentException $e) {
            return ['ok' => false, 'errors' => [$e->getMessage()], 'obracun' => [], 'saldo' => $saldo];
        }

        if ($tip === 'privremena' && ! $this->imaZavrsetakRadova($ugovor)) {
            $novaIskoriscenost = $saldo['iskorisceno_do_zavrsetka']
                + (float) ($obracun['za_isplatu'] ?? 0)
                + (float) ($obracun['retencija'] ?? 0);
            if ($novaIskoriscenost > $saldo['limit_90'] + 0.01) {
                $errors[] = sprintf(
                    'Prekoračen limit od 90%% ugovorene vrednosti pre završetka radova (limit: %s, posle ove fakture: %s).',
                    number_format($saldo['limit_90'], 2, ',', '.'),
                    number_format($novaIskoriscenost, 2, ',', '.')
                );
            }
        }

        if ($tip === 'konacna' && (float) $saldo['preostali_avans'] > 0.01) {
            $errors[] = 'Pre konačne fakture kumulativni % izvršenja mora biti 100% (zatvoren avans u koloni Avans).';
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
     * @param  Collection<int, SituacijaUlazna>  $postojece
     * @return array<string, mixed>
     */
    private function obracunAvans(UgovorPodizvodjac $ugovor, float $ugovoreno, ?float $procenat, Collection $postojece, ?float $brutoRucno = null): array
    {
        if ($postojece->contains(fn (SituacijaUlazna $s) => (string) $s->tip === 'avans')) {
            throw new \InvalidArgumentException('Avansna faktura za ovaj ugovor već postoji.');
        }

        $avansProc = $procenat !== null && $procenat > 0
            ? min(100.0, (float) $procenat)
            : $this->avansProcenat($ugovor);

        if ($brutoRucno !== null && $brutoRucno > 0) {
            $bruto = round($brutoRucno, 2);
            if ($avansProc <= 0 && $ugovoreno > 0) {
                $avansProc = min(100.0, round($bruto / $ugovoreno * 100, 2));
            }
            $brutoIzvor = 'rucno';
        } else {
            if ($avansProc <= 0) {
                throw new \InvalidArgumentException('Unesite vrednost situacije (bruto) ili procenat avansa na ugovoru.');
            }
            $bruto = round($ugovoreno * $avansProc / 100, 2);
            $brutoIzvor = 'procenat';
        }
        $retencijaProc = $this->retencijaProcenat($ugovor);
        $imaZadrzavanje = (bool) $ugovor->dobro_izvrsenje_posla;
        $retencija = $imaZadrzavanje && $retencijaProc > 0 ? round($bruto * $retencijaProc / 100, 2) : 0.0;
        $zaIsplatu = round($bruto - $retencija, 2);

        $obr = $this->packObracun('avans', $avansProc, $bruto, 0, 0, $retencija, 0, $zaIsplatu, 0);
        $obr['bruto_izvor'] = $brutoIzvor;
        $obr['retencija_pocetna'] = round($retencija, 2);
        $obr['opis'] = $this->opisObracuna('avans', $obr, $ugovoreno, 0, $avansProc, $bruto, $retencijaProc, $imaZadrzavanje);

        return $obr;
    }

    /**
     * @param  array<string, mixed>  $saldo
     * @return array<string, mixed>
     */
    private function obracunPrivremena(UgovorPodizvodjac $ugovor, float $ugovoreno, ?float $procenat, array $saldo, ?float $brutoRucno = null): array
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
                    throw new \InvalidArgumentException('Kumulativni procenat mora biti veći od prethodnog (' . number_format($prethodniKum, 2, ',', '.') . '%).');
                }
            }
        } else {
            if ($procenat === null || $procenat <= 0) {
                throw new \InvalidArgumentException('Unesite vrednost situacije (bruto) ili kumulativni procenat izvedenih radova.');
            }

            $tekuciKum = min(100.0, (float) $procenat);
            if ($tekuciKum <= $prethodniKum + 0.0001) {
                throw new \InvalidArgumentException('Kumulativni procenat mora biti veći od prethodnog (' . number_format($prethodniKum, 2, ',', '.') . '%).');
            }

            $bruto = round($ugovoreno * ($tekuciKum - $prethodniKum) / 100, 2);
        }

        $zaIsplatu = $bruto;

        $obr = $this->packObracun('privremena', $tekuciKum, $bruto, 0, 0, 0, $zaIsplatu, 0);
        $obr['bruto_izvor'] = $brutoIzvor;
        $obr['opis'] = $this->opisObracuna(
            'privremena',
            $obr,
            $ugovoreno,
            $prethodniKum,
            (float) $saldo['avans_procenat'],
            (float) $saldo['avans_iznos'],
            $this->retencijaProcenat($ugovor),
            (bool) $ugovor->dobro_izvrsenje_posla,
        );

        return $obr;
    }

    /**
     * @param  array<string, mixed>  $saldo
     * @return array<string, mixed>
     */
    private function obracunKonacna(UgovorPodizvodjac $ugovor, float $ugovoreno, array $saldo, ?float $brutoRucno = null): array
    {
        if (! $this->imaZavrsetakRadova($ugovor)) {
            throw new \InvalidArgumentException('Konačna faktura zahteva unet krajnji rok (završetak radova) na ugovoru podizvođača.');
        }

        if (collect($saldo['columns'])->contains(fn ($c) => (string) ($c['tip'] ?? '') === 'konacna')) {
            throw new \InvalidArgumentException('Konačna faktura već postoji.');
        }

        if ($brutoRucno !== null && $brutoRucno > 0) {
            $brutoRadova = round($brutoRucno, 2);
            $brutoIzvor = 'rucno';
        } else {
            $brutoRadova = round(max(0, $ugovoreno - (float) $saldo['sums']['bruto_radova']), 2);
            $brutoIzvor = 'automatski';
        }
        $oslobodjenaRetencija = (float) $saldo['ukupno_retencija'];
        $zaIsplatu = round(max(0, $brutoRadova + $oslobodjenaRetencija), 2);

        $obr = $this->packObracun('konacna', 100.0, $brutoRadova, 0, 0, 0, $zaIsplatu, $oslobodjenaRetencija);
        $obr['bruto_izvor'] = $brutoIzvor;
        $obr['opis'] = $this->opisObracuna('konacna', $obr, $ugovoreno, (float) $saldo['kumulativni_procenat'], (float) $saldo['avans_procenat'], (float) $saldo['avans_iznos'], $this->retencijaProcenat($ugovor), (bool) $ugovor->dobro_izvrsenje_posla);

        return $obr;
    }

    /**
     * @return array<string, mixed>
     */
    private function packObracun(
        string $tip,
        ?float $kumProc,
        float $bruto,
        float $opravdanAvans,
        float $retencija,
        float $oslobodjenaRetencija,
        float $zaIsplatu,
        float $oslobodjenaZaKolonu,
    ): array {
        $obr = SituacijaObracunHelper::withOpravdanAvans([
            'tip' => $tip,
            'bruto' => $bruto,
            'retencija' => round($retencija, 2),
            'za_isplatu' => round($zaIsplatu, 2),
            'za_naplatu' => round($zaIsplatu, 2),
            'oslobodjena_retencija' => round($oslobodjenaZaKolonu, 2),
        ], $opravdanAvans);
        if ($kumProc !== null) {
            $obr['kumulativni_procenat'] = $kumProc;
        }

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
        bool $imaZadrzavanje,
    ): string {
        $f = fn (float $n) => number_format($n, 2, ',', '.');
        $zaIsplatu = (float) ($obr['za_isplatu'] ?? $obr['za_naplatu'] ?? 0);

        return match ($tip) {
            'avans' => $this->opisAvans($obr, $ugovoreno, $avansProc, $retencijaProc, $imaZadrzavanje, $f),
            'privremena' => $this->opisPrivremena($obr, $ugovoreno, $prethodniKumProc, $avansIznos, $retencijaProc, $imaZadrzavanje, $f),
            'konacna' => sprintf(
                'Konačna faktura posle završetka radova. Vrednost situacije (bruto) = ugovoreno %s − već fakturisano po privremenim = %s. Oslobođeno zadržavanje (sa avansnog računa) = %s. Za isplatu = bruto + oslobođeno zadržavanje = %s. Stanje avansa (opravdan avans / zadržavanje ostalo) vidi u koloni Avans.',
                $f($ugovoreno),
                $f((float) ($obr['bruto'] ?? 0)),
                $f((float) ($obr['oslobodjena_retencija'] ?? 0)),
                $f($zaIsplatu),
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
        bool $imaZadrzavanje,
        callable $f,
    ): string {
        $bruto = (float) ($obr['bruto'] ?? 0);
        $retencija = (float) ($obr['retencija'] ?? 0);
        $zaIsplatu = (float) ($obr['za_isplatu'] ?? $obr['za_naplatu'] ?? 0);
        $parts = [
            sprintf(
                'Avansni račun: %s%% od ugovorene vrednosti %s = bruto %s.',
                $f($avansProc),
                $f($ugovoreno),
                $f($bruto),
            ),
        ];
        if ($imaZadrzavanje && $retencijaProc > 0) {
            $parts[] = sprintf('Zadržavanje pri isplati %s%% od avansa = %s.', $f($retencijaProc), $f(SituacijaObracunHelper::pocetnaRetencijaNaAvansu($obr)));
        } else {
            $parts[] = 'Zadržavanje se ne primenjuje na avans (nije označena garancija na ugovoru).';
        }
        $parts[] = 'U koloni Avans se prati opravdan avans (po kumulativnom % izvršenja) i zadržavanje ostalo na avansu.';
        $parts[] = sprintf('Za isplatu pri isplati avansa = bruto − zadržavanje = %s.', $f($zaIsplatu));

        return implode(' ', $parts);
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
        bool $imaZadrzavanje,
        callable $f,
    ): string {
        $tekuciKum = isset($obr['kumulativni_procenat']) ? (float) $obr['kumulativni_procenat'] : null;
        $bruto = (float) ($obr['bruto'] ?? 0);
        $zaIsplatu = (float) ($obr['za_isplatu'] ?? $obr['za_naplatu'] ?? 0);

        if (($obr['bruto_izvor'] ?? '') === 'rucno') {
            $parts = [sprintf('Vrednost situacije (bruto) uneta ručno = %s.', $f($bruto))];
            if ($tekuciKum !== null && $tekuciKum > 0) {
                $parts[] = sprintf('Informativni kumulativni %% izvedenih radova: %s%%.', $f($tekuciKum));
            }
            $parts[] = 'Opravdan avans i zadržavanje ostalo na avansu evidentiraju se u koloni Avans.';
            $parts[] = sprintf('Za isplatu = vrednost fakture (bruto) = %s — avans se ne odbija.', $f($zaIsplatu));

            return implode(' ', $parts);
        }

        $deltaProc = ($tekuciKum ?? 0) - $prethodniKumProc;

        $parts = [
            sprintf('Kumulativni %% izvedenih radova %s%% − prethodni %s%% = %s%%.', $f($tekuciKum ?? 0), $f($prethodniKumProc), $f($deltaProc)),
            sprintf('Vrednost situacije (bruto) = %s%% × %s = %s.', $f($deltaProc), $f($ugovoreno), $f($bruto)),
        ];

        $parts[] = sprintf(
            'Opravdan avans i zadržavanje ostalo na avansu evidentiraju se u koloni Avans (po kumulativnom %% %s).',
            $f($tekuciKum ?? 0),
        );
        $parts[] = sprintf('Za isplatu = vrednost fakture (bruto) = %s — avans se ne odbija.', $f($zaIsplatu));

        return implode(' ', $parts);
    }

    private function sortKey(SituacijaUlazna $s): string
    {
        $d = $s->datum_izdavanja ?? $s->datum ?? $s->created_at;

        return ($d ? $d->format('Y-m-d') : '0000-00-00') . '-' . str_pad((string) $s->id, 8, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $obr
     * @return array<string, mixed>
     */
    private function columnFromObracun(SituacijaUlazna $s, array $obr): array
    {
        return [
            'id' => $s->id,
            'tip' => $s->tip,
            'naziv' => $s->naziv,
            'bar' => $s->bar,
            'datum' => optional($s->datum_izdavanja ?? $s->datum)->format('d.m.Y'),
            'kumulativni_procenat' => $obr['kumulativni_procenat'] ?? $s->procenat_izvedenih_radova,
            'bruto' => $obr['bruto'] ?? null,
            'retencija_pocetna' => (string) ($s->tip ?? '') === 'avans'
                ? SituacijaObracunHelper::pocetnaRetencijaNaAvansu($obr)
                : null,
            'opravdan_avans' => null,
            'retencija' => null,
            'za_isplatu' => $obr['za_isplatu'] ?? $obr['za_naplatu'] ?? $s->vrednost,
            'oslobodjena_retencija' => $obr['oslobodjena_retencija'] ?? 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reconstructFromStored(UgovorPodizvodjac $ugovor, SituacijaUlazna $s): array
    {
        $vrednost = (float) ($s->vrednost ?? 0);
        $proc = (float) ($s->procenat_izvedenih_radova ?? 0);
        $tip = (string) ($s->tip ?? '');

        if ($tip === 'avans') {
            return $this->packObracun('avans', $proc > 0 ? $proc : $this->avansProcenat($ugovor), $vrednost, 0, 0, 0, $vrednost, 0);
        }

        return $this->packObracun($tip ?: 'privremena', $proc, $vrednost, 0, 0, 0, $vrednost, 0);
    }
}
