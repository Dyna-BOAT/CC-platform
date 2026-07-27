<?php

namespace App\Services\Predmer;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Illuminate\Support\Collection;

class PredmerAiCatalogContext
{
    /**
     * Kompaktan katalog kategorija za prompt (samo relevantne grupe).
     *
     * @param  list<int>  $grupaIds
     * @return array{grupe: list<array{id:int,sifra:string,naziv:string}>, vrste: list<array{id:int,grupa_id:int,naziv:string,sifra:?string}>, pozicije: list<array{id:int,vrsta_id:int,naziv:string,sifra:?string,jm:?string}>}
     */
    public function forGrupaIds(array $grupaIds): array
    {
        $grupaIds = array_values(array_unique(array_filter(array_map('intval', $grupaIds))));
        if ($grupaIds === []) {
            return $this->allCompact(limitGrupa: 30);
        }

        $grupe = GrupaRadova::query()
            ->whereIn('id', $grupaIds)
            ->orderBy('sifra')
            ->get(['id', 'sifra', 'naziv']);

        $vrste = VrstaRadova::query()
            ->whereIn('grupa_radova_id', $grupaIds)
            ->orderBy('sifra')
            ->orderBy('naziv')
            ->get(['id', 'grupa_radova_id', 'naziv', 'sifra']);

        $vrstaIds = $vrste->pluck('id')->all();
        $pozicije = $vrstaIds === []
            ? collect()
            : PozicijaRadova::query()
                ->whereIn('vrsta_radova_id', $vrstaIds)
                ->orderBy('sifra')
                ->orderBy('naziv')
                ->limit(500)
                ->get(['id', 'vrsta_radova_id', 'naziv', 'sifra', 'jedinica_mere']);

        return [
            'grupe' => $this->mapGrupe($grupe),
            'vrste' => $vrste->map(fn ($v) => [
                'id' => (int) $v->id,
                'grupa_id' => (int) $v->grupa_radova_id,
                'naziv' => (string) $v->naziv,
                'sifra' => $v->sifra ? (string) $v->sifra : null,
            ])->values()->all(),
            'pozicije' => $pozicije->map(fn ($p) => [
                'id' => (int) $p->id,
                'vrsta_id' => (int) $p->vrsta_radova_id,
                'naziv' => (string) $p->naziv,
                'sifra' => $p->sifra ? (string) $p->sifra : null,
                'jm' => $p->jedinica_mere ? (string) $p->jedinica_mere : null,
            ])->values()->all(),
        ];
    }

    /**
     * @return array{grupe: list<array{id:int,sifra:string,naziv:string}>, vrste: list<array{id:int,grupa_id:int,naziv:string,sifra:?string}>, pozicije: list<array{id:int,vrsta_id:int,naziv:string,sifra:?string,jm:?string}>}
     */
    private function allCompact(int $limitGrupa = 30): array
    {
        $grupe = GrupaRadova::query()->orderBy('sifra')->limit($limitGrupa)->get(['id', 'sifra', 'naziv']);
        $grupaIds = $grupe->pluck('id')->all();

        return $this->forGrupaIds($grupaIds);
    }

    /**
     * @param  Collection<int, GrupaRadova>  $grupe
     * @return list<array{id:int,sifra:string,naziv:string}>
     */
    private function mapGrupe(Collection $grupe): array
    {
        return $grupe->map(fn ($g) => [
            'id' => (int) $g->id,
            'sifra' => (string) ($g->sifra ?? ''),
            'naziv' => (string) $g->naziv,
        ])->values()->all();
    }
}
