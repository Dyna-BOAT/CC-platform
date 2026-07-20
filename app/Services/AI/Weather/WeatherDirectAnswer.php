<?php

namespace App\Services\AI\Weather;

use Carbon\Carbon;

class WeatherDirectAnswer
{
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

        $period = $this->detectPeriod($question) ?? 'today';
        $day = match ($period) {
            'tomorrow' => Carbon::now($this->timezone())->addDay()->startOfDay(),
            'day_after' => Carbon::now($this->timezone())->addDays(2)->startOfDay(),
            default => Carbon::now($this->timezone())->startOfDay(),
        };

        $stats = $this->buildDayStats($payload, $day);
        if ($stats === null) {
            return null;
        }

        $periodLabel = match ($period) {
            'tomorrow' => 'SUTRA',
            'day_after' => 'PREKOSUTRA',
            default => 'DANAS',
        };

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

        return null;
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
