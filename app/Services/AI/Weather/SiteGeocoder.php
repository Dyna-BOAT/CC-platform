<?php

namespace App\Services\AI\Weather;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SiteGeocoder
{
    /**
     * @return array{lat: float, lon: float, label: string}|null
     */
    public function geocode(string $query): ?array
    {
        $query = trim($query);
        if ($query === '') {
            return null;
        }

        $cacheKey = 'site_geocode:'.hash('sha256', mb_strtolower($query));
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['lat'], $cached['lon'])) {
            return $cached;
        }

        $baseUrl = rtrim((string) config('ai.weather.geocoder_url', 'https://nominatim.openstreetmap.org/search'), '/');
        $timeout = (int) config('ai.weather.geocoder_timeout_seconds', 15);

        $response = Http::timeout($timeout)
            ->withHeaders([
                'User-Agent' => (string) config('ai.weather.user_agent', 'StructuraCollision/1.0'),
                'Accept' => 'application/json',
            ])
            ->get($baseUrl, [
                'q' => $query,
                'format' => 'json',
                'limit' => 1,
                'addressdetails' => 0,
            ]);

        if (! $response->successful()) {
            return null;
        }

        $rows = $response->json();
        if (! is_array($rows) || $rows === []) {
            return null;
        }

        $row = $rows[0];
        if (! is_array($row) || ! isset($row['lat'], $row['lon'])) {
            return null;
        }

        $result = [
            'lat' => (float) $row['lat'],
            'lon' => (float) $row['lon'],
            'label' => trim((string) ($row['display_name'] ?? $query)),
        ];

        Cache::put($cacheKey, $result, (int) config('ai.weather.geocoder_cache_seconds', 86400));

        return $result;
    }
}
