<?php

namespace App\Services\DirectorVoice;

class DirectorVoiceIntentRouter
{
    public function __construct(
        private readonly DirectorVoiceFilterParser $filters = new DirectorVoiceFilterParser(),
    ) {}

    /**
     * @return array{
     *   type: string,
     *   index: int|null,
     *   filters: array<string, mixed>,
     *   refine: bool,
     *   refresh?: bool,
     *   decision: string|null,
     *   comment: string|null
     * }
     */
    public function classify(string $message): array
    {
        $q = $this->normalize($message);
        $parsed = $this->filters->parse($q);
        $base = [
            'index' => null,
            'filters' => $parsed,
            'refine' => false,
            'decision' => null,
            'comment' => null,
        ];

        if ($this->isPriceQuestion($q)) {
            return array_merge($base, [
                'type' => 'ask_offer_price',
                'index' => $this->resolveIndex($q),
            ]);
        }

        if ($this->isPartnerQuestion($q)) {
            return array_merge($base, [
                'type' => 'ask_offer_partner',
                'index' => $this->resolveIndex($q),
            ]);
        }

        if ($this->isCategoryQuestion($q)) {
            return array_merge($base, [
                'type' => 'ask_offer_category',
                'index' => $this->resolveIndex($q),
            ]);
        }

        if ($this->isReadRequest($q)) {
            $index = $this->resolveIndex($q);
            if ($this->isLatest($q)) {
                $parsed['sort'] = 'desc';
                if (($parsed['status'] ?? null) === null || $parsed['status'] === '') {
                    $parsed['status'] = 'pristigle';
                }

                return array_merge($base, [
                    'type' => 'read_offer',
                    'index' => 1,
                    'filters' => $parsed,
                    'refresh' => true,
                ]);
            }
            if ($this->isSystematicRead($q, $index, $parsed)) {
                $explicit = in_array($parsed['status'] ?? null, ['odobrene', 'odbijene', 'obradjene'], true);
                if (! $explicit) {
                    $parsed['status'] = 'neobradjene';
                }

                return array_merge($base, [
                    'type' => 'review_offers',
                    'filters' => $parsed,
                ]);
            }

            return array_merge($base, [
                'type' => 'read_offer',
                'index' => $index ?: 1,
                'refresh' => $this->filters->hasAnyFilter($parsed),
            ]);
        }

        if ($this->isGuideRequest($q)) {
            return array_merge($base, ['type' => 'start_approval']);
        }

        $decision = $this->parseDecision($q);
        if ($decision !== null) {
            return array_merge($base, [
                'type' => 'decide_offer',
                'index' => $this->resolveIndex($q),
                'decision' => $decision['action'],
                'comment' => $decision['comment'],
            ]);
        }

        if ($this->isNext($q)) {
            return array_merge($base, ['type' => 'next_offer']);
        }
        if ($this->isPrevious($q)) {
            return array_merge($base, ['type' => 'previous_offer']);
        }

        if ($this->filters->isReset($q)) {
            return array_merge($base, ['type' => 'reset_filters']);
        }

        if ($this->isCommentOnly($q)) {
            return array_merge($base, ['type' => 'offer_comment', 'comment' => $this->extractStandaloneComment($q)]);
        }

        if ($this->filters->isSearch($q) || $this->filters->hasAnyFilter($parsed)) {
            $fresh = (bool) preg_match('/\b(daj|izlistaj|lista|pretraži|pretrazi|nađi|nadji|pronađi|pronadji|pokaži|pokazi|prikaži|prikazi|nabroj)\b/u', $q);

            return array_merge($base, [
                'type' => 'search_offers',
                'refine' => $this->filters->isRefine($q) && ! $fresh,
            ]);
        }

        return array_merge($base, ['type' => 'help']);
    }

    public function normalize(string $message): string
    {
        $q = mb_strtolower(trim($message));
        $q = strtr($q, [
            'obradjene' => 'obrađene',
            'obradjenu' => 'obrađenu',
            'obradjena' => 'obrađena',
            'obradjenih' => 'obrađenih',
            'pristigla' => 'pristigle',
            'pristiglih' => 'pristigle',
            'pristiglo' => 'pristigle',
            'matrijal' => 'materijal',
            'matrijale' => 'materijale',
            'matrijali' => 'materijali',
            'procitaj' => 'pročitaj',
            'procita' => 'pročita',
            'procitajte' => 'pročitajte',
            'poslednju' => 'poslednju',
            'zadnju' => 'zadnju',
            'otvori' => 'otvori',
            'pretrazi' => 'pretraži',
            'nadji' => 'nađi',
            'pronadji' => 'pronađi',
            'prihvacen' => 'prihvaćen',
            'odustajem' => 'odustajem',
        ]);

        return preg_replace('/\s+/u', ' ', $q) ?? $q;
    }

    private function isPriceQuestion(string $q): bool
    {
        if (preg_match('/\b(odobri|odbij|odustani|odustajem)\b/u', $q)) {
            return false;
        }

        if (preg_match('/\b(koja|kakva|kolika|koliki)\s+(je\s+)?(cena|cijena|vrednost|vrijednost|iznos)\b/u', $q)) {
            return true;
        }
        if (preg_match('/\b(cena|cijena|vrednost|vrijednost|iznos)\s+(ponude|ove\s+ponude|te\s+ponude)?\b/u', $q)
            && preg_match('/\b(reci|recite|kaži|kazi|pročitaj|procitaj|koja|kakva|kolik|ponovi)\b/u', $q)
        ) {
            return true;
        }
        if (preg_match('/\b(koliko\s+košta|koliko\s+kosta|koliko\s+je\s+(ponuda|to|iznos|cena))\b/u', $q)) {
            return true;
        }
        if (preg_match('/\b(u\s+čemu|u\s+cemu|koja\s+valuta|valuta\s+ponude|dinar\w*\s+ili\s+evr\w*|evr\w*\s+ili\s+dinar\w*)\b/u', $q)) {
            return true;
        }
        if (preg_match('/\b(pročitaj|procitaj|reci|kaži)\s+(mi\s+)?(cenu|cijena|vrednost|iznos|valutu)\b/u', $q)) {
            return true;
        }

        return false;
    }

    private function isPartnerQuestion(string $q): bool
    {
        if (preg_match('/\b(odobri|odbij|odustani|odustajem|daj|izlistaj|pretraži|pretrazi|lista)\b/u', $q)) {
            return false;
        }

        if (preg_match('/\b(ko\s+je|koji\s+je)\s+(ponuđač|ponudjac|partner|dobavljač|dobavljac|firma)\b/u', $q)) {
            return true;
        }
        if (preg_match('/\b(od\s+koga|čija\s+je|cija\s+je)\s+(je\s+)?(ova\s+)?ponud/u', $q)) {
            return true;
        }
        if (preg_match('/\b(reci|kaži|kazi|pročitaj|procitaj|ponovi)\s+(mi\s+)?(ko\s+je\s+)?(ponuđač|ponudjac|ponuđača|ponudjaca|partner|partnera|dobavljač|dobavljac|dobavljača)\b/u', $q)) {
            return true;
        }
        if (preg_match('/\b(ime|naziv)\s+(ponuđača|ponudjaca|partnera|dobavljača|dobavljaca|firme)\b/u', $q)) {
            return true;
        }

        return false;
    }

    private function isCategoryQuestion(string $q): bool
    {
        if (preg_match('/\b(odobri|odbij|odustani|odustajem|daj|izlistaj|pretraži|pretrazi|lista)\b/u', $q)) {
            return false;
        }

        if (preg_match('/\b(koja|kakva)\s+(je\s+)?(kategorija|grupa|vrsta)\b/u', $q)) {
            return true;
        }
        if (preg_match('/\b(kategorija|grupa|vrsta)\s+(ponude|ove\s+ponude|te\s+ponude)?\b/u', $q)
            && preg_match('/\b(reci|kaži|kazi|pročitaj|procitaj|ponovi|koja|kakva)\b/u', $q)
        ) {
            return true;
        }
        if (preg_match('/\b(pročitaj|procitaj|reci|kaži|kazi|ponovi)\s+(mi\s+)?(kategoriju|grupu|vrstu)\b/u', $q)) {
            return true;
        }

        return false;
    }

    private function isReadRequest(string $q): bool
    {
        // „pročitaj cenu/kategoriju/ponuđača” ide na pitanja o ponudi, ne na ceo PDF
        if ($this->isPriceQuestion($q) || $this->isPartnerQuestion($q) || $this->isCategoryQuestion($q)) {
            return false;
        }

        return (bool) preg_match('/\b(pročitaj|pročita|čitaj|iscitaj|iščitaj|iscitajte|otvori|otvoriti|otvorite)\b/u', $q);
    }

    private function isLatest(string $q): bool
    {
        return (bool) preg_match('/\b(poslednj|posljednj|zadnj|najnovij)\w*/u', $q);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function isSystematicRead(string $q, ?int $index, array $filters): bool
    {
        if ($index !== null || $this->isLatest($q)) {
            return false;
        }

        $plural = (bool) preg_match('/\bponude\b/u', $q);
        $all = (bool) preg_match('/\bsve\b/u', $q) && (bool) preg_match('/\bponud/u', $q);
        $hasScope = ($filters['projekat'] ?? '') !== ''
            || ($filters['partner'] ?? '') !== ''
            || ($filters['kategorija'] ?? '') !== '';

        return $plural || $all || $hasScope;
    }

    private function isGuideRequest(string $q): bool
    {
        return (bool) preg_match('/\b(vodi me|kreni sa odob|idemo kroz odob|proces odobren|odobrenje ponud)\w*/u', $q);
    }

    private function isNext(string $q): bool
    {
        return (bool) preg_match('/\b(sledeć|sledecu|sledeca|naredn|dalje|idi dalje|preskoči|preskoci)\w*/u', $q);
    }

    private function isPrevious(string $q): bool
    {
        return (bool) preg_match('/\b(prethodn|nazad|prethodnu)\w*/u', $q);
    }

    /**
     * @return array{action: string, comment: string|null}|null
     */
    private function parseDecision(string $q): ?array
    {
        if (preg_match('/\b(daj|izlistaj|lista|pretraži|pokaži|prikaži)\b/u', $q)) {
            return null;
        }

        $action = null;
        if (preg_match('/\b(odustani|odustajem|odustajemo|odustali|odustaje)\b/u', $q)) {
            $action = 'withdraw';
        } elseif (preg_match('/\b(odbij|odbijam|odbijte|ne prihvat)\w*/u', $q)) {
            $action = 'reject';
        } elseif (preg_match('/\b(odobri|odobravam|odobrite|prihvati ov|označi odobren|oznaci odobren|saglasan sam)\w*/u', $q)) {
            $action = 'approve';
        }

        if ($action === null) {
            return null;
        }

        $comment = null;
        if (preg_match('/\b(?:komentar|razlog|jer|:)\s+(.+)$/u', $q, $m)) {
            $comment = trim($m[1]);
        } elseif (preg_match('/\b(?:odobri|odobravam|odbij|odbijam|odustani|odustajem)\w*\s+(.+)$/u', $q, $m)) {
            $rest = trim($m[1]);
            $rest = preg_replace('/\b(ovu|ovu ponudu|ponudu|prvu|drugu|treću|trecu)\b/u', '', $rest) ?? $rest;
            $rest = trim($rest);
            if ($rest !== '' && ! preg_match('/^(ponudu|ovu)$/u', $rest)) {
                $comment = $rest;
            }
        }

        return ['action' => $action, 'comment' => $comment !== '' ? $comment : null];
    }

    private function isCommentOnly(string $q): bool
    {
        return (bool) preg_match('/\b(komentar|razlog)\b/u', $q);
    }

    private function extractStandaloneComment(string $q): ?string
    {
        if (preg_match('/\b(?:komentar|razlog)\s*:?\s*(.+)$/u', $q, $m)) {
            return trim($m[1]) ?: null;
        }

        return trim($q) ?: null;
    }

    private function resolveIndex(string $q): ?int
    {
        if (preg_match('/\b(ovu|ovu ponudu)\b/u', $q) && ! preg_match('/\b(prvu|drugu|treću|trecu|četvrtu|cetvrtu|petu)\b/u', $q)) {
            return null;
        }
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

        return null;
    }
}
