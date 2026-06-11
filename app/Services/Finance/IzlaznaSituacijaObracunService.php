<?php

namespace App\Services\Finance;

use App\Models\SituacijaIzlazna;
use App\Models\UgovorInvestitor;
use App\Support\SituacijaObracunHelper;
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

    public function retencijaProcenat(UgovorInvestitor $ugovor): float
    {
        if (! (bool) $ugovor->garancija_dobro_izvrsenje_posla) {
            return 0.0;
        }

        $p = $ugovor->retencija_dobro_izvrsenje_procenat ?? null;

        return round($p !== null && (float) $p > 0 ? (float) $p : 10.0, 2);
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
        $sumRetencija = 0.0;
        $sumZaNaplatu = 0.0;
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
                (bool) $ugovor->garancija_dobro_izvrsenje_posla,
            );
            $columns[] = $col;

            $sumBruto += $bruto;
            if ($tip !== 'avans') {
                $sumBrutoRadova += $bruto;
            }
            if (in_array($tip, ['privremena', 'konacna'], true)) {
                $sumOpravdanAvans += SituacijaObracunHelper::opravdanAvansIznos($obr);
            }
            if ($tip === 'avans') {
                $sumRetencija += (float) ($obr['retencija'] ?? 0);
            }
            $sumZaNaplatu += (float) ($obr['za_naplatu'] ?? (float) ($s->vrednost ?? 0));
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
            if (in_array($tip, ['privremena', 'konacna'], true)) {
                $zatvorenAvans += SituacijaObracunHelper::opravdanAvansIznos($obr);
            }
            if ($tip === 'avans') {
                $ukupnoRetencija += (float) ($obr['retencija'] ?? 0);
            }
        }

        $iskoriscenoDoPrimopredaje = $sumZaNaplatu + $sumRetencija;
        $limit90 = round($ugovoreno * self::LIMIT_PRE_PRIMOPREDAJA, 2);

        return [
            'ugovoreno' => $ugovoreno,
            'valuta' => $ugovor->valuta_placanja ?? $ugovor->valuta ?? 'RSD',
            'avans_procenat' => $avansProc,
            'avans_iznos' => $avansIznos,
            'retencija_procenat' => $this->retencijaProcenat($ugovor),
            'primopredaja' => $this->imaPrimopredaju($ugovor),
            'limit_90' => $limit90,
            'iskorisceno_do_primopredaje' => round($iskoriscenoDoPrimopredaje, 2),
            'preostalo_do_limita_90' => round(max(0, $limit90 - $iskoriscenoDoPrimopredaje), 2),
            'zatvoren_avans' => round($zatvorenAvans, 2),
            'preostali_avans' => round(max(0, $avansIznos - $zatvorenAvans), 2),
            'ukupno_retencija' => round($ukupnoRetencija, 2),
            'ukupno_za_naplatu' => round($sumZaNaplatu, 2),
            'preostalo_za_fakturisanje' => round(max(0, $ugovoreno - $sumBrutoRadova), 2),
            'kumulativni_procenat' => $prethodniKumProc,
            'columns' => $columns,
            'sums' => [
                'bruto' => round($sumBruto, 2),
                'bruto_radova' => round($sumBrutoRadova, 2),
                'opravdan_avans_iznos' => round($sumOpravdanAvans, 2),
                'retencija' => round($sumRetencija, 2),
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
                'avans' => $this->obracunAvans($ugovor, $ugovoreno, $procenat, $filtered),
                'privremena' => $this->obracunPrivremena($ugovor, $ugovoreno, $procenat, $saldo),
                'konacna' => $this->obracunKonacna($ugovor, $ugovoreno, $saldo),
                default => throw new \InvalidArgumentException('Nepoznat tip situacije za obračun.'),
            };
        } catch (\InvalidArgumentException $e) {
            return ['ok' => false, 'errors' => [$e->getMessage()], 'obracun' => [], 'saldo' => $saldo];
        }

        if ($tip === 'privremena' && ! $this->imaPrimopredaju($ugovor)) {
            $novaIskoriscenost = $saldo['iskorisceno_do_primopredaje']
                + (float) $obracun['za_naplatu']
                + (float) $obracun['retencija'];
            if ($novaIskoriscenost > $saldo['limit_90'] + 0.01) {
                $errors[] = sprintf(
                    'Prekoračen limit od 90%% ugovorene vrednosti pre primopredaje (limit: %s, posle ove situacije: %s).',
                    number_format($saldo['limit_90'], 2, ',', '.'),
                    number_format($novaIskoriscenost, 2, ',', '.')
                );
            }
        }

        if ($tip === 'konacna' && (float) $saldo['preostali_avans'] > 0.01) {
            if (SituacijaObracunHelper::opravdanAvansIznos($obracun) < (float) $saldo['preostali_avans'] - 0.01) {
                $errors[] = 'Pre konačne situacije mora biti zatvoren preostali avans.';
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
     * @param  Collection<int, SituacijaIzlazna>  $postojece
     * @return array<string, mixed>
     */
    private function obracunAvans(UgovorInvestitor $ugovor, float $ugovoreno, ?float $procenat, Collection $postojece): array
    {
        if ($postojece->contains(fn (SituacijaIzlazna $s) => (string) $s->tip === 'avans')) {
            throw new \InvalidArgumentException('Avansna situacija za ovaj ugovor već postoji.');
        }

        $avansProc = $procenat !== null && $procenat > 0
            ? min(100.0, (float) $procenat)
            : $this->avansProcenat($ugovor);

        if ($avansProc <= 0) {
            throw new \InvalidArgumentException('Unesite procenat avansa ili definisite avans na ugovoru investitora.');
        }

        $bruto = round($ugovoreno * $avansProc / 100, 2);
        $retencijaProc = $this->retencijaProcenat($ugovor);
        $imaRetenciju = (bool) $ugovor->garancija_dobro_izvrsenje_posla;
        $retencija = $imaRetenciju && $retencijaProc > 0 ? round($bruto * $retencijaProc / 100, 2) : 0.0;
        $zaNaplatu = round($bruto - $retencija, 2);

        $obr = SituacijaObracunHelper::withOpravdanAvans([
            'tip' => 'avans',
            'kumulativni_procenat' => $avansProc,
            'bruto' => $bruto,
            'retencija' => $retencija,
            'za_naplatu' => $zaNaplatu,
            'oslobodjena_retencija' => 0.0,
        ], 0.0);
        $obr = SituacijaObracunHelper::withOdbitakAvans($obr, 0.0);
        $obr['opis'] = $this->opisObracuna(
            'avans',
            $obr,
            $ugovoreno,
            0.0,
            $avansProc,
            $bruto,
            $retencijaProc,
            $imaRetenciju,
        );

        return $obr;
    }

    /**
     * @param  array<string, mixed>  $saldo
     * @return array<string, mixed>
     */
    private function obracunPrivremena(UgovorInvestitor $ugovor, float $ugovoreno, ?float $procenat, array $saldo): array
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

        $zaNaplatu = $bruto;
        $obr = SituacijaObracunHelper::withOpravdanAvans([
            'tip' => 'privremena',
            'kumulativni_procenat' => $tekuciKum,
            'bruto' => $bruto,
            'retencija' => 0.0,
            'za_naplatu' => $zaNaplatu,
            'oslobodjena_retencija' => 0.0,
        ], $opravdanAvans);
        $obr = SituacijaObracunHelper::withOdbitakAvans($obr, 0.0);
        $obr['opis'] = $this->opisObracuna(
            'privremena',
            $obr,
            $ugovoreno,
            $prethodniKum,
            (float) $saldo['avans_procenat'],
            (float) $saldo['avans_iznos'],
            $this->retencijaProcenat($ugovor),
            (bool) $ugovor->garancija_dobro_izvrsenje_posla,
        );

        return $obr;
    }

    /**
     * @param  array<string, mixed>  $saldo
     * @return array<string, mixed>
     */
    private function obracunKonacna(UgovorInvestitor $ugovor, float $ugovoreno, array $saldo): array
    {
        if (! $this->imaPrimopredaju($ugovor)) {
            throw new \InvalidArgumentException('Konačna situacija zahteva unet datum primopredaje na ugovoru investitora.');
        }

        if (collect($saldo['columns'])->contains(fn ($c) => (string) ($c['tip'] ?? '') === 'konacna')) {
            throw new \InvalidArgumentException('Konačna situacija već postoji.');
        }

        $brutoRadova = round(max(0, $ugovoreno - (float) $saldo['sums']['bruto_radova']), 2);
        $preostaliAvans = (float) $saldo['preostali_avans'];
        $oslobodjenaRetencija = (float) $saldo['ukupno_retencija'];
        $opravdanAvans = $preostaliAvans;
        $zaNaplatu = round(max(0, $brutoRadova + $oslobodjenaRetencija), 2);
        $obr = SituacijaObracunHelper::withOpravdanAvans([
            'tip' => 'konacna',
            'kumulativni_procenat' => 100.0,
            'bruto' => $brutoRadova,
            'retencija' => 0.0,
            'za_naplatu' => $zaNaplatu,
            'oslobodjena_retencija' => round($oslobodjenaRetencija, 2),
        ], $opravdanAvans);
        $obr = SituacijaObracunHelper::withOdbitakAvans($obr, 0.0);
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
        $f = fn (float $n) => number_format($n, 2, ',', '.');

        return match ($tip) {
            'avans' => $this->opisAvans($obr, $ugovoreno, $avansProc, $retencijaProc, $imaRetenciju, $f),
            'privremena' => $this->opisPrivremena($obr, $ugovoreno, $prethodniKumProc, $avansIznos, $retencijaProc, $imaRetenciju, $f),
            'konacna' => sprintf(
                'Konačna situacija posle primopredaje. Vrednost situacije (bruto) = ugovoreno %s − već fakturisano po privremenim = %s. Opravđen avans iznos (zatvaranje) = %s — ne umanjuje bruto. Oslobođena retencija (sa avansnog računa) = %s. Za naplatu = bruto + oslobođena retencija = %s.',
                $f($ugovoreno),
                $f((float) ($obr['bruto'] ?? 0)),
                $f(SituacijaObracunHelper::opravdanAvansIznos($obr)),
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
        $retencija = (float) ($obr['retencija'] ?? 0);
        $zaNaplatu = (float) ($obr['za_naplatu'] ?? 0);
        $parts = [
            sprintf(
                'Avansna situacija: %s%% od ugovorene vrednosti %s = bruto %s.',
                $f($avansProc),
                $f($ugovoreno),
                $f($bruto),
            ),
        ];
        if ($imaRetenciju && $retencijaProc > 0) {
            $parts[] = sprintf('Retencija %s%% od avansa = %s.', $f($retencijaProc), $f($retencija));
        } else {
            $parts[] = 'Retencija se ne primenjuje na avans (nije uključena garancija dobro izvršenje na ugovoru).';
        }
        $parts[] = sprintf('Za naplatu = bruto − retencija = %s.', $f($zaNaplatu));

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
        bool $imaRetenciju,
        callable $f,
    ): string {
        $tekuciKum = (float) ($obr['kumulativni_procenat'] ?? 0);
        $deltaProc = $tekuciKum - $prethodniKumProc;
        $bruto = (float) ($obr['bruto'] ?? 0);
        $opravdan = SituacijaObracunHelper::opravdanAvansIznos($obr);
        $zaNaplatu = (float) ($obr['za_naplatu'] ?? 0);

        $parts = [
            sprintf(
                'Kumulativni %% izvedenih radova %s%% − prethodni %s%% = %s%%.',
                $f($tekuciKum),
                $f($prethodniKumProc),
                $f($deltaProc),
            ),
            sprintf('Vrednost situacije (bruto) = %s%% × %s = %s.', $f($deltaProc), $f($ugovoreno), $f($bruto)),
        ];

        if ($opravdan > 0) {
            $parts[] = sprintf(
                'Opravđen avans iznos po %% izvršenja (avans na ugovoru %s) = %s — samo evidencija, ne umanjuje vrednost situacije.',
                $f($avansIznos),
                $f($opravdan),
            );
        } else {
            $parts[] = 'Nema preostalog avansa za opravdanje po ovom %% izvršenja.';
        }

        $parts[] = 'Odbitak avansa i retencija ne važe za privremenu situaciju (samo za avansni račun).';
        $parts[] = sprintf('Za naplatu = vrednost situacije (bruto) = %s.', $f($zaNaplatu));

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
        return [
            'id' => $s->id,
            'tip' => $s->tip,
            'naziv' => $s->naziv,
            'bar' => $s->bar,
            'datum' => optional($s->datum_izdavanja ?? $s->datum)->format('d.m.Y'),
            'kumulativni_procenat' => $obr['kumulativni_procenat'] ?? $s->procenat_izvedenih_radova,
            'bruto' => $obr['bruto'] ?? null,
            'opravdan_avans_iznos' => in_array((string) ($s->tip ?? ''), ['privremena', 'konacna'], true)
                ? (SituacijaObracunHelper::opravdanAvansIznos($obr) ?: null)
                : null,
            'odbitak_avans' => (string) ($s->tip ?? '') === 'avans'
                ? (SituacijaObracunHelper::odbitakAvans($obr) ?: null)
                : null,
            'retencija' => (string) ($s->tip ?? '') === 'avans' ? ($obr['retencija'] ?? null) : null,
            'za_naplatu' => $obr['za_naplatu'] ?? $s->vrednost,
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
}
