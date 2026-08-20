<?php

namespace App\Services\Predmer;

use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PredmerDinamikaMatcher
{
    public const LINK_SCORE = 75;

    public const UNIQUE_CATEGORY_SCORE = 80;

    /**
     * @param  list<array<string, mixed>>  $predmerRows
     * @return list<array<string, mixed>>  rows with match_* fields
     */
    public function enrich(Project $project, array $predmerRows): array
    {
        return $this->enrichRows($predmerRows, $this->loadLatest($project));
    }

    /**
     * @return Collection<int, object>
     */
    public function loadLatest(Project $project): Collection
    {
        $latestVerzija = DinamikaIzvodjenja::where('project_id', $project->id)->max('verzija_br');
        if (! $latestVerzija) {
            return collect();
        }

        return DinamikaIzvodjenja::where('project_id', $project->id)
            ->where('verzija_br', $latestVerzija)
            ->get([
                'id',
                'sifra',
                'sifra_ugovaranja',
                'pozicija_predmera',
                'opis_radova',
                'grupa_radova_id',
                'vrsta_radova_id',
                'pozicija_radova_id',
                'podpozicija_radova_id',
                'jedinica_mere',
                'kolicina',
            ]);
    }

    /**
     * @param  list<array<string, mixed>>  $predmerRows
     * @param  Collection<int, object>  $dinamika
     * @return list<array<string, mixed>>
     */
    public function enrichRows(array $predmerRows, Collection $dinamika): array
    {
        $out = [];
        foreach ($predmerRows as $i => $row) {
            if (($row['row_type'] ?? 'stavka') !== 'stavka') {
                continue;
            }
            $row['_idx'] = $i;
            $out[] = $this->matchRow($row, $dinamika);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, object>  $dinamika
     * @return array<string, mixed>
     */
    public function matchRow(array $row, Collection $dinamika): array
    {
        $row = $this->ensureTip($row);
        $candidates = $this->candidatesFor($row, $dinamika);
        $categoryFiltered = $this->hasCategory($row) && $candidates->isNotEmpty();
        $uniqueCategory = $categoryFiltered && $candidates->count() === 1;

        $ranked = $this->rankMatches($row, $candidates, $uniqueCategory);
        $best = $ranked[0] ?? ['id' => null, 'score' => 0, 'label' => null];
        $row['match_dinamika_id'] = $best['id'] ?? null;
        $row['match_score'] = $best['score'] ?? 0;
        $row['match_label'] = $best['label'] ?? null;
        $row['match_candidates'] = $ranked;
        $row['match_action'] = $this->shouldLink($best, $uniqueCategory, $this->hasDeepCategory($row))
            ? 'link'
            : 'create';

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, object>  $dinamika
     * @return array{
     *     match_dinamika_id:?int,
     *     match_score:int,
     *     match_label:?string,
     *     match_action:string,
     *     match_candidates:list<array{id:int, score:int, label:string}>
     * }
     */
    public function matchPayload(array $row, Collection $dinamika): array
    {
        $matched = $this->matchRow($row, $dinamika);

        return [
            'match_dinamika_id' => $matched['match_dinamika_id'] ?? null,
            'match_score' => (int) ($matched['match_score'] ?? 0),
            'match_label' => $matched['match_label'] ?? null,
            'match_action' => (string) ($matched['match_action'] ?? 'create'),
            'match_candidates' => is_array($matched['match_candidates'] ?? null) ? $matched['match_candidates'] : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, object>  $dinamika
     * @return Collection<int, object>
     */
    private function candidatesFor(array $row, Collection $dinamika): Collection
    {
        $pod = (int) ($row['podpozicija_radova_id'] ?? 0);
        $poz = (int) ($row['pozicija_radova_id'] ?? 0);
        $vrsta = (int) ($row['vrsta_radova_id'] ?? 0);
        $grupa = (int) ($row['grupa_radova_id'] ?? 0);

        foreach ([
            ['podpozicija_radova_id', $pod],
            ['pozicija_radova_id', $poz],
            ['vrsta_radova_id', $vrsta],
            ['grupa_radova_id', $grupa],
        ] as [$col, $id]) {
            if ($id <= 0) {
                continue;
            }
            $filtered = $dinamika->filter(fn ($d) => (int) ($d->{$col} ?? 0) === $id);
            if ($filtered->isNotEmpty()) {
                return $filtered->values();
            }
        }

        if ($this->hasCategory($row)) {
            return collect();
        }

        return $dinamika;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function hasCategory(array $row): bool
    {
        return (int) ($row['grupa_radova_id'] ?? 0) > 0
            || (int) ($row['vrsta_radova_id'] ?? 0) > 0
            || (int) ($row['pozicija_radova_id'] ?? 0) > 0
            || (int) ($row['podpozicija_radova_id'] ?? 0) > 0;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function hasDeepCategory(array $row): bool
    {
        return (int) ($row['vrsta_radova_id'] ?? 0) > 0
            || (int) ($row['pozicija_radova_id'] ?? 0) > 0
            || (int) ($row['podpozicija_radova_id'] ?? 0) > 0;
    }

    /**
     * @param  array{id:?int, score:int, label:?string}  $best
     */
    private function shouldLink(array $best, bool $uniqueCategory, bool $deepCategory): bool
    {
        $id = (int) ($best['id'] ?? 0);
        $score = (int) ($best['score'] ?? 0);
        if ($id <= 0 || $score <= 0) {
            return false;
        }
        if ($uniqueCategory) {
            return true;
        }
        if ($score >= self::LINK_SCORE) {
            return true;
        }

        return $deepCategory && $score >= 50;
    }

    /**
     * @param  Collection<int, object>  $candidates
     * @return list<array{id:int, score:int, label:string}>
     */
    private function rankMatches(array $row, Collection $candidates, bool $uniqueCategory): array
    {
        $opis = $this->norm((string) ($row['opis_aktivnosti'] ?? ''));
        $sifra = $this->norm((string) ($row['sifra'] ?? $row['redni_broj_pozicije'] ?? ''));
        $poz = $this->norm((string) ($row['pozicija_predmera'] ?? $row['redni_broj_pozicije'] ?? ''));

        $ranked = [];
        foreach ($candidates as $din) {
            $score = $this->categoryBonus($row, $din);
            $dinSifra = $this->norm((string) ($din->sifra ?? $din->sifra_ugovaranja ?? ''));
            $dinPoz = $this->norm((string) ($din->pozicija_predmera ?? ''));
            $dinOpis = $this->norm((string) ($din->opis_radova ?? ''));

            if ($sifra !== '' && $dinSifra !== '' && $sifra === $dinSifra) {
                $score += 55;
            }
            if ($poz !== '' && $dinPoz !== '' && $poz === $dinPoz) {
                $score += 25;
            }
            if ($opis !== '' && $dinOpis !== '') {
                similar_text($opis, $dinOpis, $pct);
                $score += (int) round($pct * 0.45);
            }

            if ($uniqueCategory) {
                $score = max($score, self::UNIQUE_CATEGORY_SCORE);
            }

            if ($score < 25) {
                continue;
            }

            $ranked[] = [
                'id' => (int) $din->id,
                'score' => min(100, $score),
                'label' => trim(($din->sifra ? '#'.$din->sifra.' ' : '').Str::limit((string) $din->opis_radova, 60)),
            ];
        }

        usort($ranked, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($ranked, 0, 8);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function categoryBonus(array $row, object $din): int
    {
        $pod = (int) ($row['podpozicija_radova_id'] ?? 0);
        $poz = (int) ($row['pozicija_radova_id'] ?? 0);
        $vrsta = (int) ($row['vrsta_radova_id'] ?? 0);
        $grupa = (int) ($row['grupa_radova_id'] ?? 0);

        if ($pod > 0 && $pod === (int) ($din->podpozicija_radova_id ?? 0)) {
            return 50;
        }
        if ($poz > 0 && $poz === (int) ($din->pozicija_radova_id ?? 0)) {
            return 40;
        }
        if ($vrsta > 0 && $vrsta === (int) ($din->vrsta_radova_id ?? 0)) {
            return 25;
        }
        if ($grupa > 0 && $grupa === (int) ($din->grupa_radova_id ?? 0)) {
            return 10;
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function ensureTip(array $row): array
    {
        $tip = strtolower(trim((string) ($row['tip_angazovanja'] ?? '')));
        if (in_array($tip, ['rad', 'materijal', 'radimaterijal'], true)) {
            $row['tip_angazovanja'] = $tip;

            return $row;
        }

        $opis = mb_strtolower((string) ($row['opis_aktivnosti'] ?? ''));
        if (preg_match('/\b(materijal|dobava|nabavka|oprema|uređaj|uredjaj)\b/u', $opis)) {
            $row['tip_angazovanja'] = 'materijal';
        } else {
            $row['tip_angazovanja'] = 'radimaterijal';
        }

        return $row;
    }

    private function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;

        return $s;
    }
}
