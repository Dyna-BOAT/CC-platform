<?php

namespace Tests\Unit\Ai;

use App\Services\AI\Weather\WeatherForecastFormatter;
use Tests\TestCase;

class WeatherForecastFormatterTest extends TestCase
{
    public function test_formats_compact_timeseries(): void
    {
        $formatter = new WeatherForecastFormatter;

        $payload = [
            'properties' => [
                'timeseries' => [
                    [
                        'time' => now()->toIso8601String(),
                        'data' => [
                            'instant' => [
                                'details' => [
                                    'air_temperature' => 12.3,
                                    'wind_speed' => 2.5,
                                    'relative_humidity' => 70,
                                ],
                            ],
                            'next_1_hours' => [
                                'summary' => ['symbol_code' => 'rain'],
                                'details' => ['precipitation_amount' => 1.2],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $text = $formatter->format($payload, 'Beograd, Srbija', 'https://api.met.no/example');

        $this->assertStringContainsString('MET Norway', $text);
        $this->assertStringContainsString('Beograd, Srbija', $text);
        $this->assertStringContainsString('12.3', $text);
        $this->assertStringContainsString('kiša', $text);
        $this->assertStringContainsString('1.2', $text);
    }
}
