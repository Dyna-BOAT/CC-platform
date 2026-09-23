<?php

namespace App\Services\Finance;

use App\Models\Project;
use App\Models\SituacijaIzlazna;
use App\Models\UgovorInvestitor;
use App\Support\SituacijaRekapitulacijaDiscipline;
use App\Support\SituacijaRekapitulacijaStavkeSync;
use App\Support\RomanNumeral;
use Illuminate\Support\Collection;

/**
 * Obračun izlaznih situacija prema Structura Excel modelu (formule iz rekapitulacije).
 */
class StructuraSituacijaObracunService
{
    public function __construct(
        private readonly IzlaznaSituacijaObracunService $izlaznaObracun,
    ) {}

    /**
     * @param  Collection<int, SituacijaIzlazna>  $situacije
     * @param  array{kurs_eur_rsd?: float, avans_uplacen_rsd?: float|null, avans_kurs?: float|null}  $options
     * @return array<string, mixed>
     */
    public function build(Project $project, UgovorInvestitor $ugovor, Collection $situacije, array $options = []): array
    {
        $avansProc = max(0.0, min(100.0, (float) ($ugovor->avans ?? 0)));
        $depozitProc = $this->izlaznaObracun->depozitProcenat($ugovor);
        $imaDepozit = $this->izlaznaObracun->imaZadrzavanjeDepozita($ugovor);
        $ugovoreno = $this->izlaznaObracun->ugovorenaVrednost($ugovor);
        $valuta = $ugovor->valutaKod();

        $sorted = $this->sortSituacije($situacije);
        $avansSituacija = $sorted->first(fn (SituacijaIzlazna $s) => (string) $s->tip === 'avans');
        $privremene = $sorted->filter(fn (SituacijaIzlazna $s) => (string) $s->tip === 'privremena')->values();
        $konacna = $sorted->first(fn (SituacijaIzlazna $s) => (string) $s->tip === 'konacna');

        $avansObr = $avansSituacija && is_array($avansSituacija->obracun_json)
            ? $avansSituacija->obracun_json
            : [];

        $kursFromOptions = (float) ($options['kurs_eur_rsd'] ?? 0);
        $lastPrivModel = $privremene->last();
        $kurs = $kursFromOptions > 0
            ? $kursFromOptions
            : ($lastPrivModel ? $this->situacijaKurs($lastPrivModel, 0) : 0);
        if ($kurs <= 0) {
            $kurs = max(0.0001, (float) config('situacija-obracun.default_kurs_eur_rsd', 117.0));
        }

        $avansKurs = (float) ($options['avans_kurs'] ?? 0);
        if ($avansKurs <= 0) {
            $avansKurs = (float) ($avansObr['kurs_eur_rsd'] ?? 0);
        }
        if ($avansKurs <= 0) {
            $avansKurs = $kurs;
        }

        $avansEur = 0.0;
        if ($avansSituacija && in_array($valuta, ['EUR', 'USD'], true)) {
            $avansEur = (float) ($avansObr['bruto'] ?? $avansSituacija->vrednost ?? 0);
        }

        $avansUplacenRsd = $options['avans_uplacen_rsd'] ?? null;
        if ($avansEur > 0) {
            $avansUplacenEur = round($avansEur, 4);
            $avansUplacenRsd = round($avansEur * $avansKurs, 2);
        } else {
            if ($avansUplacenRsd === null && isset($avansObr['uplaceno_rsd'])) {
                $avansUplacenRsd = (float) $avansObr['uplaceno_rsd'];
            }
            if ($avansUplacenRsd === null && $avansSituacija) {
                $avansUplacenRsd = (float) ($avansSituacija->vrednost ?? 0);
            }
            $avansUplacenEur = $avansKurs > 0
                ? round((float) ($avansUplacenRsd ?? 0) / $avansKurs, 4)
                : 0.0;
        }
        $avansUplacenRsd = round((float) ($avansUplacenRsd ?? 0), 2);

        $privremeneRows = [];
        $kumulativEur = 0.0;
        $kumulativRsd = 0.0;
        $n = 0;
        $privremeneCount = $privremene->count();
        $prethodnaBar = null;

        $splits = SituacijaRekapitulacijaStavkeSync::runningSplits($privremene);

        foreach ($privremene as $situacija) {
            $n++;
            $split = $splits[(int) $situacija->id] ?? null;
            $prethodnaEur = $kumulativEur;
            if ($split) {
                $brutoValuta = (float) $split['period'];
                $kumulativValuta = (float) $split['kumulativ'];
                $prethodnaValuta = (float) $split['prethodna'];
                $brutoEur = $this->toEur($brutoValuta, $valuta, $kurs);
                $kumulativEur = $this->toEur($kumulativValuta, $valuta, $kurs);
                $prethodnaEur = $this->toEur($prethodnaValuta, $valuta, $kurs);
            } else {
                $brutoValuta = $this->brutoIznos($situacija);
                $brutoEur = $this->toEur($brutoValuta, $valuta, $kurs);
                $kumulativEur = round($kumulativEur + $brutoEur, 4);
            }

            // Tekuća (poslednja u ovom exportu) ide po kursu situacije D49;
            // ranije čuvaju svoj kurs iz obračuna, inače isti D49.
            $sitKurs = $n === $privremeneCount
                ? $kurs
                : $this->situacijaKurs($situacija, $kurs);

            $chain = $this->chainForBruto(
                $brutoEur,
                $avansProc,
                $depozitProc,
                $sitKurs,
                $avansKurs,
            );

            $storedKumulativRsd = $this->storedKumulativRsd($situacija);
            $prethodnaRsd = $kumulativRsd;
            $thisPeriodRsd = (float) $chain['this_period_rsd'];
            $kumulativRsd = $storedKumulativRsd !== null
                ? $storedKumulativRsd
                : round($kumulativRsd + $thisPeriodRsd, 2);

            $privremeneRows[] = [
                'redni_broj' => $n,
                'rimski' => RomanNumeral::fromInt($n),
                'situacija_id' => $situacija->id,
                'naziv' => $situacija->naziv,
                'bar' => $situacija->bar,
                'prethodna_bar' => $prethodnaBar,
                'datum' => optional($situacija->datum_izdavanja ?? $situacija->datum)->format('d.m.Y'),
                'kumulativni_procenat' => (float) ($situacija->procenat_izvedenih_radova ?? 0),
                'bruto_valuta' => round($brutoValuta, 2),
                'bruto_eur' => $brutoEur,
                'kumulativ_eur' => $kumulativEur,
                'prethodna_eur' => round($prethodnaEur, 4),
                'prethodna_rsd' => $prethodnaRsd,
                'kumulativ_rsd' => $kumulativRsd,
                'kurs_eur_rsd' => $sitKurs,
                'depozit_procenat' => $depozitProc,
                ...$chain,
            ];
            $prethodnaBar = $situacija->bar;
        }

        $lastPrivremena = $privremeneRows !== [] ? $privremeneRows[count($privremeneRows) - 1] : null;

        $opravdanPoSituaciji = array_map(
            fn (array $row) => [
                'redni_broj' => $row['redni_broj'],
                'rimski' => $row['rimski'],
                'naziv' => $row['naziv'],
                'opravdan_avans_eur' => $row['odbitak_avans_eur'],
                'opravdan_avans_rsd' => $row['odbitak_avans_rsd'],
            ],
            $privremeneRows
        );

        $ukupnoOpravdanEur = round(array_sum(array_column($privremeneRows, 'odbitak_avans_eur')), 4);
        $ukupnoOpravdanRsd = round(array_sum(array_column($privremeneRows, 'odbitak_avans_rsd')), 2);

        $privremene->each(fn (SituacijaIzlazna $s) => $s->loadMissing('rekapitulacijaStavke'));
        $grupe = $ugovor->relationLoaded('grupeRadova')
            ? $ugovor->grupeRadova
            : $ugovor->grupeRadova()->orderBy('grupa_radovas.sifra')->get();

        $discipline = SituacijaRekapitulacijaDiscipline::resolveCumulative(
            $privremene,
            (float) ($lastPrivremena['kumulativ_eur'] ?? 0.0),
            $grupe,
        );

        $konacnaRow = null;
        if ($konacna) {
            $brutoValuta = $this->brutoIznos($konacna);
            $brutoEur = $this->toEur($brutoValuta, $valuta, $kurs);
            $konacnaRow = [
                'situacija_id' => $konacna->id,
                'naziv' => $konacna->naziv,
                'bruto_valuta' => round($brutoValuta, 2),
                'bruto_eur' => $brutoEur,
                'za_uplatu_rsd' => round($brutoEur * $kurs, 2),
            ];
        }

        return [
            'ugovoreno' => $ugovoreno,
            'valuta' => $valuta,
            'kurs_eur_rsd' => $kurs,
            'avans_procenat' => $avansProc,
            'depozit_procenat' => $depozitProc,
            'retencija_procenat' => $depozitProc,
            'ima_depozit' => $imaDepozit,
            'ima_retenciju' => $imaDepozit,
            'avans' => [
                'uplacen_rsd' => $avansUplacenRsd,
                'uplacen_eur' => $avansUplacenEur,
                'kurs' => $avansKurs,
                'opravdan_eur' => $ukupnoOpravdanEur,
                'opravdan_rsd' => $ukupnoOpravdanRsd,
                'ostatak_eur' => round(max(0, $avansUplacenEur - $ukupnoOpravdanEur), 4),
                'ostatak_rsd' => round(max(0, $avansUplacenRsd - $ukupnoOpravdanRsd), 2),
                'po_situaciji' => $opravdanPoSituaciji,
            ],
            'privremene' => $privremeneRows,
            'poslednja_privremena' => $lastPrivremena,
            'discipline' => $discipline,
            'konacna' => $konacnaRow,
            'avans_situacija' => $avansSituacija ? [
                'id' => $avansSituacija->id,
                'naziv' => $avansSituacija->naziv,
                'bar' => $avansSituacija->bar,
                'datum' => optional($avansSituacija->datum_izdavanja ?? $avansSituacija->datum)->format('d.m.Y'),
                'bruto' => round($this->brutoIznos($avansSituacija), 2),
                'kurs_eur_rsd' => $avansObr['kurs_eur_rsd'] ?? null,
                'uplaceno_rsd' => $avansObr['uplaceno_rsd'] ?? null,
            ] : null,
            'broj_privremenih' => count($privremeneRows),
        ];
    }

    /**
     * Lanac F31 → F51 iz Excel rekapitulacije.
     * Avans u RSD (D22) ide po kursu avansa N12, ostalo po kursu situacije D49.
     *
     * @return array<string, float>
     */
    public function chainForBruto(
        float $brutoEur,
        float $avansProc,
        float $retencijaProc,
        float $kurs,
        ?float $avansKurs = null,
    ): array {
        $f31 = round($brutoEur, 4);
        $f35 = round($f31 * $avansProc / 100, 4);
        $f39 = round($f31 - $f35, 4);
        $f43 = round($f31 * $retencijaProc / 100, 4);
        $f45 = round($f39 - $f43, 4);
        $f51 = round($f45 * $kurs, 2);
        $avansKursRsd = max(0.0001, (float) ($avansKurs ?? $kurs));
        $odbitakAvansRsd = round($f35 * $avansKursRsd, 2);
        $posleAvansaRsd = round($f39 * $kurs, 2);

        return [
            'f31_bruto_eur' => $f31,
            'odbitak_avans_eur' => $f35,
            'posle_avansa_eur' => $f39,
            'retencija_eur' => $f43,
            'za_uplatu_eur' => $f45,
            'za_uplatu_rsd' => $f51,
            'odbitak_avans_rsd' => $odbitakAvansRsd,
            'retencija_rsd' => round($f43 * $kurs, 2),
            'posle_avansa_rsd' => $posleAvansaRsd,
            'this_period_rsd' => round($odbitakAvansRsd + $posleAvansaRsd, 2),
        ];
    }

    private function situacijaKurs(SituacijaIzlazna $situacija, float $fallback): float
    {
        $obr = is_array($situacija->obracun_json) ? $situacija->obracun_json : [];
        $stored = (float) ($obr['kurs_eur_rsd'] ?? 0);

        return $stored > 0 ? $stored : $fallback;
    }

    private function storedKumulativRsd(SituacijaIzlazna $situacija): ?float
    {
        $obr = is_array($situacija->obracun_json) ? $situacija->obracun_json : [];
        if (! isset($obr['kumulativ_rsd'])) {
            return null;
        }
        $value = (float) $obr['kumulativ_rsd'];

        return $value > 0 ? round($value, 2) : null;
    }

    private function brutoIznos(SituacijaIzlazna $situacija): float
    {
        $obr = is_array($situacija->obracun_json) ? $situacija->obracun_json : [];
        $fromObracun = (float) ($obr['bruto'] ?? 0);
        if ($fromObracun > 0) {
            return $fromObracun;
        }

        return (float) (SituacijaRekapitulacijaStavkeSync::brutoZaObracun($situacija) ?? 0);
    }

    private function toEur(float $amount, string $valuta, float $kurs): float
    {
        if ($valuta === 'EUR') {
            return round($amount, 4);
        }

        return round($amount / $kurs, 4);
    }

    /**
     * @param  Collection<int, SituacijaIzlazna>  $situacije
     * @return Collection<int, SituacijaIzlazna>
     */
    private function sortSituacije(Collection $situacije): Collection
    {
        return $situacije
            ->filter(fn (SituacijaIzlazna $s) => in_array((string) ($s->tip ?? ''), ['avans', 'privremena', 'konacna'], true))
            ->sortBy(fn (SituacijaIzlazna $s) => $this->sortKey($s))
            ->values();
    }

    private function sortKey(SituacijaIzlazna $s): string
    {
        $tipOrder = match ((string) ($s->tip ?? '')) {
            'avans' => '1',
            'privremena' => '2',
            'konacna' => '9',
            default => '5',
        };
        $d = $s->datum_izdavanja ?? $s->datum ?? $s->created_at;

        return $tipOrder . '-' . ($d ? $d->format('Y-m-d') : '0000-00-00') . '-' . str_pad((string) $s->id, 8, '0', STR_PAD_LEFT);
    }

    /**
     * Podaci za Excel jedne situacije (rekapitulacija + obračun tog računa).
     *
     * @param  Collection<int, SituacijaIzlazna>  $situacije
     * @param  array{kurs_eur_rsd?: float, avans_uplacen_rsd?: float|null, avans_kurs?: float|null}  $options
     * @return array<string, mixed>
     */
    public function buildDataForSituacija(
        Project $project,
        UgovorInvestitor $ugovor,
        Collection $situacije,
        SituacijaIzlazna $target,
        array $options = [],
    ): array {
        $data = $this->build($project, $ugovor, $situacije, $options);
        $grupe = $ugovor->relationLoaded('grupeRadova')
            ? $ugovor->grupeRadova
            : $ugovor->grupeRadova()->orderBy('grupa_radovas.sifra')->get();

        $target->loadMissing('rekapitulacijaStavke');

        if ((string) $target->tip === 'privremena') {
            $privRow = collect($data['privremene'] ?? [])
                ->first(fn (array $row) => (int) ($row['situacija_id'] ?? 0) === (int) $target->id);

            if ($privRow) {
                $data['poslednja_privremena'] = $privRow;
                $n = (int) ($privRow['redni_broj'] ?? 1);
                $data['broj_privremenih'] = $n;
                $data['privremene'] = array_values(array_filter(
                    $data['privremene'] ?? [],
                    fn (array $row) => (int) ($row['redni_broj'] ?? 0) <= $n
                ));
                $sorted = $this->sortSituacije($situacije)
                    ->filter(fn (SituacijaIzlazna $s) => (string) $s->tip === 'privremena')
                    ->values()
                    ->take($n);
                $sorted->each(fn (SituacijaIzlazna $s) => $s->loadMissing('rekapitulacijaStavke'));
                $data['discipline'] = SituacijaRekapitulacijaDiscipline::resolveCumulative(
                    $sorted,
                    (float) ($privRow['kumulativ_eur'] ?? 0.0),
                    $grupe,
                );
            }
        } elseif ((string) $target->tip === 'konacna' && ! empty($data['konacna'])) {
            $data['discipline'] = SituacijaRekapitulacijaDiscipline::resolveForSituacija(
                $target,
                (float) ($data['konacna']['bruto_eur'] ?? 0.0),
                $grupe,
            );
        }

        $data['export_situacija'] = [
            'id' => $target->id,
            'naziv' => $target->naziv,
            'tip' => $target->tip,
        ];

        return $data;
    }
}
