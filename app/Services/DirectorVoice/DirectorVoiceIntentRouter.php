<?php

namespace App\Services\DirectorVoice;

class DirectorVoiceIntentRouter
{
    /**
     * @return array{type: string, index: int|null}
     */
    public function classify(string $message): array
    {
        $q = $this->normalize($message);

        if ($this->isReadRequest($q)) {
            return [
                'type' => 'read_offer',
                'index' => $this->resolveIndex($q),
            ];
        }

        if ($this->isMaterialListRequest($q)) {
            return ['type' => 'list_materijal', 'index' => null];
        }

        return ['type' => 'help', 'index' => null];
    }

    public function normalize(string $message): string
    {
        $q = mb_strtolower(trim($message));
        $q = strtr($q, [
            'obradjene' => 'obrađene',
            'obradjenu' => 'obrađenu',
            'obradjena' => 'obrađena',
            'obradjenih' => 'obrađenih',
            'matrijal' => 'materijal',
            'matrijale' => 'materijale',
            'matrijali' => 'materijali',
            'procitaj' => 'pročitaj',
            'procita' => 'pročita',
            'procitajte' => 'pročitajte',
        ]);

        return preg_replace('/\s+/u', ' ', $q) ?? $q;
    }

    private function isReadRequest(string $q): bool
    {
        return (bool) preg_match('/\b(pročitaj|pročita|čitaj|iscitaj|iščitaj|iscitajte)\b/u', $q);
    }

    private function isMaterialListRequest(string $q): bool
    {
        $mentionsOffers = (bool) preg_match('/\b(ponud|upit)\w*/u', $q);
        $mentionsMaterial = (bool) preg_match('/\b(materijal)\w*/u', $q);
        $mentionsList = (bool) preg_match('/\b(daj|izlistaj|lista|sve|pokaži|pokazi|prikaži|prikazi|nabroj|kaži|kazi)\b/u', $q)
            || (bool) preg_match('/\bobrađen/u', $q);

        return $mentionsOffers && $mentionsMaterial && $mentionsList;
    }

    private function resolveIndex(string $q): int
    {
        if (preg_match('/\b(prvu|prva|prvi|prvo|jednu|jedna|jedan)\b/u', $q)) {
            return 1;
        }
        if (preg_match('/\b(drugu|druga|drugi|drugo)\b/u', $q)) {
            return 2;
        }
        if (preg_match('/\b(treću|trecu|treća|treca|treći|treci|treće|trece)\b/u', $q)) {
            return 3;
        }
        if (preg_match('/\b(četvrtu|cetvrtu|četvrta|cetvrta|četvrti|cetvrti)\b/u', $q)) {
            return 4;
        }
        if (preg_match('/\b(petu|peta|peti)\b/u', $q)) {
            return 5;
        }
        if (preg_match('/\b(?:ponud\w*|broj)\s*(\d{1,2})\b/u', $q, $m)) {
            return max(1, (int) $m[1]);
        }
        if (preg_match('/\b(\d{1,2})\b/u', $q, $m)) {
            return max(1, (int) $m[1]);
        }

        return 1;
    }
}
