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

        return UgovorPodizvodjac::ZADRZAVANJE_PROCENAT;
    }

    public function avansProcenat(UgovorPodizvodjac $ugovor): float
    {
        if (! (bool) $ugovor->avans) {
            return 0.0;
        }

        return max(0.0, min(100.0, $ugovor->avansProcenat()));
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
        $sumRetencija = 0.0;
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
            $sumOpravdanAvans += SituacijaObracunHelper::opravdanAvansIznos($obr);
            $sumRetencija += (float) ($obr['retencija'] ?? 0);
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
            $zatvorenAvans += SituacijaObracunHelper::opravdanAvansIznos($obr);
            $ukupnoRetencija += (float) ($obr['retencija'] ?? 0);
        }

        $iskoriscenoDoZavrsetka = $sumZaIsplatu + $sumRetencija;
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
                'opravdan_avans_iznos' => round($sumOpravdanAvans, 2),
                'retencija' => round($sumRetencija, 2),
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
                'avans' => $this->obracunAvans($ugovor, $ugovoreno, $procenat, $filtered),
                'privremena' => $this->obracunPrivremena($ugovor, $ugovoreno, $procenat, $saldo),
                'konacna' => $this->obracunKonacna($ugovor, $ugovoreno, $saldo),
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
            if (SituacijaObracunHelper::opravdanAvansIznos($obracun) < (float) $saldo['preostali_avans'] - 0.01) {
                $errors[] = 'Pre konačne fakture mora biti zatvoren preostali avans.';
            }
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
    private function obracunAvans(UgovorPodizvodjac $ugovor, float $ugovoreno, ?float $procenat, Collection $postojece): array
    {
        if ($postojece->contains(fn (SituacijaUlazna $s) => (string) $s->tip === 'avans')) {
            throw new \InvalidArgumentException('Avansna faktura za ovaj ugovor već postoji.');
        }

        $avansProc = $procenat !== null && $procenat > 0
            ? min(100.0, (float) $procenat)
            : $this->avansProcenat($ugovor);

        if ($avansProc <= 0) {
            throw new \InvalidArgumentException('Unesite procenat avansa ili označite avans na ugovoru podizvođača.');
        }

        $bruto = round($ugovoreno * $avansProc / 100, 2);
        $obr = $this->packObracun('avans', $avansProc, $bruto, 0, 0, 0, $bruto, 0);
        $obr['opis'] = $this->opisObracuna('avans', $obr, $ugovoreno, 0, $avansProc, $bruto, $this->retencijaProcenat($ugovor), (bool) $ugovor->dobro_izvrsenje_posla);

        return $obr;
    }

    /**
     * @param  array<string, mixed>  $saldo
     * @return array<string, mixed>
     */
    private function obracunPrivremena(UgovorPodizvodjac $ugovor, float $ugovoreno, ?float $procenat, array $saldo): array
    {
        if ($procenat === null || $procenat <= 0) {
            throw new \InvalidArgumentException('Unesite kumulativni procenat izvedenih radova.');
        }

        $tekuciKum = min(100.0, (float) $procenat);
        $prethodniKum = (float) $saldo['kumulativni_procenat'];
        if ($tekuciKum <= $prethodniKum + 0.0001) {
            throw new \InvalidArgumentException('Kumulativni procenat mora biti veći od prethodnog (' . number_format($prethodniKum, 2, ',', '.') . '%).');
        }

        $bruto = round($ugovoreno * ($tekuciKum - $prethodniKum) / 100, 2);
        $preostaliAvans = (float) $saldo['preostali_avans'];
        $opravdanAvans = 0.0;
        if ($preostaliAvans > 0 && $ugovoreno > 0 && (float) $saldo['avans_iznos'] > 0) {
            $opravdanAvans = round(min($preostaliAvans, $bruto * ((float) $saldo['avans_iznos'] / $ugovoreno)), 2);
        }

        $osnovicaZaZadrzavanje = $bruto - $opravdanAvans;
        $retencijaProc = $this->retencijaProcenat($ugovor);
        $retencija = round($osnovicaZaZadrzavanje * $retencijaProc / 100, 2);
        $zaIsplatu = round($osnovicaZaZadrzavanje - $retencija, 2);

        $obr = $this->packObracun('privremena', $tekuciKum, $bruto, $opravdanAvans, $retencija, 0, $zaIsplatu, 0);
        $obr['opis'] = $this->opisObracuna('privremena', $obr, $ugovoreno, $prethodniKum, (float) $saldo['avans_procenat'], (float) $saldo['avans_iznos'], $retencijaProc, (bool) $ugovor->dobro_izvrsenje_posla);

        return $obr;
    }

    /**
     * @param  array<string, mixed>  $saldo
     * @return array<string, mixed>
     */
    private function obracunKonacna(UgovorPodizvodjac $ugovor, float $ugovoreno, array $saldo): array
    {
        if (! $this->imaZavrsetakRadova($ugovor)) {
            throw new \InvalidArgumentException('Konačna faktura zahteva unet krajnji rok (završetak radova) na ugovoru podizvođača.');
        }

        if (collect($saldo['columns'])->contains(fn ($c) => (string) ($c['tip'] ?? '') === 'konacna')) {
            throw new \InvalidArgumentException('Konačna faktura već postoji.');
        }

        $brutoRadova = round(max(0, $ugovoreno - (float) $saldo['sums']['bruto_radova']), 2);
        $preostaliAvans = (float) $saldo['preostali_avans'];
        $oslobodjenaRetencija = (float) $saldo['ukupno_retencija'];
        $opravdanAvans = $preostaliAvans;
        $zaIsplatu = round(max(0, $brutoRadova - $opravdanAvans + $oslobodjenaRetencija), 2);

        $obr = $this->packObracun('konacna', 100.0, $brutoRadova, $opravdanAvans, 0, $oslobodjenaRetencija, $zaIsplatu, $oslobodjenaRetencija);
        $obr['opis'] = $this->opisObracuna('konacna', $obr, $ugovoreno, (float) $saldo['kumulativni_procenat'], (float) $saldo['avans_procenat'], (float) $saldo['avans_iznos'], $this->retencijaProcenat($ugovor), (bool) $ugovor->dobro_izvrsenje_posla);

        return $obr;
    }

    /**
     * @return array<string, mixed>
     */
    private function packObracun(
        string $tip,
        float $kumProc,
        float $bruto,
        float $opravdanAvans,
        float $retencija,
        float $oslobodjenaRetencija,
        float $zaIsplatu,
        float $oslobodjenaZaKolonu,
    ): array {
        return SituacijaObracunHelper::withOpravdanAvans([
            'tip' => $tip,
            'kumulativni_procenat' => $kumProc,
            'bruto' => $bruto,
            'retencija' => round($retencija, 2),
            'za_isplatu' => round($zaIsplatu, 2),
            'za_naplatu' => round($zaIsplatu, 2),
            'oslobodjena_retencija' => round($oslobodjenaZaKolonu, 2),
        ], $opravdanAvans);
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
            'avans' => sprintf(
                'Avans %s%% od ugovorene vrednosti %s = vrednost situacije (bruto) %s. Nema opravđenog avansa ni zadržavanja. Za isplatu = bruto (%s).',
                $f((float) ($obr['kumulativni_procenat'] ?? $avansProc)),
                $f($ugovoreno),
                $f((float) ($obr['bruto'] ?? 0)),
                $f($zaIsplatu),
            ),
            'privremena' => $this->opisPrivremena($obr, $ugovoreno, $prethodniKumProc, $avansIznos, $retencijaProc, $imaZadrzavanje, $f),
            'konacna' => sprintf(
                'Konačna faktura posle završetka radova. Vrednost situacije (bruto) = ugovoreno %s − već fakturisano po privremenim = %s. Opravđen avans iznos = %s. Oslobođeno zadržavanje (sa privremenih) = %s. Za isplatu = bruto − opravđen avans + oslobođeno zadržavanje = %s.',
                $f($ugovoreno),
                $f((float) ($obr['bruto'] ?? 0)),
                $f(SituacijaObracunHelper::opravdanAvansIznos($obr)),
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
    private function opisPrivremena(
        array $obr,
        float $ugovoreno,
        float $prethodniKumProc,
        float $avansIznos,
        float $retencijaProc,
        bool $imaZadrzavanje,
        callable $f,
    ): string {
        $tekuciKum = (float) ($obr['kumulativni_procenat'] ?? 0);
        $deltaProc = $tekuciKum - $prethodniKumProc;
        $bruto = (float) ($obr['bruto'] ?? 0);
        $opravdan = SituacijaObracunHelper::opravdanAvansIznos($obr);
        $retencija = (float) ($obr['retencija'] ?? 0);
        $zaIsplatu = (float) ($obr['za_isplatu'] ?? $obr['za_naplatu'] ?? 0);
        $osnovicaZaZadrzavanje = $bruto - $opravdan;

        $parts = [
            sprintf('Kumulativni %% izvedenih radova %s%% − prethodni %s%% = %s%%.', $f($tekuciKum), $f($prethodniKumProc), $f($deltaProc)),
            sprintf('Vrednost situacije (bruto) = %s%% × %s = %s.', $f($deltaProc), $f($ugovoreno), $f($bruto)),
        ];

        if ($opravdan > 0) {
            $parts[] = sprintf('Opravđen avans iznos (proporcionalno, avans na ugovoru %s) = %s — ne umanjuje bruto, evidentira se posebno.', $f($avansIznos), $f($opravdan));
            $parts[] = sprintf('Osnovica za zadržavanje = bruto − opravđen avans = %s − %s = %s.', $f($bruto), $f($opravdan), $f($osnovicaZaZadrzavanje));
        } else {
            $parts[] = 'Nema preostalog avansa za opravdanje.';
            $osnovicaZaZadrzavanje = $bruto;
        }

        if ($imaZadrzavanje && $retencijaProc > 0) {
            $parts[] = sprintf('Zadržavanje (garancija dobro izvršenje) %s%% od osnovice %s = %s.', $f($retencijaProc), $f($osnovicaZaZadrzavanje), $f($retencija));
        } else {
            $parts[] = 'Zadržavanje se ne primenjuje (nije označena garancija na ugovoru).';
        }

        $parts[] = sprintf('Za isplatu = bruto − opravđen avans − zadržavanje = %s.', $f($zaIsplatu));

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
            'opravdan_avans_iznos' => SituacijaObracunHelper::opravdanAvansIznos($obr) ?: null,
            'retencija' => $obr['retencija'] ?? null,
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
