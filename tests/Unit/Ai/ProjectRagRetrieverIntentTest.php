<?php

namespace Tests\Unit\Ai;

use App\Services\AI\Chat\ProjectRagRetriever;
use App\Services\AI\Weather\WeatherDirectAnswer;
use Tests\TestCase;

class ProjectRagRetrieverIntentTest extends TestCase
{
    public function test_detects_weather_intent_for_rain_on_site_tomorrow(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'weather',
            $retriever->detectIntent('Da li pada kiša sutra na gradilištu?')
        );
    }

    public function test_detects_weather_intent_for_forecast_phrase(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'weather',
            $retriever->detectIntent('Kakva je vremenska prognoza za gradilište?')
        );
    }

    public function test_detects_weather_intent_for_will_it_rain_today(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'weather',
            $retriever->detectIntent('da li ce pasti kisa danas na gradilistu?')
        );
    }

    public function test_direct_answer_for_rain_today(): void
    {
        $direct = new WeatherDirectAnswer;
        $payload = [
            'properties' => [
                'timeseries' => [
                    [
                        'time' => now()->startOfHour()->toIso8601String(),
                        'data' => [
                            'instant' => ['details' => ['air_temperature' => 20]],
                            'next_1_hours' => [
                                'summary' => ['symbol_code' => 'rain'],
                                'details' => ['precipitation_amount' => 1.5],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $answer = $direct->tryAnswer('Da li pada kiša danas na gradilištu?', $payload, 'Beograd');

        $this->assertNotNull($answer);
        $this->assertStringContainsString('DANAS', $answer);
        $this->assertStringContainsString('DA', $answer);
        $this->assertStringContainsString('MET Norway', $answer);
    }

    public function test_detects_weather_intent_for_belgrade_forecast(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'weather',
            $retriever->detectIntent('a koja je prognoza za beograd za narednih dana')
        );
    }

    public function test_location_parser_extracts_belgrade(): void
    {
        $parser = new \App\Services\AI\Weather\WeatherLocationParser;

        $this->assertSame(
            'Beograd, Srbija',
            $parser->extractFromQuestion('a koja je prognoza za beograd za narednih dana')
        );
    }

    public function test_detects_team_role_intent_for_project_manager(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'team_role',
            $retriever->detectIntent('Koji project manager treba da pretražimo u matrici komunikacije?')
        );
    }

    public function test_detects_team_role_intent_for_investitor(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'team_role',
            $retriever->detectIntent('Ko je investitor po ulozi na projektu?')
        );
    }

    public function test_detects_team_role_intent_for_projektant(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'team_role',
            $retriever->detectIntent('Ko je projektant na projektu?')
        );
    }

    public function test_team_role_answer_detects_pm_and_nadzor(): void
    {
        $answer = new \App\Services\AI\Chat\ProjectTeamRoleAnswer;

        $this->assertSame('pm', $answer->detectRole('Ko je Project Manager na projektu?')['key'] ?? null);
        $this->assertSame('nadzor', $answer->detectRole('Ko je nadzor na projektu?')['key'] ?? null);
        $this->assertSame('tim', $answer->detectRole('Prikaži matricu komunikacije')['key'] ?? null);
    }

    public function test_does_not_detect_weather_for_contract_question(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'contract_payment',
            $retriever->detectIntent('Koji su uslovi plaćanja u ugovoru?')
        );
    }
}
