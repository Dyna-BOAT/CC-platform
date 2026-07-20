<?php

namespace App\Services\AI\Weather;

use Carbon\Carbon;

class WeatherDirectAnswer
{
    /**
     * Pregled prognoze za narednih nekoliko dana — bez LLM-a.
     *
     * @param  array<string, mixed>  $payload
     */
    public function tryMultiDayAnswer(string $question, array $payload, string $locationLabel, int $days = 5): ?string
    {
        if (! $this->isMultiDayQuestion($question)) {
            return null;
        }

        $today = Carbon::now($this->timezone())->startOfDay();
        $lines = [
            'Prognoza za '.($locationLabel !== '' ? $locationLabel : 'lokaciju').' — MET Norway API:',
            '',
        ];

        for ($i = 0; $i < $days; $i++) {
            $day = $today->copy()->addDays($i);
            $stats = $this->buildDayStats($payload, $day);
            if ($stats === null) {
                continue;
            }

            $label = $i === 0 ? 'DANAS' : ($i === 1 ? 'SUTRA' : strtoupper($this->weekdayName($day)));
            $rain = $stats['precip_mm'] >= 0.1 ? 'kiša/pljuskovi (~'.$this->fmt($stats['precip_mm']).' mm)' : 'bez značajnijih padavina';
            $lines[] = sprintf(
                '- %s (%s): %s | T %s–%s°C | %s',
                $label,
                $day->format('d.m.Y'),
                $stats['symbol'] !== '' ? $stats['symbol'] : 'n/a',
                $this->fmt($stats['temp_min']),
                $this->fmt($stats['temp_max']),
                $rain
            );
        }

        if (count($lines) <= 2) {
            return null;
        }

        $lines[] = '';
        $lines[] = 'Izvor: MET Norway Locationforecast API (yr.no).';

        return implode("\n", $lines);
    }

    private function isMultiDayQuestion(string $question): bool
    {
        $q = mb_strtolower($question);

        if ($this->isPrecipitationQuestion($question) && $this->detectPeriod($question) !== null) {
            return false;
        }

        return (bool) preg_match(
            '/naredn\w*\s+dan|naredne\s+nedelj|narednih\s+dana|koja\s+je\s+prognoz|kakva\s+je\s+prognoz|kakvo\s+je\s+vreme|prognoz\w*\s+(za|u)\s+|vreme\s+(za|u)\s+|vremenska\s+prognoz/u',
            $q
        );
    }

    private function weekdayName(Carbon $day): string
    {
        $names = [
            1 => 'ponedeljak',
            2 => 'utorak',
            3 => 'sreda',
            4 => 'četvrtak',
            5 => 'petak',
            6 => 'subota',
            7 => 'nedelja',
        ];

        return $names[$day->isoWeekday()] ?? $day->format('l');
    }

    /**
     * Deterministički odgovor za pitanja o kiši/snegu danas/sutra — bez LLM-a.
     *
     * @param  array<string, mixed>  $payload
     */
    public function tryAnswer(string $question, array $payload, string $locationLabel): ?string
    {
        if (! $this->isPrecipitationQuestion($question)) {
            return null;
        }

        $day = $this->resolveTargetDay($question);
        if ($day === null) {
            return null;
        }

        $stats = $this->buildDayStats($payload, $day);
        if ($stats === null) {
            return null;
        }

        $periodLabel = $this->formatPeriodLabel($day);
        $dateLabel = $day->timezone($this->timezone())->format('d.m.Y');
        $location = $locationLabel !== '' ? $locationLabel : 'gradilište';

        if ($stats['precip_mm'] >= 0.1) {
            $hoursPart = $stats['rain_hours'] !== []
                ? ' (kiša/pljuskovi oko: '.implode(', ', array_slice($stats['rain_hours'], 0, 8)).')'
                : '';

            return sprintf(
                '%s (%s), lokacija %s: DA, očekuju se padavine — ukupno oko %s mm. %s Temperatura %s–%s°C. Izvor: MET Norway API.',
                $periodLabel,
                $dateLabel,
                $location,
                $this->fmt($stats['precip_mm']),
                $hoursPart,
                $this->fmt($stats['temp_min']),
                $this->fmt($stats['temp_max'])
            );
        }

        return sprintf(
            '%s (%s), lokacija %s: NE, značajnija kiša se ne očekuje (padavine ~%s mm). Temperatura %s–%s°C. Izvor: MET Norway API.',
            $periodLabel,
            $dateLabel,
            $location,
            $this->fmt($stats['precip_mm']),
            $this->fmt($stats['temp_min']),
            $this->fmt($stats['temp_max'])
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{precip_mm: float, temp_min: float, temp_max: float, rain_hours: list<string>, symbol: string}|null
     */
    public function buildDayStats(array $payload, Carbon $day): ?array
    {
        $timeseries = $payload['properties']['timeseries'] ?? [];
        if (! is_array($timeseries) || $timeseries === []) {
            return null;
        }

        $tz = $this->timezone();
        $target = $day->timezone($tz)->format('Y-m-d');
        $precip = 0.0;
        $rainHours = [];
        $temps = [];
        $symbol = '';

        foreach ($timeseries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $time = (string) ($entry['time'] ?? '');
            if ($time === '') {
                continue;
            }

            $at = Carbon::parse($time)->timezone($tz);
            if ($at->format('Y-m-d') !== $target) {
                continue;
            }

            $data = is_array($entry['data'] ?? null) ? $entry['data'] : [];
            $instant = is_array($data['instant'] ?? null) ? $data['instant'] : [];
            $details = is_array($instant['details'] ?? null) ? $instant['details'] : [];

            $temp = $this->num($details['air_temperature'] ?? null);
            if ($temp !== null) {
                $temps[] = $temp;
            }

            $p1 = $this->precipitationForPeriod($data, 'next_1_hours');
            if ($p1 !== null && $p1 > 0) {
                $precip += $p1;
                $rainHours[] = $at->format('H:i');
            }

            if ($symbol === '') {
                $symbol = $this->formatterSymbol($data);
            }
        }

        if ($temps === []) {
            return null;
        }

        return [
            'precip_mm' => round($precip, 1),
            'temp_min' => min($temps),
            'temp_max' => max($temps),
            'rain_hours' => $rainHours,
            'symbol' => $symbol,
        ];
    }

    private function isPrecipitationQuestion(string $question): bool
    {
        $q = mb_strtolower($question);

        return (bool) preg_match('/ki[sš]|padav|padne|pada|pasti|sneg|pljusk|grmljav|oborin/u', $q);
    }

    private function detectPeriod(string $question): ?string
    {
        $q = mb_strtolower($question);

        if (preg_match('/\bprekosutra\b/u', $q)) {
            return 'day_after';
        }
        if (preg_match('/\bsutra\b/u', $q)) {
            return 'tomorrow';
        }
        if (preg_match('/\bdanas\b|\bjutros\b|\bve[cč]eras\b|\bveceras\b/u', $q)) {
            return 'today';
        }

        if ($this->parseWeekdayDate($question) !== null) {
            return 'weekday';
        }

        return null;
    }

    private function resolveTargetDay(string $question): ?Carbon
    {
        $period = $this->detectPeriod($question);
        $today = Carbon::now($this->timezone())->startOfDay();

        return match ($period) {
            'today' => $today,
            'tomorrow' => $today->copy()->addDay(),
            'day_after' => $today->copy()->addDays(2),
            'weekday' => $this->parseWeekdayDate($question),
            default => $today,
        };
    }

    private function parseWeekdayDate(string $question): ?Carbon
    {
        $q = mb_strtolower($question);
        /** @var array<string, int> $map */
        $map = [
            'ponedeljak' => 1,
            'utorak' => 2,
            'sreda' => 3,
            'četvrtak' => 4,
            'cetvrtak' => 4,
            'petak' => 5,
            'subota' => 6,
            'nedelja' => 7,
        ];

        foreach ($map as $name => $isoDow) {
            if (preg_match('/\b'.preg_quote($name, '/').'\b/u', $q)) {
                return $this->nextIsoWeekday($isoDow);
            }
        }

        return null;
    }

    private function nextIsoWeekday(int $targetIso): Carbon
    {
        $today = Carbon::now($this->timezone())->startOfDay();
        $daysAhead = ($targetIso - $today->isoWeekday() + 7) % 7;

        return $today->copy()->addDays($daysAhead);
    }

    private function formatPeriodLabel(Carbon $day): string
    {
        $today = Carbon::now($this->timezone())->startOfDay();
        if ($day->equalTo($today)) {
            return 'DANAS';
        }
        if ($day->equalTo($today->copy()->addDay())) {
            return 'SUTRA';
        }

        $names = [
            1 => 'PONEDELJAK',
            2 => 'UTORAK',
            3 => 'SREDA',
            4 => 'ČETVRTAK',
            5 => 'PETAK',
            6 => 'SUBOTA',
            7 => 'NEDELJA',
        ];

        return $names[$day->isoWeekday()] ?? $day->format('d.m.Y');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function precipitationForPeriod(array $data, string $key): ?float
    {
        $period = $data[$key] ?? null;
        if (! is_array($period)) {
            return null;
        }
        $details = is_array($period['details'] ?? null) ? $period['details'] : [];
        $value = $details['precipitation_amount'] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function formatterSymbol(array $data): string
    {
        foreach (['next_6_hours', 'next_1_hours', 'next_12_hours'] as $key) {
            $period = $data[$key] ?? null;
            if (! is_array($period)) {
                continue;
            }
            $summary = is_array($period['summary'] ?? null) ? $period['summary'] : [];
            $code = (string) ($summary['symbol_code'] ?? '');
            if ($code !== '') {
                $base = preg_replace('/_(day|night|polartwilight)$/u', '', $code) ?? $code;

                return str_replace('_', ' ', $base);
            }
        }

        return '';
    }

    private function num(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }

    private function timezone(): string
    {
        return (string) config('app.timezone', 'Europe/Belgrade');
    }
}
