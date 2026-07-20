<?php

namespace App\Services\AI\Weather;

use App\Models\Project;
use App\Services\AI\Chat\ProjectSiteContextBuilder;

class ProjectWeatherService
{
    public function __construct(
        private readonly ProjectSiteContextBuilder $siteContext,
        private readonly SiteGeocoder $geocoder,
        private readonly MetNorwayClient $metNorway,
        private readonly WeatherForecastFormatter $formatter,
    ) {}

    /**
     * @return array{
     *   success: bool,
     *   location_label: string,
     *   lat: ?float,
     *   lon: ?float,
     *   forecast_text: string,
     *   source_url: ?string,
     *   payload: ?array,
     *   error: ?string
     * }
     */
    public function fetchForProject(Project $project): array
    {
        $locationQuery = $this->buildGeocodeQuery($project);
        if ($locationQuery === '') {
            return [
                'success' => false,
                'location_label' => '',
                'lat' => null,
                'lon' => null,
                'forecast_text' => '',
                'source_url' => null,
                'payload' => null,
                'error' => 'Lokacija gradilišta nije uneta (adresa/grad u projektu ili tenderu).',
            ];
        }

        $geo = $this->geocoder->geocode($locationQuery);
        if ($geo === null) {
            return [
                'success' => false,
                'location_label' => $locationQuery,
                'lat' => null,
                'lon' => null,
                'forecast_text' => '',
                'source_url' => null,
                'payload' => null,
                'error' => 'Geokodiranje nije uspelo za: '.$locationQuery.'. Proverite adresu/grad u projektu.',
            ];
        }

        try {
            $payload = $this->metNorway->fetchCompact($geo['lat'], $geo['lon']);
            $sourceUrl = $this->metNorway->forecastUrl($geo['lat'], $geo['lon']);
            $forecastText = $this->formatter->format($payload, $geo['label'], $sourceUrl);

            return [
                'success' => true,
                'location_label' => $geo['label'],
                'lat' => $this->metNorway->truncateCoordinate($geo['lat']),
                'lon' => $this->metNorway->truncateCoordinate($geo['lon']),
                'forecast_text' => $forecastText,
                'source_url' => $sourceUrl,
                'payload' => $payload,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'location_label' => $geo['label'],
                'lat' => $geo['lat'],
                'lon' => $geo['lon'],
                'forecast_text' => '',
                'source_url' => null,
                'payload' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function buildGeocodeQuery(Project $project): string
    {
        $project->loadMissing('tender');

        $adresa = trim((string) ($project->adresa ?? ''));
        $grad = trim((string) ($project->grad ?? ''));
        $drzava = trim((string) ($project->drzava ?? ''));

        if ($adresa === '' && $project->tender) {
            $adresa = trim((string) ($project->tender->adresa ?? ''));
        }
        if ($grad === '' && $project->tender) {
            $grad = trim((string) ($project->tender->grad ?? ''));
        }
        if ($drzava === '' && $project->tender) {
            $drzava = trim((string) ($project->tender->drzava ?? ''));
        }

        $parts = array_values(array_filter([$adresa, $grad, $drzava]));
        if ($parts === []) {
            return '';
        }

        return implode(', ', $parts);
    }

    public function siteContextText(Project $project): string
    {
        return $this->siteContext->build($project);
    }
}
