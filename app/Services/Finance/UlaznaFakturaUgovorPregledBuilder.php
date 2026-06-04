<?php

namespace App\Services\Finance;

use App\Models\Project;
use App\Models\SituacijaUlazna;
use App\Models\UgovorPodizvodjac;
use Illuminate\Support\Collection;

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
    public function build(Project $project, ?int $filterKooperantId = null): array
    {
        $ugovoriQuery = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
            ->with([
                'partner:id,naziv',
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

        $ugovori = $ugovoriQuery->get();

        $situacijeQuery = SituacijaUlazna::query()
            ->where('project_id', $project->id)
            ->orderByRaw('COALESCE(datum_izdavanja, datum, created_at) ASC')
            ->orderBy('id');

        if ($filterKooperantId) {
            $situacijeQuery->where('kooperant_id', $filterKooperantId);
        }

        $situacije = $situacijeQuery->with(['kooperant:id,naziv'])->get();

        $byUgovor = $situacije->whereNotNull('ugovor_podizvodjac_id')->groupBy('ugovor_podizvodjac_id');
        $bezUgovora = $situacije->whereNull('ugovor_podizvodjac_id');

        $rows = [];
        foreach ($ugovori as $ugovor) {
            $rows[] = $this->buildUgovorRow($ugovor, $byUgovor->get($ugovor->id, collect()));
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
    private function buildUgovorRow(UgovorPodizvodjac $ugovor, Collection $situacije): array
    {
        $avansSituacije = $situacije->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'avans')->values();
        $privremene = $situacije->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'privremena')->values();
        $konacne = $situacije->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'konacna')->values();
        $ostalo = $situacije->filter(fn (SituacijaUlazna $s) => $this->normalizeTip($s->tip) === 'ostalo')->values();

        $avansOcekivan = (bool) $ugovor->avans && (float) ($ugovor->avans_iznos ?? 0) > 0;
        $avansIznosUgovor = (float) ($ugovor->avans_iznos ?? 0);
        $avansIznosEvidentirano = (float) $avansSituacije->sum(fn (SituacijaUlazna $s) => (float) ($s->vrednost ?? 0));

        $plan = $ugovor->planUgovaranja;
        $grupa = $plan?->grupaRadova?->naziv ?? '—';
        $pozicija = $plan?->pozicijaRadova?->naziv ?? '';

        return [
            'ugovor_id' => $ugovor->id,
            'partner_naziv' => $ugovor->partner?->naziv ?? ($plan?->kooperant ?? '—'),
            'partner_id' => (int) ($ugovor->poslovni_partner_id ?? 0),
            'stavka_label' => trim($grupa . ($pozicija !== '' ? ' — ' . $pozicija : '')),
            'ugovor_vrednost' => (float) ($ugovor->vrednost ?? 0),
            'ugovor_valuta' => $ugovor->valuta ?? '—',
            'ugovor_period' => $this->formatPeriod($ugovor->pocetak?->format('Y-m-d'), $ugovor->kraj?->format('Y-m-d')),
            'avans' => [
                'ocekivan' => $avansOcekivan,
                'iznos_ugovor' => $avansIznosUgovor,
                'iznos_evidentirano' => $avansIznosEvidentirano,
                'status' => $this->avansStatus($avansOcekivan, $avansSituacije),
                'situacije' => $avansSituacije->map(fn (SituacijaUlazna $s) => $this->situacijaSummary($s))->all(),
            ],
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
