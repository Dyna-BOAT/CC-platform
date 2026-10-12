<?php

namespace App\Services\Predmer;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;

/**
 * Match stavke predmera na šifarnik kategorija (grupa → vrsta → pozicija → podpozicija).
 * Ako nema dobrog poklapanja, predlaže novu vrstu u postojećoj grupi (ne kreira je).
 */
class PredmerKategorijaMatcher
{
    public const LINK_SCORE = 70;

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function enrich(array $rows): array
    {
        $catalog = $this->loadCatalog();

        foreach ($rows as $i => $row) {
            $rows[$i] = $this->enrichRow($row, $catalog);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $catalog
     * @return array<string, mixed>
     */
    public function enrichRow(array $row, array $catalog): array
    {
        $ranked = $this->rank($row, $catalog);
        $best = $ranked[0] ?? null;
        $score = (int) ($best['score'] ?? 0);

        $row['kat_candidates'] = $ranked;
        $row['kat_score'] = $score;
        $row['kat_label'] = $best['label'] ?? null;
        $row['kat_match_key'] = $best['key'] ?? null;

        $alreadyDeep = ! empty($row['vrsta_radova_id']) || ! empty($row['pozicija_radova_id']);
        $bestDeep = $this->bestOfTypes($ranked, ['pozicija', 'podpozicija'], self::LINK_SCORE);
        $bestVrsta = ($best && ($best['type'] ?? '') === 'vrsta') ? $best : null;
        $predlog = $this->predlogFields($row, $best);
        $row['kat_predlog'] = $predlog['label'];
        $row['kat_predlog_nivo'] = $predlog['nivo'];
        $row['kat_predlog_naziv'] = $predlog['naziv'];
        $row['kat_predlog_sifra'] = $predlog['sifra'];

        if (! $alreadyDeep && $bestDeep) {
            $row['grupa_radova_id'] = $bestDeep['grupa_radova_id'] ?? $row['grupa_radova_id'] ?? null;
            $row['vrsta_radova_id'] = $bestDeep['vrsta_radova_id'] ?? null;
            $row['pozicija_radova_id'] = $bestDeep['pozicija_radova_id'] ?? null;
            $row['podpozicija_radova_id'] = $bestDeep['podpozicija_radova_id'] ?? null;
            $row['kat_match_key'] = $bestDeep['key'] ?? $row['kat_match_key'];
            $row['kat_label'] = $bestDeep['label'] ?? $row['kat_label'];
            $row['kat_score'] = (int) ($bestDeep['score'] ?? $score);
            $row['kat_match_action'] = 'link';
        } elseif (! $alreadyDeep && $bestVrsta) {
            $row['grupa_radova_id'] = $bestVrsta['grupa_radova_id'] ?? $row['grupa_radova_id'] ?? null;
            $row['vrsta_radova_id'] = $bestVrsta['vrsta_radova_id'] ?? null;
            $row['pozicija_radova_id'] = null;
            $row['podpozicija_radova_id'] = null;
            $row['kat_match_key'] = $bestVrsta['key'] ?? null;
            $row['kat_label'] = $bestVrsta['label'] ?? null;
            $row['kat_score'] = (int) ($bestVrsta['score'] ?? $score);
            $row['kat_match_action'] = 'link';
        } else {
            $row['kat_match_action'] = $score >= 40 ? 'review' : 'propose';
        }

        return $row;
    }

    /**
     * @param  list<array<string, mixed>>  $ranked
     * @param  list<string>  $types
     * @return array<string, mixed>|null
     */
    private function bestOfTypes(array $ranked, array $types, int $minScore): ?array
    {
        foreach ($ranked as $candidate) {
            if (! in_array($candidate['type'] ?? '', $types, true)) {
                continue;
            }
            if ((int) ($candidate['score'] ?? 0) < $minScore) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $catalog
     * @return list<array<string, mixed>>
     */
    public function rank(array $row, array $catalog): array
    {
        $opis = $this->norm((string) ($row['opis_aktivnosti'] ?? ''));
        $sifra = $this->norm((string) ($row['sifra'] ?? $row['pozicija_predmera'] ?? $row['redni_broj_pozicije'] ?? ''));
        $tokens = $this->tokens($opis.' '.$sifra);
        $preferGrupa = (int) ($row['grupa_radova_id'] ?? 0);

        $scored = [];
        foreach ($catalog['items'] as $item) {
            if ($preferGrupa > 0 && (int) ($item['grupa_radova_id'] ?? 0) !== $preferGrupa) {
                continue;
            }
            if (! $this->looksRelated($item, $tokens, $sifra, $opis)) {
                continue;
            }
            $score = $this->scoreItem($item, $opis, $sifra);
            if ($score < 25) {
                continue;
            }
            $item['score'] = $score;
            $scored[] = $item;
        }

        usort($scored, function ($a, $b) {
            $cmp = ($b['score'] ?? 0) <=> ($a['score'] ?? 0);
            if ($cmp !== 0) {
                return $cmp;
            }

            return ($b['depth'] ?? 0) <=> ($a['depth'] ?? 0);
        });

        return array_slice($scored, 0, 8);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $best
     * @return array{nivo:string,naziv:string,sifra:?string,label:string}
     */
    public function predlogFields(array $row, ?array $best): array
    {
        $grupa = trim((string) ($row['grupa_radova_naziv'] ?? $row['grupa_radova'] ?? $row['source_sheet'] ?? ''));
        $where = $grupa !== '' ? ' u grupi „'.$grupa.'”' : '';
        $ai = trim((string) ($row['ai_predlog_nova_kategorija'] ?? ''));
        $naziv = $this->vrstaNazivFromAi($ai);
        $label = 'Predlog nove vrste'.$where.'.';
        if ($naziv !== '') {
            $label = 'Predlog nove vrste'.$where.': '.$naziv;
        }

        return [
            'nivo' => 'vrsta',
            'naziv' => $naziv,
            'sifra' => null,
            'label' => $label,
        ];
    }

    /**
     * Naziv nove vrste iz AI predloga. Pozicija i podpozicija se ne prepisuju u naziv.
     */
    private function vrstaNazivFromAi(string $ai): string
    {
        if ($ai === '') {
            return '';
        }
        if (preg_match('/^(pozicija|podpozicija|grupa)\s*:/iu', $ai)) {
            return '';
        }
        if (preg_match('/^vrsta\s*:\s*(.+)$/iu', $ai, $matches)) {
            return trim($matches[1]);
        }

        return '';
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function loadCatalog(): array
    {
        $grupe = GrupaRadova::query()->orderBy('sifra')->get(['id', 'sifra', 'naziv']);
        $vrste = VrstaRadova::query()->orderBy('sifra')->orderBy('naziv')->get(['id', 'grupa_radova_id', 'sifra', 'naziv']);
        $pozicije = PozicijaRadova::query()->orderBy('sifra')->orderBy('naziv')->limit(4000)->get(['id', 'vrsta_radova_id', 'sifra', 'naziv']);
        $podpozicije = PodpozicijaRadova::query()->orderBy('sifra')->orderBy('naziv')->limit(4000)->get(['id', 'pozicija_radova_id', 'sifra', 'naziv']);

        $grupaNaziv = $grupe->keyBy('id');
        $vrstaById = $vrste->keyBy('id');
        $pozById = $pozicije->keyBy('id');

        $items = [];
        foreach ($grupe as $g) {
            $items[] = $this->item('grupa', 1, (int) $g->id, null, null, null, $g->sifra, $g->naziv, (int) $g->id);
        }
        foreach ($vrste as $v) {
            $g = $grupaNaziv->get($v->grupa_radova_id);
            $label = trim(($g?->sifra ? $g->sifra.' ' : '').($g?->naziv ?? '')).' › '.trim(($v->sifra ? $v->sifra.' ' : '').$v->naziv);
            $items[] = $this->item('vrsta', 2, (int) $v->grupa_radova_id, (int) $v->id, null, null, $v->sifra, $v->naziv, (int) $v->grupa_radova_id, $label);
        }
        foreach ($pozicije as $p) {
            $v = $vrstaById->get($p->vrsta_radova_id);
            $g = $v ? $grupaNaziv->get($v->grupa_radova_id) : null;
            $label = implode(' › ', array_filter([
                $g ? trim(($g->sifra ? $g->sifra.' ' : '').$g->naziv) : null,
                $v ? trim(($v->sifra ? $v->sifra.' ' : '').$v->naziv) : null,
                trim(($p->sifra ? $p->sifra.' ' : '').$p->naziv),
            ]));
            $items[] = $this->item(
                'pozicija',
                3,
                $v ? (int) $v->grupa_radova_id : 0,
                (int) $p->vrsta_radova_id,
                (int) $p->id,
                null,
                $p->sifra,
                $p->naziv,
                $v ? (int) $v->grupa_radova_id : 0,
                $label
            );
        }
        foreach ($podpozicije as $pp) {
            $p = $pozById->get($pp->pozicija_radova_id);
            $v = $p ? $vrstaById->get($p->vrsta_radova_id) : null;
            $g = $v ? $grupaNaziv->get($v->grupa_radova_id) : null;
            $label = implode(' › ', array_filter([
                $g ? trim(($g->sifra ? $g->sifra.' ' : '').$g->naziv) : null,
                trim(($pp->sifra ? $pp->sifra.' ' : '').$pp->naziv),
            ]));
            $items[] = $this->item(
                'podpozicija',
                4,
                $v ? (int) $v->grupa_radova_id : 0,
                $p ? (int) $p->vrsta_radova_id : null,
                (int) $pp->pozicija_radova_id,
                (int) $pp->id,
                $pp->sifra,
                $pp->naziv,
                $v ? (int) $v->grupa_radova_id : 0,
                $label
            );
        }

        return ['items' => $items];
    }

    /**
     * @return array<string, mixed>
     */
    public function item(
        string $type,
        int $depth,
        ?int $grupaId,
        ?int $vrstaId,
        ?int $pozId,
        ?int $podId,
        ?string $sifra,
        string $naziv,
        int $grupaFilter,
        ?string $label = null
    ): array {
        $sifra = trim((string) $sifra);
        $short = trim(($sifra !== '' ? $sifra.' — ' : '').$naziv);

        return [
            'key' => $type.':'.($podId ?? $pozId ?? $vrstaId ?? $grupaId ?? 0),
            'type' => $type,
            'depth' => $depth,
            'grupa_radova_id' => $grupaId,
            'vrsta_radova_id' => $vrstaId,
            'pozicija_radova_id' => $pozId,
            'podpozicija_radova_id' => $podId,
            'sifra' => $sifra !== '' ? $sifra : null,
            'naziv' => $naziv,
            'norm' => $this->norm($sifra.' '.$naziv),
            'label' => $label ?: (ucfirst($type).': '.$short),
        ];
    }

    public function scoreText(string $a, string $b): int
    {
        $a = $this->norm($a);
        $b = $this->norm($b);
        if ($a === '' || $b === '') {
            return 0;
        }
        if ($a === $b) {
            return 100;
        }
        if (str_contains($b, $a) || str_contains($a, $b)) {
            $ratio = min(mb_strlen($a), mb_strlen($b)) / max(mb_strlen($a), mb_strlen($b));

            return (int) round(55 + 40 * $ratio);
        }
        similar_text($a, $b, $pct);

        return (int) round($pct);
    }

    /**
     * @return list<string>
     */
    public function tokens(string $s): array
    {
        $s = $this->norm($s);
        $parts = preg_split('/\s+/u', $s) ?: [];
        $stop = ['rad', 'radova', 'radove', 'i', 'za', 'na', 'sa', 'od', 'do', 'ili', 'the', 'and', 'mm', 'cm', 'kom', 'm2', 'm3'];

        return array_values(array_filter(
            $parts,
            fn ($p) => mb_strlen($p) >= 3 && ! in_array($p, $stop, true)
        ));
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<string>  $tokens
     */
    private function looksRelated(array $item, array $tokens, string $sifra, string $opis): bool
    {
        $norm = (string) ($item['norm'] ?? '');
        $itemSifra = $this->norm((string) ($item['sifra'] ?? ''));
        if ($sifra !== '' && $itemSifra !== '' && ($sifra === $itemSifra || str_starts_with($itemSifra, $sifra) || str_starts_with($sifra, $itemSifra))) {
            return true;
        }
        if ($opis !== '' && (str_contains($norm, $opis) || str_contains($opis, $norm))) {
            return true;
        }
        foreach ($tokens as $t) {
            if (str_contains($norm, $t)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function scoreItem(array $item, string $opis, string $sifra): int
    {
        $nameScore = $this->scoreText($opis, (string) ($item['naziv'] ?? ''));
        $sifraScore = 0;
        $itemSifra = $this->norm((string) ($item['sifra'] ?? ''));
        if ($sifra !== '' && $itemSifra !== '') {
            if ($sifra === $itemSifra) {
                $sifraScore = 90;
            } elseif (str_starts_with($itemSifra, $sifra) || str_starts_with($sifra, $itemSifra)) {
                $sifraScore = 60;
            }
        }
        $score = max($nameScore, $sifraScore);
        $score += min(12, ((int) ($item['depth'] ?? 1) - 1) * 4);

        return min(100, $score);
    }

    private function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = str_replace(['š', 'č', 'ć', 'ž', 'đ'], ['s', 'c', 'c', 'z', 'dj'], $s);
        $s = preg_replace('/[^\p{L}\p{N}.]+/u', ' ', $s) ?? $s;

        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }
}
