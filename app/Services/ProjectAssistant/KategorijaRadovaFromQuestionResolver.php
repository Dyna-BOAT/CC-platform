<?php

namespace App\Services\ProjectAssistant;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Illuminate\Support\Facades\Schema;

class KategorijaRadovaFromQuestionResolver
{
    /**
     * @return array{
     *     keywords: list<string>,
     *     labels: list<string>,
     *     grupa_ids: list<int>,
     *     vrsta_ids: list<int>,
     *     pozicija_ids: list<int>
     * }
     */
    public function resolve(string $question): array
    {
        $keywords = $this->extractKeywords($question);
        $labels = [];

        $grupaIds = [];
        $vrstaIds = [];
        $pozicijaIds = [];

        if ($keywords !== [] && Schema::hasTable('grupa_radovas')) {
            foreach ($keywords as $kw) {
                $like = '%'.$kw.'%';
                $grupe = GrupaRadova::query()
                    ->where(function ($q) use ($like) {
                        $q->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like);
                    })
                    ->limit(5)
                    ->get(['id', 'naziv', 'sifra']);
                foreach ($grupe as $g) {
                    $grupaIds[] = (int) $g->id;
                    $labels[] = trim(($g->sifra ?? '').' '.$g->naziv);
                }
            }
        }

        if ($keywords !== [] && Schema::hasTable('vrsta_radovas')) {
            foreach ($keywords as $kw) {
                $like = '%'.$kw.'%';
                $vrste = VrstaRadova::query()
                    ->where(function ($q) use ($like) {
                        $q->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like);
                    })
                    ->limit(5)
                    ->get(['id', 'naziv', 'sifra']);
                foreach ($vrste as $v) {
                    $vrstaIds[] = (int) $v->id;
                    $labels[] = trim(($v->sifra ?? '').' '.$v->naziv);
                }
            }
        }

        if ($keywords !== [] && Schema::hasTable('pozicija_radovas')) {
            foreach ($keywords as $kw) {
                $like = '%'.$kw.'%';
                $poz = PozicijaRadova::query()
                    ->where(function ($q) use ($like) {
                        $q->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like);
                    })
                    ->limit(5)
                    ->get(['id', 'naziv', 'sifra']);
                foreach ($poz as $p) {
                    $pozicijaIds[] = (int) $p->id;
                    $labels[] = trim(($p->sifra ?? '').' '.$p->naziv);
                }
            }
        }

        return [
            'keywords' => $keywords,
            'labels' => array_values(array_unique(array_filter($labels))),
            'grupa_ids' => array_values(array_unique($grupaIds)),
            'vrsta_ids' => array_values(array_unique($vrstaIds)),
            'pozicija_ids' => array_values(array_unique($pozicijaIds)),
        ];
    }

    /**
     * @return list<string>
     */
    public function extractKeywords(string $question): array
    {
        $q = mb_strtolower(trim($question));
        $stop = [
            'koji', 'koja', 'koje', 'kako', 'imamo', 'li', 'da', 'je', 'na', 'projektu', 'gradilištu', 'gradilistu',
            'šta', 'sta', 'su', 'nam', 'najpovoljniji', 'najpovoljnije', 'kooperant', 'kooperanti', 'ponuda', 'ponude',
            'odobrene', 'odobren', 'preporuč', 'preporuc', 'sa', 'kim', 'smo', 'sarađivali', 'saradjivali', 'koga',
            'angažovali', 'angazovali', 'problem', 'problemi', 'radovi', 'radova', 'rad', 'za', 'u', 'evidenciji',
        ];
        $words = preg_split('/\s+/u', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $q) ?? '') ?: [];
        $words = array_values(array_filter($words, fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, $stop, true)));

        return array_slice(array_unique($words), 0, 8);
    }
}
