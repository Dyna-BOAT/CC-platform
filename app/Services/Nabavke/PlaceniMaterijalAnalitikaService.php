<?php

namespace App\Services\Nabavke;

use App\Models\PlaceniMaterijalStavka;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PlaceniMaterijalAnalitikaService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function build(array $filters): ?array
    {
        $sifra = trim((string) ($filters['sifra_artikla'] ?? ''));
        $naziv = trim((string) ($filters['naziv_artikla'] ?? ''));

        if ($sifra === '' && $naziv === '') {
            return null;
        }

        $query = $this->baseQuery($filters);

        if (! $query->exists()) {
            return [
                'summary' => null,
                'by_partner' => [],
                'by_month' => [],
                'documents' => [],
                'materials' => [],
            ];
        }

        $rows = (clone $query)->orderBy('datum_izdavanja')->get();

        return [
            'summary' => $this->buildSummary($rows),
            'by_partner' => $this->buildByPartner($rows),
            'by_month' => $this->buildByMonth($rows),
            'documents' => $this->buildDocuments($rows),
            'materials' => $this->buildMaterialVariants($rows),
        ];
    }

    /**
     * @return Collection<int, object{sifra_artikla: string, naziv_artikla: string}>
     */
    public function suggestMaterials(array $filters, int $limit = 30): Collection
    {
        $q = trim((string) ($filters['q'] ?? ''));
        if (mb_strlen($q) < 2) {
            return collect();
        }

        $query = PlaceniMaterijalStavka::query()
            ->select(['sifra_artikla', 'naziv_artikla'])
            ->where(function (Builder $builder) use ($q) {
                $builder->where('sifra_artikla', 'like', '%' . $q . '%')
                    ->orWhere('naziv_artikla', 'like', '%' . $q . '%');
            });

        if (! empty($filters['project_id'])) {
            $query->where('project_id', (int) $filters['project_id']);
        }

        return $query
            ->distinct()
            ->orderBy('sifra_artikla')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function baseQuery(array $filters): Builder
    {
        $query = PlaceniMaterijalStavka::query();

        if (! empty($filters['project_id'])) {
            $query->where('project_id', (int) $filters['project_id']);
        }
        if (! empty($filters['datum_od'])) {
            $query->whereDate('datum_izdavanja', '>=', $filters['datum_od']);
        }
        if (! empty($filters['datum_do'])) {
            $query->whereDate('datum_izdavanja', '<=', $filters['datum_do']);
        }
        if (! empty($filters['partner'])) {
            $query->where('naziv_partnera', 'like', '%' . $filters['partner'] . '%');
        }
        if (! empty($filters['sifra_partnera'])) {
            $query->where('sifra_partnera', 'like', '%' . $filters['sifra_partnera'] . '%');
        }
        if (! empty($filters['broj_dokumenta'])) {
            $query->where('broj_dokumenta', 'like', '%' . $filters['broj_dokumenta'] . '%');
        }

        $sifra = trim((string) ($filters['sifra_artikla'] ?? ''));
        $naziv = trim((string) ($filters['naziv_artikla'] ?? ''));

        if ($sifra !== '') {
            $query->where('sifra_artikla', 'like', '%' . $sifra . '%');
        }
        if ($naziv !== '') {
            $query->where('naziv_artikla', 'like', '%' . $naziv . '%');
        }

        return $query;
    }

    private function buildSummary(Collection $rows): array
    {
        $kolicina = (float) $rows->sum('kolicina');
        $bezPdv = (float) $rows->sum('iznos_bez_pdv');
        $saPdv = (float) $rows->sum('iznos_sa_pdv');

        $dates = $rows->pluck('datum_izdavanja')->filter();
        $firstDate = $dates->min();
        $lastDate = $dates->max();

        $jedinica = $rows->pluck('jedinica_mere')->filter()->countBy()->sortDesc()->keys()->first();

        $primary = $rows->first();

        return [
            'sifra_artikla' => $primary?->sifra_artikla,
            'naziv_artikla' => $primary?->naziv_artikla,
            'jedinica_mere' => $jedinica,
            'stavki' => $rows->count(),
            'dokumenata' => $rows->pluck('broj_dokumenta')->filter()->unique()->count(),
            'partnera' => $rows->pluck('sifra_partnera')->filter()->unique()->count(),
            'kolicina' => $kolicina,
            'bez_pdv' => $bezPdv,
            'sa_pdv' => $saPdv,
            'prosecna_jed_cena_bez_pdv' => $kolicina > 0 ? $bezPdv / $kolicina : null,
            'prosecna_jed_cena_sa_pdv' => $kolicina > 0 ? $saPdv / $kolicina : null,
            'prvi_datum' => $firstDate,
            'poslednji_datum' => $lastDate,
        ];
    }

    private function buildByPartner(Collection $rows): array
    {
        return $rows
            ->groupBy(fn ($r) => ($r->sifra_partnera ?: '—') . '|' . ($r->naziv_partnera ?: '—'))
            ->map(function (Collection $group) {
                $first = $group->first();
                $kolicina = (float) $group->sum('kolicina');

                return [
                    'sifra_partnera' => $first->sifra_partnera,
                    'naziv_partnera' => $first->naziv_partnera,
                    'stavki' => $group->count(),
                    'dokumenata' => $group->pluck('broj_dokumenta')->filter()->unique()->count(),
                    'kolicina' => $kolicina,
                    'bez_pdv' => (float) $group->sum('iznos_bez_pdv'),
                    'sa_pdv' => (float) $group->sum('iznos_sa_pdv'),
                    'prosecna_jed_cena_bez_pdv' => $kolicina > 0
                        ? (float) $group->sum('iznos_bez_pdv') / $kolicina
                        : null,
                ];
            })
            ->sortByDesc('bez_pdv')
            ->values()
            ->all();
    }

    private function buildByMonth(Collection $rows): array
    {
        return $rows
            ->filter(fn ($r) => $r->datum_izdavanja)
            ->groupBy(fn ($r) => $r->datum_izdavanja->format('Y-m'))
            ->map(function (Collection $group, string $month) {
                $kolicina = (float) $group->sum('kolicina');

                return [
                    'mesec' => $month,
                    'mesec_label' => $group->first()->datum_izdavanja->format('m/Y'),
                    'stavki' => $group->count(),
                    'kolicina' => $kolicina,
                    'bez_pdv' => (float) $group->sum('iznos_bez_pdv'),
                    'sa_pdv' => (float) $group->sum('iznos_sa_pdv'),
                    'prosecna_jed_cena_bez_pdv' => $kolicina > 0
                        ? (float) $group->sum('iznos_bez_pdv') / $kolicina
                        : null,
                ];
            })
            ->sortKeys()
            ->values()
            ->all();
    }

    private function buildDocuments(Collection $rows): array
    {
        return $rows
            ->sortByDesc('datum_izdavanja')
            ->map(function ($r) {
                $kolicina = (float) ($r->kolicina ?? 0);
                $bezPdv = (float) ($r->iznos_bez_pdv ?? 0);

                return [
                    'broj_dokumenta' => $r->broj_dokumenta,
                    'datum_izdavanja' => $r->datum_izdavanja,
                    'datum_prometa' => $r->datum_prometa,
                    'sifra_partnera' => $r->sifra_partnera,
                    'naziv_partnera' => $r->naziv_partnera,
                    'kolicina' => $kolicina,
                    'jedinica_mere' => $r->jedinica_mere,
                    'bez_pdv' => $bezPdv,
                    'sa_pdv' => (float) ($r->iznos_sa_pdv ?? 0),
                    'jed_cena_bez_pdv' => $kolicina > 0 ? $bezPdv / $kolicina : null,
                ];
            })
            ->values()
            ->all();
    }

    private function buildMaterialVariants(Collection $rows): array
    {
        return $rows
            ->groupBy(fn ($r) => ($r->sifra_artikla ?: '—') . '|' . ($r->naziv_artikla ?: '—'))
            ->map(function (Collection $group) {
                $first = $group->first();
                $kolicina = (float) $group->sum('kolicina');

                return [
                    'sifra_artikla' => $first->sifra_artikla,
                    'naziv_artikla' => $first->naziv_artikla,
                    'jedinica_mere' => $group->pluck('jedinica_mere')->filter()->first(),
                    'stavki' => $group->count(),
                    'kolicina' => $kolicina,
                    'bez_pdv' => (float) $group->sum('iznos_bez_pdv'),
                ];
            })
            ->sortByDesc('bez_pdv')
            ->values()
            ->all();
    }
}
