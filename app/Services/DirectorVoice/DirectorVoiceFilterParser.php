<?php

namespace App\Services\DirectorVoice;

use Illuminate\Support\Carbon;

class DirectorVoiceFilterParser
{
    /**
     * @return array{
     *   tip: string|null,
     *   status: string|null,
     *   partner: string|null,
     *   projekat: string|null,
     *   kategorija: string|null,
     *   date_from: string|null,
     *   date_to: string|null,
     *   sort: string|null,
     *   processed_only: bool|null
     * }
     */
    public function parse(string $normalized): array
    {
        $filters = [
            'tip' => $this->parseTip($normalized),
            'status' => $this->parseStatus($normalized),
            'partner' => $this->parsePartner($normalized),
            'projekat' => $this->parseProjekat($normalized),
            'kategorija' => $this->parseKategorija($normalized),
            'date_from' => null,
            'date_to' => null,
            'sort' => $this->parseSort($normalized),
            'processed_only' => null,
        ];

        [$from, $to] = $this->parseDates($normalized);
        $filters['date_from'] = $from;
        $filters['date_to'] = $to;

        if ($filters['status'] === 'obradjene') {
            $filters['processed_only'] = true;
        } elseif ($filters['status'] === 'pristigle' || $filters['status'] === 'neobradjene') {
            $filters['processed_only'] = false;
        } elseif (preg_match('/\b(sve|bez filtera)\b/u', $normalized) && $filters['status'] === null) {
            $filters['processed_only'] = false;
        }

        return $filters;
    }

    public function isReset(string $q): bool
    {
        return (bool) preg_match('/\b(poništi|ponisti|resetuj|obriši|obrisi)\b.*\bfilter/u', $q)
            || (bool) preg_match('/\b(bez filtera|poništi pretragu|ponisti pretragu)\b/u', $q);
    }

    public function isRefine(string $q): bool
    {
        return (bool) preg_match('/\b(samo|filtriraj|filter|ostavi|dodaj filter|suži|suzi)\b/u', $q);
    }

    public function isSearch(string $q): bool
    {
        $mentionsOffers = (bool) preg_match('/\b(ponud|upit|pretrag)\w*/u', $q);
        $mentionsAction = (bool) preg_match('/\b(daj|izlistaj|lista|sve|otvori|otvoriti|pokaži|pokazi|prikaži|prikazi|nabroj|kaži|kazi|nađi|nadji|pronađi|pronadji|pretraži|pretrazi|filtriraj|filter|samo)\b/u', $q)
            || (bool) preg_match('/\b(pristigl|stigla|stigle|dospel|neobrađen|neobradjen|obrađen|odobren|odbijen|materijal|partner|projekat|projektu)\w*/u', $q);

        return $mentionsOffers && $mentionsAction;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function hasAnyFilter(array $filters): bool
    {
        foreach (['tip', 'status', 'partner', 'projekat', 'kategorija', 'date_from', 'date_to', 'sort'] as $key) {
            if (($filters[$key] ?? null) !== null && $filters[$key] !== '') {
                return true;
            }
        }

        return isset($filters['processed_only']) && $filters['processed_only'] !== null;
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    public function merge(array $current, array $incoming): array
    {
        $merged = $current;
        foreach ($incoming as $key => $value) {
            if ($value !== null && $value !== '') {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function describe(array $filters): string
    {
        $parts = [];
        if (($filters['tip'] ?? null) === 'materijal') {
            $parts[] = 'materijal';
        } elseif (($filters['tip'] ?? null) === 'radimaterijal') {
            $parts[] = 'rad i materijal';
        } elseif (($filters['tip'] ?? null) === 'rad') {
            $parts[] = 'rad';
        }
        if (($filters['status'] ?? null) === 'neobradjene') {
            $parts[] = 'neobrađene';
        } elseif (($filters['status'] ?? null) === 'pristigle') {
            $parts[] = 'pristigle';
        } elseif (($filters['status'] ?? null) === 'obradjene') {
            $parts[] = 'obrađene';
        } elseif (($filters['status'] ?? null) === 'odobrene') {
            $parts[] = 'odobrene';
        } elseif (($filters['status'] ?? null) === 'odbijene') {
            $parts[] = 'odbijene';
        }
        if (! empty($filters['partner'])) {
            $parts[] = 'partner '.$filters['partner'];
        }
        if (! empty($filters['projekat'])) {
            $parts[] = 'projekat '.$filters['projekat'];
        }
        if (! empty($filters['kategorija'])) {
            $parts[] = 'kategorija '.$filters['kategorija'];
        }
        if (! empty($filters['date_from']) || ! empty($filters['date_to'])) {
            $parts[] = 'datum '
                .($filters['date_from'] ?? '…')
                .' do '
                .($filters['date_to'] ?? '…');
        }
        if (($filters['sort'] ?? null) === 'asc') {
            $parts[] = 'od najstarijeg';
        } elseif (($filters['sort'] ?? null) === 'desc') {
            $parts[] = 'od najnovijeg';
        }

        return $parts !== [] ? implode(', ', $parts) : 'bez filtera';
    }

    private function parseTip(string $q): ?string
    {
        if (preg_match('/\b(rad\s+i\s+materijal|radimaterijal)\b/u', $q)) {
            return 'radimaterijal';
        }
        if (preg_match('/\bsamo\s+materijal/u', $q)) {
            return 'materijal';
        }
        if (preg_match('/\b(materijal)\w*/u', $q)) {
            return 'materijal';
        }
        if (preg_match('/\b(samo\s+rad|samo\s+radov)/u', $q) || preg_match('/\bza\s+radove\b/u', $q)) {
            return 'rad';
        }

        return null;
    }

    private function parseStatus(string $q): ?string
    {
        if (preg_match('/\b(odbijen)\w*/u', $q)) {
            return 'odbijene';
        }
        if (preg_match('/\b(odobren|prihvaćen|prihvacen|finaln)\w*/u', $q)) {
            return 'odobrene';
        }
        if (preg_match('/\b(neobrađen|neobradjen|nije\s+obrađen|nije\s+obradjen|bez\s+obrade)\w*/u', $q)) {
            return 'neobradjene';
        }
        if (preg_match('/\b(pristigl|stigla|stigle|dospel)\w*/u', $q)) {
            return 'pristigle';
        }
        if (preg_match('/\b(obrađen)\w*/u', $q)) {
            return 'obradjene';
        }

        return null;
    }

    private function parseSort(string $q): ?string
    {
        if (preg_match('/\b(najstarij|od starog|rastuć|rastuc)\w*/u', $q)) {
            return 'asc';
        }
        if (preg_match('/\b(najnovij|poslednj|posljednj|zadnj|od novog|opadajuć|opadajuc)\w*/u', $q)) {
            return 'desc';
        }

        return null;
    }

    private function parsePartner(string $q): ?string
    {
        if (preg_match('/\b(?:od|kod)\s+(?:firme|partnera|ponuđača|ponudjaca|dobavljača|dobavljaca|kompanije)\s+(.+)$/u', $q, $m)) {
            return $this->clipName($m[1]);
        }
        if (preg_match('/\b(?:partner(?:a|u)?|ponuđač(?:a)?|ponudjac(?:a)?|dobavljač(?:a)?|dobavljac(?:a)?|firma)\s+(.+)$/u', $q, $m)) {
            return $this->clipName($m[1]);
        }

        return null;
    }

    private function parseProjekat(string $q): ?string
    {
        if (preg_match('/\b(?:projekat|projektu|projekta)\s+(.+)$/u', $q, $m)) {
            return $this->clipName($m[1]);
        }

        return null;
    }

    private function parseKategorija(string $q): ?string
    {
        if (preg_match('/\b(?:grupa|kategorija|vrsta)\s+(?:radova\s+)?(.+)$/u', $q, $m)) {
            $name = $this->clipName($m[1]);

            return $this->isGenericCategory($name) ? null : $name;
        }
        if (preg_match('/\bza\s+((?!materijal|radove|rad\b|projekat|partner|ponud)[\p{L}]{3,}(?:\s+[\p{L}]{3,})?)/u', $q, $m)) {
            $name = $this->clipName($m[1]);

            return $this->isGenericCategory($name) ? null : $name;
        }

        return null;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function parseDates(string $q): array
    {
        if (preg_match('/\bod\s+najstarij|\bod\s+najnovij/u', $q) && ! preg_match('/\d/u', $q)) {
            return [null, null];
        }

        if (preg_match('/\bove godine\b/u', $q)) {
            return [Carbon::now()->startOfYear()->toDateString(), Carbon::now()->toDateString()];
        }
        if (preg_match('/\bovog meseca\b/u', $q)) {
            return [Carbon::now()->startOfMonth()->toDateString(), Carbon::now()->toDateString()];
        }
        if (preg_match('/\bprošle godine\b|\bprosle godine\b/u', $q)) {
            $year = (int) Carbon::now()->year - 1;

            return [$year.'-01-01', $year.'-12-31'];
        }

        if (preg_match('/\bod\s+(\d{1,2})[.\-\/](\d{1,2})(?:[.\-\/](\d{2,4}))?\s+do\s+(\d{1,2})[.\-\/](\d{1,2})(?:[.\-\/](\d{2,4}))?/u', $q, $m)) {
            $yearTo = $this->normalizeYear($m[6] ?? null);
            $yearFrom = $this->normalizeYear($m[3] ?? null) ?? $yearTo;

            return [
                $this->isoDate((int) $m[1], (int) $m[2], $yearFrom),
                $this->isoDate((int) $m[4], (int) $m[5], $yearTo),
            ];
        }

        $months = $this->monthMap();
        $monthAlt = implode('|', array_keys($months));
        if (preg_match('/\bu\s+('.$monthAlt.')\w*(?:\s+(\d{4}))?/u', $q, $m)) {
            $month = $months[$this->monthKey($m[1])] ?? null;
            if ($month) {
                $year = isset($m[2]) ? (int) $m[2] : (int) Carbon::now()->year;
                $from = Carbon::create($year, $month, 1)->startOfMonth();

                return [$from->toDateString(), $from->copy()->endOfMonth()->toDateString()];
            }
        }
        if (preg_match('/\bod\s+(\d{1,2})\.?\s+('.$monthAlt.')\w*(?:\s+(\d{4}))?/u', $q, $m)) {
            $month = $months[$this->monthKey($m[2])] ?? null;
            if ($month) {
                $year = isset($m[3]) ? (int) $m[3] : (int) Carbon::now()->year;

                return [$this->isoDate((int) $m[1], $month, $year), null];
            }
        }

        return [null, null];
    }

    private function clipName(string $raw): ?string
    {
        $name = trim($raw);
        $name = preg_split('/\s+(?:od|do|za|na|ka|i\s+pročitaj|pa)\s+/u', $name)[0] ?? $name;
        $name = trim($name, " \t\"'.,");
        $name = preg_replace('/\b(najstarij\w*|najnovij\w*|poslednj\w*|posljednj\w*|zadnj\w*|datuma?|ponud\w*|materijal\w*|radov\w*|obrađen\w*|odobren\w*|pristigl\w*|stigla|stigle|dospel\w*|otvor\w*)\b/u', '', $name) ?? $name;
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);

        return mb_strlen($name) >= 2 ? $name : null;
    }

    private function isGenericCategory(?string $name): bool
    {
        if ($name === null) {
            return true;
        }

        return (bool) preg_match('/^(materijal\w*|radovi|radova|rad|ponude|partner|projekat)$/u', $name);
    }

    /**
     * @return array<string, int>
     */
    private function monthMap(): array
    {
        return [
            'januar' => 1, 'februar' => 2, 'mart' => 3, 'april' => 4, 'maj' => 5, 'jun' => 6,
            'jul' => 7, 'juli' => 7, 'avgust' => 8, 'septembar' => 9, 'oktobar' => 10,
            'novembar' => 11, 'decembar' => 12,
        ];
    }

    private function monthKey(string $word): string
    {
        $word = mb_strtolower($word);
        foreach (array_keys($this->monthMap()) as $month) {
            if (str_starts_with($word, $month)) {
                return $month;
            }
        }

        return $word;
    }

    private function normalizeYear(?string $year): ?int
    {
        if ($year === null || $year === '') {
            return (int) Carbon::now()->year;
        }
        $year = (int) $year;
        if ($year < 100) {
            $year += 2000;
        }

        return $year;
    }

    private function isoDate(int $day, int $month, ?int $year): ?string
    {
        $year ??= (int) Carbon::now()->year;
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
