<?php

namespace App\Services\Predmer;

use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use Illuminate\Support\Collection;

class PredmerDinamikaMatcher
{
    /**
     * @param  list<array<string, mixed>>  $predmerRows
     * @return list<array<string, mixed>>  rows with match_* fields
     */
    public function enrich(Project $project, array $predmerRows): array
    {
        $latestVerzija = DinamikaIzvodjenja::where('project_id', $project->id)->max('verzija_br');
        $dinamika = $latestVerzija
            ? DinamikaIzvodjenja::where('project_id', $project->id)
                ->where('verzija_br', $latestVerzija)
                ->get(['id', 'sifra', 'sifra_ugovaranja', 'pozicija_predmera', 'opis_radova', 'grupa_radova_id', 'jedinica_mere', 'kolicina'])
            : collect();

        $byGrupa = $dinamika->groupBy(fn ($d) => (int) ($d->grupa_radova_id ?? 0));

        $out = [];
        foreach ($predmerRows as $i => $row) {
            if (($row['row_type'] ?? 'stavka') !== 'stavka') {
                continue;
            }

            $row = $this->ensureTip($row);
            $row['_idx'] = $i;
            $grupaId = (int) ($row['grupa_radova_id'] ?? 0);
            $candidates = $byGrupa->get($grupaId, collect());
            if ($candidates->isEmpty()) {
                $candidates = $dinamika;
            }

            $ranked = $this->rankMatches($row, $candidates);
            $best = $ranked[0] ?? ['id' => null, 'score' => 0, 'label' => null];
            $row['match_dinamika_id'] = $best['id'] ?? null;
            $row['match_score'] = $best['score'] ?? 0;
            $row['match_label'] = $best['label'] ?? null;
            $row['match_candidates'] = $ranked;
            $row['match_action'] = ($best['score'] ?? 0) >= 75 ? 'link' : 'create';
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param  Collection<int, DinamikaIzvodjenja>  $candidates
     * @return list<array{id:int, score:int, label:string}>
     */
    private function rankMatches(array $row, Collection $candidates): array
    {
        $opis = $this->norm((string) ($row['opis_aktivnosti'] ?? ''));
        $sifra = $this->norm((string) ($row['sifra'] ?? $row['redni_broj_pozicije'] ?? ''));
        $poz = $this->norm((string) ($row['pozicija_predmera'] ?? $row['redni_broj_pozicije'] ?? ''));

        $ranked = [];
        foreach ($candidates as $din) {
            $score = 0;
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

            if ($score < 25) {
                continue;
            }

            $ranked[] = [
                'id' => (int) $din->id,
                'score' => min(100, $score),
                'label' => trim(($din->sifra ? '#'.$din->sifra.' ' : '').\Illuminate\Support\Str::limit((string) $din->opis_radova, 60)),
            ];
        }

        usort($ranked, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($ranked, 0, 8);
    }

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
