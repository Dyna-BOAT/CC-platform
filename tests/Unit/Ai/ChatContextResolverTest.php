<?php

namespace Tests\Unit\Ai;

use App\Services\AI\Chat\ChatContextResolver;
use App\Services\AI\Chat\ProjectRagRetriever;
use App\Services\AI\Weather\WeatherDirectAnswer;
use Carbon\Carbon;
use Tests\TestCase;

class ChatContextResolverTest extends TestCase
{
    public function test_expands_thursday_follow_up_after_weather_answer(): void
    {
        $resolver = new ChatContextResolver(app(ProjectRagRetriever::class));

        $expanded = $resolver->expandQuestion('a u cetvrtak?', [
            ['role' => 'user', 'content' => 'da li ce pasti kisa danas na gradilistu?'],
            ['role' => 'assistant', 'content' => 'DANAS ... MET Norway API.', 'agent' => 'weather'],
        ]);

        $this->assertStringContainsString('kiša', mb_strtolower($expanded));
        $this->assertStringContainsString('četvrtak', mb_strtolower($expanded));
        $this->assertSame('weather', app(ProjectRagRetriever::class)->detectIntent($expanded));
    }

    public function test_thursday_weather_answer_uses_correct_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-20 12:00:00', 'Europe/Belgrade'));

        $direct = new WeatherDirectAnswer;
        $payload = [
            'properties' => [
                'timeseries' => [
                    [
                        'time' => '2026-07-23T10:00:00Z',
                        'data' => [
                            'instant' => ['details' => ['air_temperature' => 22]],
                            'next_1_hours' => [
                                'summary' => ['symbol_code' => 'rain'],
                                'details' => ['precipitation_amount' => 2.0],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $answer = $direct->tryAnswer('Da li pada kiša u četvrtak na gradilištu?', $payload, 'Novi Sad');

        $this->assertNotNull($answer);
        $this->assertStringContainsString('ČETVRTAK', $answer);
        $this->assertStringContainsString('23.07.2026', $answer);
        $this->assertStringContainsString('DA', $answer);

        Carbon::setTestNow();
    }
}
