<?php

namespace App\Services\Finance;

use App\Models\Project;
use App\Models\SituacijaUlazna;
use App\Models\UgovorPodizvodjac;
use App\Support\UlaznaFakturaUgovorRef;
use App\Support\SrAmountFormat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class UlaznaFakturaUgovorPregledBuilder
{
    /**
     * Pregled isplata po ugovoru podizvođača: avans, privremene (redom), konačna.
     *
     * @return array{
     *   rows: array<int, array<string, mixed>>,
     *   bez_ugovora: array<int, array<string, mixed>>
     * }
     */
    public function build(Project $project, ?int $filterKooperantId = null, ?string $filterUgovorRef = null): array
    {
        $parsedRef = UlaznaFakturaUgovorRef::parse($filterUgovorRef);

        $ugovoriQuery = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
            ->with([
                'partner:id,naziv',
                'aneksi' => fn ($q) => $q->orderBy('id'),
                'planUgovaranja:id,project_id,grupa_radova_id,pozicija_radova_id,kooperant',
                'planUgovaranja.grupaRadova:id,naziv,sifra',
                'planUgovaranja.pozicijaRadova:id,naziv,sifra',
            ])
            ->orderBy('poslovni_partner_id')
            ->orderBy('pocetak')
            ->orderBy('id');

        if ($filterKooperantId) {
            $ugovoriQuery->where('poslovni_partner_id', $filterKooperantId);
        }

        if ($parsedRef !== null) {
            if ($parsedRef['type'] === 'u') {
                $ugovoriQuery->where('id', $parsedRef['id']);
            } else {
                $anex = \App\Models\AnexUgovorPodizvodjac::find($parsedRef['id']);
                if ($anex?->ugovor_podizvodjac_id) {
                    $ugovoriQuery->where('id', $anex->ugovor_podizvodjac_id);
                } else {
                    $ugovoriQuery->whereRaw('1 = 0');
                }
            }
        }

        $ugovori = $ugovoriQuery->get();

        $situacijeQuery = SituacijaUlazna::query()
            ->where('project_id', $project->id)
            ->orderByRaw('COALESCE(datum_izdavanja, datum, created_at) ASC')
            ->orderBy('id');

        if ($filterKooperantId) {
            $situacijeQuery->where('kooperant_id', $filterKooperantId);
        }

        if ($parsedRef !== null) {
            if ($parsedRef['type'] === 'a') {
                $situacijeQuery->where('anex_ugovor_podizvodjac_id', $parsedRef['id']);
            } else {
                $situacijeQuery->where('ugovor_podizvodjac_id', $parsedRef['id'])
                    ->whereNull('anex_ugovor_podizvodjac_id');
            }
        }

        $situacije = $situacijeQuery->with(['kooperant:id,naziv'])->get();

        $bezUgovora = $situacije->whereNull('ugovor_podizvodjac_id');

        $rows = [];
        foreach ($ugovori as $ugovor) {
            $hasAnexCol = Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id');
            if ($parsedRef !== null && $parsedRef['type'] === 'a' && $hasAnexCol) {
                $anexSits = $situacije->filter(
                    fn (SituacijaUlazna $s) => (int) ($s->anex_ugovor_podizvodjac_id ?? 0) === $parsedRef['id']
                );
                $rows[] = $this->buildUgovorRow($ugovor, $anexSits, $parsedRef['id']);
            } else {
                $ugovorSits = $situacije->filter(function (SituacijaUlazna $s) use ($ugovor, $hasAnexCol) {
                    if ((int) ($s->ugovor_podizvodjac_id ?? 0) !== (int) $ugovor->id) {
                        return false;
                    }

                    return !$hasAnexCol || empty($s->anex_ugovor_podizvodjac_id);
                });
                $rows[] = $this->buildUgovorRow($ugovor, $ugovorSits, null);
            }
        }

        $bezUgovoraGrouped = $this->buildBezUgovoraGroups($bezUgovora);

        return [
            'rows' => $rows,
            'bez_ugovora' => $bezUgovoraGrouped,
        ];
    }

    /**
     * @param  Collection<int, SituacijaUlazna>  $situacije
     * @return array<string, mixed>
     */
    private function buildUgovorRow(UgovorPodizvodjac $ugovor, Collection $situacije, ?int $filterAnexId = null): array
    {
        $avansSituacije = $situacije->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'avans')->values();
        $privremene = $situacije->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'privremena')->values();
        $konacne = $situacije->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'konacna')->values();
        $ostalo = $situacije->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'ostalo')->values();

        $avansProcenat = $ugovor->avansProcenat();
        $avansOcekivan = (bool) $ugovor->avans && $avansProcenat > 0;
        $avansIznosUgovor = $ugovor->izracunatiAvansIznos();
        $avansIznosEvidentirano = (float) $avansSituacije->sum(fn (SituacijaUlazna $s) => (float) ($s->vrednost ?? 0));

        $plan = $ugovor->planUgovaranja;
        $grupa = $plan?->grupaRadova?->naziv ?? '—';
        $pozicija = $plan?->pozicijaRadova?->naziv ?? '';

        $anexLabel = null;
        if ($filterAnexId) {
            $anex = $ugovor->aneksi?->firstWhere('id', $filterAnexId);
            $anexLabel = $anex ? ('Aneks #' . $anex->id . ' — ' . ($anex->original_name ?: 'dokument')) : ('Aneks #' . $filterAnexId);
        }

        return [
            'ugovor_id' => $ugovor->id,
            'anex_id' => $filterAnexId,
            'anex_label' => $anexLabel,
            'partner_naziv' => $ugovor->partner?->naziv ?? ($plan?->kooperant ?? '—'),
            'partner_id' => (int) ($ugovor->poslovni_partner_id ?? 0),
            'stavka_label' => trim($grupa . ($pozicija !== '' ? ' — ' . $pozicija : '')),
            'ugovor_vrednost' => (float) ($ugovor->vrednost ?? 0),
            'ugovor_valuta' => $ugovor->valuta ?? '—',
            'ugovor_period' => $this->formatPeriod($ugovor->pocetak?->format('Y-m-d'), $ugovor->kraj?->format('Y-m-d')),
            'avans' => [
                'ocekivan' => $avansOcekivan,
                'procenat' => $avansProcenat,
                'iznos_ugovor' => $avansIznosUgovor,
                'iznos_evidentirano' => $avansIznosEvidentirano,
                'status' => $this->avansStatus($avansOcekivan, $avansSituacije),
                'situacije' => $avansSituacije->map(fn (SituacijaUlazna $s) => $this->situacijaSummary($s))->all(),
            ],
            'dobro_izvrsenje_posla' => (bool) $ugovor->dobro_izvrsenje_posla,
            'zadrzavanje_procenat' => $ugovor->dobro_izvrsenje_posla
                ? UlaznaFakturaUgovorOpcijeBuilder::GARANTNI_ZADRZAVANJE_PROCENAT
                : 0.0,
            'zadrzavanje_iznos' => $ugovor->izracunatiZadrzavanjeIznos(),
            'privremene' => $privremene->values()->map(function (SituacijaUlazna $s, int $index) {
                return [
                    'redni_broj' => $index + 1,
                    'status' => 'evidentirano',
                    'situacija' => $this->situacijaSummary($s),
                ];
            })->all(),
            'privremene_broj' => $privremene->count(),
            'konacna' => [
                'status' => $konacne->isNotEmpty() ? 'evidentirano' : 'nije_evidentirano',
                'situacije' => $konacne->map(fn (SituacijaUlazna $s) => $this->situacijaSummary($s))->all(),
            ],
            'ostalo' => $ostalo->map(fn (SituacijaUlazna $s) => $this->situacijaSummary($s))->all(),
            'ukupno_evidentirano' => (float) $situacije->sum(fn (SituacijaUlazna $s) => (float) ($s->vrednost ?? 0)),
            'lista_stavki' => UlaznaFakturaStavkeLista::build($ugovor, $situacije),
            'saldo' => UlaznaFakturaUgovorSaldo::izracunaj($ugovor, $situacije),
        ];
    }

    /**
     * @param  Collection<int, SituacijaUlazna>  $bezUgovora
     * @return array<int, array<string, mixed>>
     */
    private function buildBezUgovoraGroups(Collection $bezUgovora): array
    {
        if ($bezUgovora->isEmpty()) {
            return [];
        }

        return $bezUgovora
            ->groupBy(fn (SituacijaUlazna $s) => (int) ($s->kooperant_id ?? 0))
            ->map(function (Collection $group, int $kooperantId) {
                $first = $group->first();
                $partnerNaziv = $first?->kooperant?->naziv ?? 'Nepoznat kooperant';

                return [
                    'kooperant_id' => $kooperantId ?: null,
                    'partner_naziv' => $partnerNaziv,
                    'avans' => $group->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'avans')
                        ->map(fn (SituacijaUlazna $s) => $this->situacijaSummary($s))->values()->all(),
                    'privremene' => $group->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'privremena')
                        ->values()->map(fn (SituacijaUlazna $s, int $i) => [
                            'redni_broj' => $i + 1,
                            'situacija' => $this->situacijaSummary($s),
                        ])->all(),
                    'konacna' => $group->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'konacna')
                        ->map(fn (SituacijaUlazna $s) => $this->situacijaSummary($s))->values()->all(),
                    'upozorenje' => 'Fakture nisu vezane za ugovor podizvođača — izaberite ugovor pri unosu radi tačnog pregleda.',
                ];
            })
            ->values()
            ->all();
    }

    private function normalizeTip(?string $tip): string
    {
        $t = strtolower(trim((string) $tip));

        return match ($t) {
            'avans' => 'avans',
            'privremena' => 'privremena',
            'konacna', 'končna' => 'konacna',
            default => 'ostalo',
        };
    }

    /**
     * @param  Collection<int, SituacijaUlazna>  $avansSituacije
     */
    private function avansStatus(bool $avansOcekivan, Collection $avansSituacije): string
    {
        if (!$avansOcekivan) {
            return 'nije_predvidjen';
        }
        if ($avansSituacije->isEmpty()) {
            return 'nije_placen';
        }

        return 'placen';
    }

    /**
     * @return array<string, mixed>
     */
    private function situacijaSummary(SituacijaUlazna $s): array
    {
        $datum = $s->datum_izdavanja ?? $s->datum;

        return [
            'id' => $s->id,
            'tip' => $s->tip,
            'naziv' => $s->naziv,
            'bar' => $s->bar,
            'datum' => $datum?->format('d.m.Y'),
            'datum_sort' => $datum?->format('Y-m-d'),
            'vrednost' => (float) ($s->vrednost ?? 0),
            'vrednost_fmt' => SrAmountFormat::format((float) ($s->vrednost ?? 0)),
            'valuta' => $s->valuta ?: 'RSD',
            'procenat' => $s->procenat_izvedenih_radova,
        ];
    }

    private function formatPeriod(?string $pocetak, ?string $kraj): string
    {
        if (!$pocetak && !$kraj) {
            return '—';
        }

        $p = $pocetak ? \Carbon\Carbon::parse($pocetak)->format('d.m.Y') : '—';
        $k = $kraj ? \Carbon\Carbon::parse($kraj)->format('d.m.Y') : '—';

        return $p . ' – ' . $k;
    }
}
