<?php

namespace App\Services\AI\Weather;

class WeatherLocationParser
{
    /** @var list<string> */
    private const SERBIAN_CITIES = [
        'beograd',
        'novi sad',
        'niš',
        'nis',
        'kragujevac',
        'subotica',
        'zrenjanin',
        'pančevo',
        'pancevo',
        'čačak',
        'cacak',
        'kraljevo',
        'novi pazar',
        'smederevo',
        'leskovac',
        'užice',
        'uzice',
        'valjevo',
        'vranje',
        'šabac',
        'sabac',
        'sombor',
        'požarevac',
        'pozarevac',
        'pirot',
        'zaječar',
        'zajecar',
        'kikinda',
        'prokuplje',
        'inđija',
        'indjija',
    ];

    public function extractFromQuestion(string $question): ?string
    {
        $question = trim($question);
        if ($question === '') {
            return null;
        }

        if (preg_match('/(?:koja|kakva)\s+je\s+prognoz\w*\s+za\s+([^\?,\.!\n]+?)(?:\s+za\s+naredn|\?|$|,|\.)/iu', $question, $m)) {
            $place = $this->normalizePlace((string) ($m[1] ?? ''));

            return $place !== '' ? $place.', Srbija' : null;
        }

        if (preg_match('/(?:prognoz\w*|vremenska\s+prognoza|vreme)\s+(?:za|u)\s+([^\?,\.!\n]+?)(?:\s+za\s+naredn|\?|$|,|\.)/iu', $question, $m)) {
            $place = $this->normalizePlace((string) ($m[1] ?? ''));

            return $place !== '' ? $place.', Srbija' : null;
        }

        if (preg_match('/\bza\s+([a-zčćžšđ\-]+(?:\s+[a-zčćžšđ\-]+)?)\s+za\s+naredn/iu', $question, $m)) {
            $place = $this->normalizePlace((string) ($m[1] ?? ''));

            return $place !== '' ? $place.', Srbija' : null;
        }

        $q = mb_strtolower($question);
        foreach (self::SERBIAN_CITIES as $city) {
            if (preg_match('/\b'.preg_quote($city, '/').'\b/u', $q)) {
                return $this->normalizePlace($city).', Srbija';
            }
        }

        return null;
    }

    private function normalizePlace(string $place): string
    {
        $place = trim(preg_replace('/\s+/u', ' ', $place) ?? $place);
        $place = trim($place, " \t\n\r\0\x0B,");

        if ($place === '') {
            return '';
        }

        return mb_convert_case($place, MB_CASE_TITLE, 'UTF-8');
    }
}
