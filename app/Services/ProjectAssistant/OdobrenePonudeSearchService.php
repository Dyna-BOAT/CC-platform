<?php

namespace App\Services\ProjectAssistant;

use App\Models\ListaPonuda;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class OdobrenePonudeSearchService
{
    public function __construct(
        private readonly KategorijaRadovaFromQuestionResolver $kategorijaResolver,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function search(string $question): array
    {
        $cacheKey = 'assistant_ponude:'.md5(mb_strtolower(trim($question)));
        $ttl = (int) config('assistant.ponude_cache_ttl', 3600);

        return Cache::remember($cacheKey, $ttl, fn () => $this->searchFresh($question));
    }

    /**
     * @return array<string, mixed>
     */
    public function searchFresh(string $question): array
    {
        if (! Schema::hasTable('lista_ponudas')) {
            return ['ukupno' => 0, 'po_projektu' => [], 'kategorija' => [], 'upozorenje' => 'Tabela ponuda nije dostupna.'];
        }

        $kategorija = $this->kategorijaResolver->resolve($question);
        $hasFilter = $kategorija['keywords'] !== []
            || $kategorija['grupa_ids'] !== []
            || $kategorija['vrsta_ids'] !== []
            || $kategorija['pozicija_ids'] !== [];

        if (! $hasFilter) {
            return [
                'ukupno' => 0,
                'po_projektu' => [],
                'kategorija' => $kategorija,
                'najpovoljnije_po_valuti' => [],
                'upozorenje' => 'Nisam prepoznao kategoriju radova u pitanju. Navedite npr. betonske radove, fasadu, instalacije.',
            ];
        }

        $maxResults = (int) config('assistant.ponude_search_max_results', 50);
        $maxProjects = (int) config('assistant.ponude_search_max_projects', 10);

        $query = ListaPonuda::query()
            ->where('finalna', 'yes')
            ->with([
                'project:id,name,tender_id',
                'tender:id,name',
                'tender.project:id,name,tender_id',
                'poslovniPartner:id,naziv',
                'grupaRadova:id,naziv,sifra',
                'grupeRadova:id,naziv,sifra',
                'vrstaRadova:id,naziv,sifra',
                'pozicijaRadova:id,naziv,sifra',
            ]);

        $this->applyCategoryFilter($query, $kategorija);

        $rows = $query->orderByDesc('created_at')->limit($maxResults)->get();

        $ponude = [];
        foreach ($rows as $lp) {
            $ponude[] = $this->mapPonuda($lp);
        }

        $poProjektu = $this->groupByProject($ponude, $maxProjects);
        $najpovoljnije = $this->cheapestPerCurrency($ponude);

        return [
            'kategorija' => $kategorija,
            'ukupno' => count($ponude),
            'po_projektu' => $poProjektu,
            'najpovoljnije_po_valuti' => $najpovoljnije,
            'upozorenje' => $ponude === [] ? 'Nema odobrenih ponuda (finalna=yes) za traženu kategoriju radova.' : null,
        ];
    }

    /**
     * @param  array{keywords: list<string>, grupa_ids: list<int>, vrsta_ids: list<int>, pozicija_ids: list<int>}  $kategorija
     */
    private function applyCategoryFilter(Builder $query, array $kategorija): void
    {
        $keywords = $kategorija['keywords'];
        $grupaIds = $kategorija['grupa_ids'];
        $vrstaIds = $kategorija['vrsta_ids'];
        $pozicijaIds = $kategorija['pozicija_ids'];

        $query->where(function (Builder $outer) use ($keywords, $grupaIds, $vrstaIds, $pozicijaIds) {
            if ($grupaIds !== []) {
                $outer->orWhereIn('grupa_radova_id', $grupaIds);
                $outer->orWhereHas('grupeRadova', fn (Builder $q) => $q->whereIn('grupa_radovas.id', $grupaIds));
            }
            if ($vrstaIds !== []) {
                $outer->orWhereHas('vrstaRadova', fn (Builder $q) => $q->whereIn('vrsta_radovas.id', $vrstaIds));
            }
            if ($pozicijaIds !== []) {
                $outer->orWhereHas('pozicijaRadova', fn (Builder $q) => $q->whereIn('pozicija_radovas.id', $pozicijaIds));
            }
            foreach ($keywords as $kw) {
                $like = '%'.$kw.'%';
                $outer->orWhere('grupa_radova', 'like', $like);
                $outer->orWhereHas('grupaRadova', fn (Builder $q) => $q->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like));
                $outer->orWhereHas('grupeRadova', fn (Builder $q) => $q->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like));
                $outer->orWhereHas('vrstaRadova', fn (Builder $q) => $q->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like));
                $outer->orWhereHas('pozicijaRadova', fn (Builder $q) => $q->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like));
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function mapPonuda(ListaPonuda $lp): array
    {
        $project = $this->resolveProject($lp);

        return [
            'lista_ponuda_id' => $lp->id,
            'project_id' => $project['id'],
            'project_name' => $project['name'],
            'datum' => $lp->created_at?->format('d.m.Y') ?? '—',
            'datum_sort' => $lp->created_at?->timestamp ?? 0,
            'kooperant' => $lp->poslovniPartner?->naziv ?? $lp->naziv_ponudjaca ?? $lp->poslovni_partner_name ?? '—',
            'vrednost' => $lp->vrednost_radova !== null ? (float) $lp->vrednost_radova : null,
            'valuta' => $lp->valuta_placanja ?? '',
            'kategorija' => $this->formatKategorija($lp),
        ];
    }

    /**
     * @return array{id: int|null, name: string}
     */
    private function resolveProject(ListaPonuda $lp): array
    {
        if ($lp->relationLoaded('project') && $lp->project) {
            return ['id' => (int) $lp->project_id, 'name' => (string) $lp->project->name];
        }

        if ($lp->project_id) {
            $name = Project::query()->whereKey($lp->project_id)->value('name');

            return ['id' => (int) $lp->project_id, 'name' => (string) ($name ?? 'Projekat #'.$lp->project_id)];
        }

        if ($lp->relationLoaded('tender') && $lp->tender) {
            $proj = $lp->tender->relationLoaded('project')
                ? $lp->tender->project
                : $lp->tender->project()->first();

            return [
                'id' => $proj ? (int) $proj->id : null,
                'name' => $proj ? (string) $proj->name : (string) ($lp->tender->name ?? 'Tender #'.$lp->tender_id),
            ];
        }

        return ['id' => null, 'name' => '—'];
    }

    private function formatKategorija(ListaPonuda $lp): string
    {
        $parts = [];
        if ($lp->grupaRadova) {
            $parts[] = trim(($lp->grupaRadova->sifra ?? '').' '.$lp->grupaRadova->naziv);
        } elseif ($lp->grupeRadova?->isNotEmpty()) {
            $parts[] = $lp->grupeRadova->take(2)->map(fn ($g) => trim(($g->sifra ?? '').' '.$g->naziv))->implode(', ');
        } elseif ($lp->grupa_radova) {
            $parts[] = (string) $lp->grupa_radova;
        }
        if ($lp->vrstaRadova?->isNotEmpty()) {
            $parts[] = $lp->vrstaRadova->take(2)->pluck('naziv')->implode(', ');
        }
        if ($lp->pozicijaRadova?->isNotEmpty()) {
            $parts[] = $lp->pozicijaRadova->take(2)->pluck('naziv')->implode(', ');
        }

        return $parts !== [] ? implode(' / ', array_filter($parts)) : '—';
    }

    /**
     * @param  list<array<string, mixed>>  $ponude
     * @return list<array<string, mixed>>
     */
    private function groupByProject(array $ponude, int $maxProjects): array
    {
        $grouped = [];
        foreach ($ponude as $p) {
            $key = (string) ($p['project_id'] ?? 't_'.$p['project_name']);
            $grouped[$key]['project_id'] = $p['project_id'];
            $grouped[$key]['project_name'] = $p['project_name'];
            $grouped[$key]['ponude'][] = $p;
        }

        foreach ($grouped as &$g) {
            usort($g['ponude'], fn ($a, $b) => ($b['datum_sort'] ?? 0) <=> ($a['datum_sort'] ?? 0));
        }
        unset($g);

        $result = array_values($grouped);
        usort($result, fn ($a, $b) => strcmp((string) $a['project_name'], (string) $b['project_name']));

        return array_slice($result, 0, $maxProjects);
    }

    /**
     * @param  list<array<string, mixed>>  $ponude
     * @return list<array<string, mixed>>
     */
    private function cheapestPerCurrency(array $ponude): array
    {
        $byValuta = [];
        foreach ($ponude as $p) {
            if ($p['vrednost'] === null) {
                continue;
            }
            $valuta = $p['valuta'] !== '' ? $p['valuta'] : 'N/A';
            if (! isset($byValuta[$valuta]) || $p['vrednost'] < $byValuta[$valuta]['vrednost']) {
                $byValuta[$valuta] = $p;
            }
        }

        return array_values($byValuta);
    }
}
