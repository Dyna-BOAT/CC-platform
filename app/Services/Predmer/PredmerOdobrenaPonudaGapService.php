<?php

namespace App\Services\Predmer;

use App\Models\DinamikaIzvodjenja;
use App\Models\PredmerPrepareDraft;
use App\Models\Project;
use App\Models\UgovorGkKolicina;
use App\Support\PredmerPositionKey;
use App\Support\PredmerSifra;
use Illuminate\Support\Facades\Schema;

/**
 * Predmer stavke u dinamici vs stavke iz odobrene ponude (Excel / GK količine).
 * „Nije ugovoreno” = količina u dinamici bez para po šifri / POZ / opisu.
 */
class PredmerOdobrenaPonudaGapService
{
    /**
     * @return array<string, mixed>
     */
    public function forProject(Project $project): array
    {
        $empty = $this->emptyResult();
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return $empty;
        }

        $verzija = (int) (DinamikaIzvodjenja::query()->where('project_id', $project->id)->max('verzija_br') ?? 0);
        if ($verzija <= 0) {
            return $empty;
        }

        $query = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->where('verzija_br', $verzija)
            ->with(['grupaRadova:id,sifra,naziv']);
        if (Schema::hasColumn('dinamika_izvodjenjas', 'predmer_source_sheet')) {
            $query->orderBy('predmer_source_sheet');
        }
        $dinamika = $query
            ->orderBy('grupa_radova_id')
            ->orderBy('id')
            ->get();

        $offerIndex = $this->indexOfferItems($this->collectOfferItems($project));
        $byGrupa = [];
        $bySheet = [];
        $nijeRows = [];
        $ugovorenoQty = 0.0;
        $nijeQty = 0.0;
        $ugovorenoCount = 0;
        $nijeCount = 0;
        $dinamikaCount = 0;

        foreach ($dinamika as $din) {
            if (! $this->isPredmerStavka($din)) {
                continue;
            }
            $dinamikaCount++;
            $qty = round((float) ($din->kolicina ?? 0), 4);
            $grupaLabel = $this->grupaLabel($din);
            $sheetLabel = $this->sheetLabel($din);
            $linked = $this->matchOffer($din, $offerIndex) !== null;

            $this->addBucket($byGrupa, $grupaLabel, $qty, $linked);
            $this->addBucket($bySheet, $sheetLabel, $qty, $linked);

            if ($linked) {
                $ugovorenoQty += $qty;
                $ugovorenoCount++;
            } else {
                $nijeQty += $qty;
                $nijeCount++;
                if (count($nijeRows) < 120) {
                    $nijeRows[] = [
                        'sifra' => trim((string) ($din->sifra ?: $din->sifra_ugovaranja ?: '')),
                        'poz' => trim((string) ($din->pozicija_predmera ?? '')),
                        'opis' => trim((string) ($din->opis_radova ?? '')),
                        'jm' => trim((string) ($din->jedinica_mere ?? '')),
                        'kolicina' => $qty,
                        'grupa' => $grupaLabel,
                        'sheet' => $sheetLabel,
                    ];
                }
            }
        }

        $totalQty = $ugovorenoQty + $nijeQty;
        $totalCount = $ugovorenoCount + $nijeCount;

        return [
            'has_data' => $dinamikaCount > 0,
            'verzija_br' => $verzija,
            'offer_rows' => count($offerIndex) > 0 ? $this->uniqueOfferCount($offerIndex) : 0,
            'dinamika_rows' => $dinamikaCount,
            'ugovoreno_qty' => round($ugovorenoQty, 3),
            'nije_qty' => round($nijeQty, 3),
            'total_qty' => round($totalQty, 3),
            'ugovoreno_count' => $ugovorenoCount,
            'nije_count' => $nijeCount,
            'total_count' => $totalCount,
            'nije_pct_qty' => $totalQty > 0 ? round(($nijeQty / $totalQty) * 100, 1) : 0.0,
            'nije_pct_count' => $totalCount > 0 ? round(($nijeCount / $totalCount) * 100, 1) : 0.0,
            'by_grupa' => $this->chartSeries($byGrupa),
            'by_sheet' => $this->chartSeries($bySheet),
            'nije_rows' => $nijeRows,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, array<string, mixed>>
     */
    public function indexOfferItems(array $items): array
    {
        $index = [];
        foreach ($items as $item) {
            foreach ($this->offerKeys($item) as $key) {
                $index[$key] = $item;
            }
        }

        return $index;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    public function offerKeys(array $item): array
    {
        $sifra = $item['sifra'] ?? null;
        $poz = $item['pozicija_predmera'] ?? $item['redni_broj'] ?? null;
        $opis = $item['opis'] ?? $item['opis_aktivnosti'] ?? null;

        return array_values(array_filter([
            PredmerPositionKey::sifraKey(is_string($sifra) || is_numeric($sifra) ? (string) $sifra : null),
            PredmerSifra::isHierarchical(is_string($poz) || is_numeric($poz) ? (string) $poz : null)
                ? PredmerPositionKey::sifraKey((string) $poz)
                : PredmerPositionKey::rbKey(is_string($poz) || is_numeric($poz) ? (string) $poz : null),
            PredmerPositionKey::opisKey(is_string($opis) ? $opis : null),
        ]));
    }

    /**
     * @param  array<string, array<string, mixed>>  $offerIndex
     * @return array<string, mixed>|null
     */
    public function matchOffer(DinamikaIzvodjenja $din, array $offerIndex): ?array
    {
        foreach ($this->dinamikaKeys($din) as $key) {
            if (isset($offerIndex[$key])) {
                return $offerIndex[$key];
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function dinamikaKeys(DinamikaIzvodjenja $din): array
    {
        return array_values(array_filter([
            PredmerPositionKey::sifraKey($din->sifra),
            PredmerPositionKey::sifraKey($din->sifra_ugovaranja),
            PredmerSifra::isHierarchical($din->pozicija_predmera)
                ? PredmerPositionKey::sifraKey($din->pozicija_predmera)
                : PredmerPositionKey::rbKey($din->pozicija_predmera),
            PredmerPositionKey::rbKey($din->sifra),
            PredmerPositionKey::opisKey($din->opis_radova),
        ]));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectOfferItems(Project $project): array
    {
        $items = [];

        if (Schema::hasTable('predmer_prepare_drafts')) {
            $q = PredmerPrepareDraft::query()
                ->where('document_type', OdobrenaPonudaPredmerKatService::DOCUMENT_TYPE)
                ->orderByDesc('id');
            if (Schema::hasColumn('predmer_prepare_drafts', 'project_id')) {
                $q->where('project_id', $project->id);
            }
            $drafts = $q->get();
            $seen = [];
            foreach ($drafts as $draft) {
                $key = ((int) ($draft->lista_ponuda_id ?? 0)).':'.((int) ($draft->ponuda_dokument_id ?? 0));
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $rows = $draft->draftRows()->get();
                if ($rows->isEmpty()) {
                    foreach ($draft->rows() as $row) {
                        $items[] = [
                            'sifra' => $row['sifra'] ?? null,
                            'pozicija_predmera' => $row['pozicija_predmera'] ?? $row['redni_broj_pozicije'] ?? null,
                            'opis' => $row['opis_aktivnosti'] ?? null,
                        ];
                    }
                    continue;
                }
                foreach ($rows as $row) {
                    $items[] = [
                        'sifra' => $row->sifra,
                        'pozicija_predmera' => $row->pozicija_predmera,
                        'opis' => $row->opis_aktivnosti,
                    ];
                }
            }
        }

        if (Schema::hasTable('ugovor_gk_kolicinas')) {
            $gk = UgovorGkKolicina::query()
                ->where('project_id', $project->id)
                ->get(['sifra', 'opis']);
            foreach ($gk as $row) {
                $items[] = [
                    'sifra' => $row->sifra,
                    'pozicija_predmera' => $row->sifra,
                    'opis' => $row->opis,
                ];
            }
        }

        return $items;
    }

    private function isPredmerStavka(DinamikaIzvodjenja $din): bool
    {
        $opis = trim((string) ($din->opis_radova ?? ''));
        if ($opis !== '' && preg_match('/\b(UKUPNO|REKAPITULACIJA|SUMA)\b/ui', $opis)) {
            return false;
        }
        if ((float) ($din->kolicina ?? 0) > 0) {
            return true;
        }
        if (trim((string) ($din->sifra ?? '')) !== '') {
            return true;
        }
        if (trim((string) ($din->pozicija_predmera ?? '')) !== '') {
            return true;
        }

        return trim((string) ($din->predmer_source_sheet ?? '')) !== '';
    }

    private function grupaLabel(DinamikaIzvodjenja $din): string
    {
        $g = $din->grupaRadova;
        if ($g) {
            return trim(($g->sifra ? $g->sifra.' ' : '').($g->naziv ?? '')) ?: 'Grupa #'.$g->id;
        }

        return 'Bez grupe radova';
    }

    private function sheetLabel(DinamikaIzvodjenja $din): string
    {
        $sheet = trim((string) ($din->predmer_source_sheet ?? ''));

        return $sheet !== '' ? $sheet : 'Bez lista (sheet)';
    }

    /**
     * @param  array<string, array{ugovoreno: float, nije: float, nije_count: int}>  $buckets
     */
    private function addBucket(array &$buckets, string $label, float $qty, bool $linked): void
    {
        if (! isset($buckets[$label])) {
            $buckets[$label] = ['ugovoreno' => 0.0, 'nije' => 0.0, 'nije_count' => 0];
        }
        if ($linked) {
            $buckets[$label]['ugovoreno'] += $qty;
        } else {
            $buckets[$label]['nije'] += $qty;
            $buckets[$label]['nije_count']++;
        }
    }

    /**
     * @param  array<string, array{ugovoreno: float, nije: float, nije_count: int}>  $buckets
     * @return array{labels: list<string>, ugovoreno: list<float>, nije: list<float>, nije_count: list<int>}
     */
    private function chartSeries(array $buckets): array
    {
        uasort($buckets, static function ($a, $b) {
            return ($b['nije'] <=> $a['nije']) ?: ($b['ugovoreno'] <=> $a['ugovoreno']);
        });

        $labels = [];
        $ugovoreno = [];
        $nije = [];
        $nijeCount = [];
        foreach ($buckets as $label => $row) {
            $labels[] = $label;
            $ugovoreno[] = round((float) $row['ugovoreno'], 3);
            $nije[] = round((float) $row['nije'], 3);
            $nijeCount[] = (int) $row['nije_count'];
        }

        return [
            'labels' => $labels,
            'ugovoreno' => $ugovoreno,
            'nije' => $nije,
            'nije_count' => $nijeCount,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $index
     */
    private function uniqueOfferCount(array $index): int
    {
        $seen = [];
        foreach ($index as $item) {
            $seen[md5(json_encode($item) ?: '')] = true;
        }

        return count($seen);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyResult(): array
    {
        $series = ['labels' => [], 'ugovoreno' => [], 'nije' => [], 'nije_count' => []];

        return [
            'has_data' => false,
            'verzija_br' => 0,
            'offer_rows' => 0,
            'dinamika_rows' => 0,
            'ugovoreno_qty' => 0.0,
            'nije_qty' => 0.0,
            'total_qty' => 0.0,
            'ugovoreno_count' => 0,
            'nije_count' => 0,
            'total_count' => 0,
            'nije_pct_qty' => 0.0,
            'nije_pct_count' => 0.0,
            'by_grupa' => $series,
            'by_sheet' => $series,
            'nije_rows' => [],
        ];
    }
}
