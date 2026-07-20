<?php

namespace App\Services\AI\Weather;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class MetNorwayClient
{
    /**
     * @return array<string, mixed>
     */
    public function fetchCompact(float $latitude, float $longitude): array
    {
        $lat = $this->truncateCoordinate($latitude);
        $lon = $this->truncateCoordinate($longitude);

        $cacheKey = 'met_norway_forecast:'.$lat.':'.$lon;
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $url = rtrim((string) config('ai.weather.base_url', 'https://api.met.no/weatherapi/locationforecast/2.0'), '/')
            .'/compact?lat='.$lat.'&lon='.$lon;

        $timeout = (int) config('ai.weather.timeout_seconds', 20);
        $response = Http::timeout($timeout)
            ->withHeaders([
                'User-Agent' => $this->userAgent(),
                'Accept' => 'application/json',
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new \RuntimeException('MET Norway API HTTP '.$response->status().'.');
        }

        /** @var array<string, mixed> $data */
        $data = $response->json();
        if (! is_array($data) || ! isset($data['properties']['timeseries'])) {
            throw new \RuntimeException('Neočekivan odgovor MET Norway API-ja.');
        }

        $ttl = (int) config('ai.weather.cache_seconds', 1800);
        $expires = $response->header('Expires');
        if (is_string($expires) && $expires !== '') {
            $expiresAt = strtotime($expires);
            if ($expiresAt !== false) {
                $ttl = max(60, min($ttl, $expiresAt - time()));
            }
        }

        Cache::put($cacheKey, $data, $ttl);

        return $data;
    }

    public function forecastUrl(float $latitude, float $longitude): string
    {
        $lat = $this->truncateCoordinate($latitude);
        $lon = $this->truncateCoordinate($longitude);

        return rtrim((string) config('ai.weather.base_url', 'https://api.met.no/weatherapi/locationforecast/2.0'), '/')
            .'/compact?lat='.$lat.'&lon='.$lon;
    }

    public function userAgent(): string
    {
        return (string) config('ai.weather.user_agent', 'StructuraCollision/1.0');
    }

    public function truncateCoordinate(float $value): float
    {
        return round($value, 4);
    }
}
