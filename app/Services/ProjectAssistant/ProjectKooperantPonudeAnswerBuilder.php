<?php

namespace App\Services\ProjectAssistant;

class ProjectKooperantPonudeAnswerBuilder
{
    public function __construct(
        private readonly OdobrenePonudeSearchService $searchService,
    ) {}

    public function build(string $question): string
    {
        $result = $this->searchService->search($question);

        if (! empty($result['upozorenje']) && ($result['ukupno'] ?? 0) === 0) {
            return (string) $result['upozorenje'];
        }

        $kategorija = $result['kategorija'] ?? [];
        $labels = $kategorija['labels'] ?? [];
        $keywords = $kategorija['keywords'] ?? [];
        $catLabel = $labels !== []
            ? implode(', ', array_slice($labels, 0, 4))
            : implode(', ', $keywords);

        $lines = [
            'Odobrene ponude kooperanata za kategoriju „'.$catLabel.'” ('.($result['ukupno'] ?? 0).' u evidenciji, svi projekti):',
            '',
        ];

        foreach ($result['po_projektu'] ?? [] as $grupa) {
            $lines[] = 'Projekat: '.($grupa['project_name'] ?? '—');
            foreach (array_slice($grupa['ponude'] ?? [], 0, 8) as $p) {
                $vrednost = $p['vrednost'] !== null
                    ? number_format($p['vrednost'], 2, ',', '.').' '.($p['valuta'] ?? '')
                    : '—';
                $lines[] = '- '.($p['datum'] ?? '').' — '.($p['kooperant'] ?? '').' — '.$vrednost
                    .' — '.($p['kategorija'] ?? '');
            }
            $lines[] = '';
        }

        $naj = $result['najpovoljnije_po_valuti'] ?? [];
        if ($naj !== []) {
            $lines[] = 'Najpovolnije po valuti (odobrene ponude):';
            foreach ($naj as $p) {
                $vrednost = number_format((float) $p['vrednost'], 2, ',', '.').' '.($p['valuta'] ?? '');
                $lines[] = '- '.($p['valuta'] ?: 'N/A').': '.($p['kooperant'] ?? '')
                    .' ('.($p['project_name'] ?? '').', '.($p['datum'] ?? '').') — '.$vrednost;
            }
        }

        return trim(implode("\n", $lines));
    }

    /**
     * Kratka preporuka (top N) za sekciju u odgovoru o problemima.
     */
    public function buildRecommendationSnippet(string $question, int $limit = 3): string
    {
        $result = $this->searchService->search($question);
        if (($result['ukupno'] ?? 0) === 0) {
            return '';
        }

        $naj = array_slice($result['najpovoljnije_po_valuti'] ?? [], 0, $limit);
        if ($naj === []) {
            $flat = [];
            foreach ($result['po_projektu'] ?? [] as $g) {
                foreach ($g['ponude'] ?? [] as $p) {
                    $flat[] = $p;
                }
            }
            $naj = array_slice($flat, 0, $limit);
        }

        $lines = ['', '**Preporuka kooperanata** (odobrene ponude, istorija saradnje):'];
        foreach ($naj as $p) {
            $vrednost = $p['vrednost'] !== null
                ? number_format($p['vrednost'], 2, ',', '.').' '.($p['valuta'] ?? '')
                : '—';
            $lines[] = '- '.($p['kooperant'] ?? '').' — '.($p['project_name'] ?? '').' ('.($p['datum'] ?? '').') — '.$vrednost;
        }

        return implode("\n", $lines);
    }
}
