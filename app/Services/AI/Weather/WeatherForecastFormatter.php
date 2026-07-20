<?php

namespace App\Services\AI\Weather;

use Carbon\Carbon;

class WeatherForecastFormatter
{
    /** @var array<string, string> */
    private const SYMBOL_LABELS = [
        'clearsky' => 'vedro',
        'fair' => 'pretežno vedro',
        'partlycloudy' => 'delimično oblačno',
        'cloudy' => 'oblačno',
        'rainshowers' => 'pljuskovi',
        'rain' => 'kiša',
        'heavyrain' => 'jaka kiša',
        'lightrain' => 'slaba kiša',
        'sleet' => 'susnežica',
        'snow' => 'sneg',
        'heavysnow' => 'jak sneg',
        'lightsnow' => 'slab sneg',
        'fog' => 'magla',
        'thunder' => 'grmljavina',
    ];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function format(array $payload, string $locationLabel, string $sourceUrl): string
    {
        $timeseries = $payload['properties']['timeseries'] ?? [];
        if (! is_array($timeseries) || $timeseries === []) {
            return 'Nema prognoze u odgovoru MET Norway API-ja.';
        }

        $lines = [
            'Izvor: MET Norway Locationforecast API (yr.no)',
            'URL: '.$sourceUrl,
            'Lokacija: '.$locationLabel,
            '',
            '=== TRENUTNO / NAJBLIŽI PERIOD ===',
        ];

        $nowBlock = $this->formatTimeseriesEntry($timeseries[0] ?? []);
        if ($nowBlock !== '') {
            $lines[] = $nowBlock;
        }

        $lines[] = '';
        $lines[] = '=== SATI (narednih 48h, gde ima podataka) ===';

        $hourlyCount = 0;
        foreach ($timeseries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $time = (string) ($entry['time'] ?? '');
            if ($time === '') {
                continue;
            }
            $at = Carbon::parse($time);
            if ($at->greaterThan(now()->addHours(48))) {
                break;
            }
            if ($hourlyCount >= 16) {
                break;
            }

            $block = $this->formatTimeseriesEntry($entry);
            if ($block === '') {
                continue;
            }

            $lines[] = $block;
            $hourlyCount++;
        }

        $lines[] = '';
        $lines[] = '=== DNEVNI PREGLED (do 5 dana) ===';
        $lines = array_merge($lines, $this->formatDailySummary($timeseries));

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function formatTimeseriesEntry(array $entry): string
    {
        $time = (string) ($entry['time'] ?? '');
        $data = is_array($entry['data'] ?? null) ? $entry['data'] : [];
        $instant = is_array($data['instant'] ?? null) ? $data['instant'] : [];
        $details = is_array($instant['details'] ?? null) ? $instant['details'] : [];

        $temp = $this->num($details['air_temperature'] ?? null);
        $wind = $this->num($details['wind_speed'] ?? null);
        $humidity = $this->num($details['relative_humidity'] ?? null);

        $precip1h = $this->precipitationForPeriod($data, 'next_1_hours');
        $precip6h = $this->precipitationForPeriod($data, 'next_6_hours');
        $symbol = $this->symbolForPeriod($data);

        $parts = [];
        if ($time !== '') {
            $parts[] = Carbon::parse($time)->timezone(config('app.timezone', 'Europe/Belgrade'))->format('d.m.Y H:i');
        }
        if ($symbol !== '') {
            $parts[] = $symbol;
        }
        if ($temp !== null) {
            $parts[] = 'T='.$this->fmt($temp).'°C';
        }
        if ($precip1h !== null) {
            $parts[] = 'padavine 1h='.$this->fmt($precip1h).' mm';
        } elseif ($precip6h !== null) {
            $parts[] = 'padavine 6h='.$this->fmt($precip6h).' mm';
        }
        if ($wind !== null) {
            $parts[] = 'vetar='.$this->fmt($wind).' m/s';
        }
        if ($humidity !== null) {
            $parts[] = 'vlaga='.$this->fmt($humidity).'%';
        }

        return $parts !== [] ? '- '.implode(' | ', $parts) : '';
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

        return $this->num($details['precipitation_amount'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function symbolForPeriod(array $data): string
    {
        foreach (['next_1_hours', 'next_6_hours', 'next_12_hours'] as $key) {
            $period = $data[$key] ?? null;
            if (! is_array($period)) {
                continue;
            }
            $summary = is_array($period['summary'] ?? null) ? $period['summary'] : [];
            $code = (string) ($summary['symbol_code'] ?? '');
            if ($code !== '') {
                return $this->symbolLabel($code);
            }
        }

        return '';
    }

    private function symbolLabel(string $code): string
    {
        $base = preg_replace('/_(day|night|polartwilight)$/u', '', $code) ?? $code;

        return self::SYMBOL_LABELS[$base] ?? str_replace('_', ' ', $base);
    }

    /**
     * @param  list<mixed>  $timeseries
     * @return list<string>
     */
    private function formatDailySummary(array $timeseries): array
    {
        $byDay = [];

        foreach ($timeseries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $time = (string) ($entry['time'] ?? '');
            if ($time === '') {
                continue;
            }
            $day = Carbon::parse($time)->timezone(config('app.timezone', 'Europe/Belgrade'))->format('Y-m-d');
            $data = is_array($entry['data'] ?? null) ? $entry['data'] : [];
            $instant = is_array($data['instant'] ?? null) ? $data['instant'] : [];
            $details = is_array($instant['details'] ?? null) ? $instant['details'] : [];
            $temp = $this->num($details['air_temperature'] ?? null);
            $precip = $this->precipitationForPeriod($data, 'next_6_hours')
                ?? $this->precipitationForPeriod($data, 'next_1_hours')
                ?? 0.0;

            if (! isset($byDay[$day])) {
                $byDay[$day] = [
                    'min' => $temp,
                    'max' => $temp,
                    'precip' => 0.0,
                    'symbol' => $this->symbolForPeriod($data),
                ];
            }

            if ($temp !== null) {
                $byDay[$day]['min'] = min($byDay[$day]['min'] ?? $temp, $temp);
                $byDay[$day]['max'] = max($byDay[$day]['max'] ?? $temp, $temp);
            }
            $byDay[$day]['precip'] += (float) $precip;
            if ($byDay[$day]['symbol'] === '' && $this->symbolForPeriod($data) !== '') {
                $byDay[$day]['symbol'] = $this->symbolForPeriod($data);
            }

            if (count($byDay) >= 6) {
                break;
            }
        }

        $lines = [];
        $count = 0;
        foreach ($byDay as $day => $stats) {
            if ($count >= 5) {
                break;
            }
            $label = Carbon::parse($day)->format('d.m.Y');
            $min = $stats['min'] ?? null;
            $max = $stats['max'] ?? null;
            $tempPart = ($min !== null && $max !== null)
                ? 'T '.$this->fmt($min).'–'.$this->fmt($max).'°C'
                : 'T n/a';
            $lines[] = sprintf(
                '- %s | %s | %s | padavine ~%s mm',
                $label,
                $stats['symbol'] !== '' ? $stats['symbol'] : 'n/a',
                $tempPart,
                $this->fmt((float) ($stats['precip'] ?? 0))
            );
            $count++;
        }

        return $lines !== [] ? $lines : ['(nema dnevnog pregleda)'];
    }

    private function num(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }
}
