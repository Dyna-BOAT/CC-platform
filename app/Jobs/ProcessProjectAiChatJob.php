<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\AI\Gateway\AiGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ProcessProjectAiChatJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 360;

    public function __construct(
        public readonly string $jobKey,
        public readonly int $projectId,
        public readonly string $message,
        public readonly ?string $forceAgent = null,
    ) {}

    public function handle(AiGateway $gateway): void
    {
        Cache::put($this->cacheKey(), [
            'status' => 'processing',
            'started_at' => now()->toIso8601String(),
        ], now()->addHour());

        try {
            $project = Project::query()->findOrFail($this->projectId);
            $result = $gateway->chat($project, $this->message, $this->forceAgent);

            Cache::put($this->cacheKey(), [
                'status' => 'done',
                'ok' => true,
                'agent' => $result['agent'] ?? 'general',
                'answer' => $result['answer'] ?? '',
                'sources' => $result['sources'] ?? [],
                'risks' => $result['risks'] ?? [],
                'context_used' => $result['context_used'] ?? false,
                'finished_at' => now()->toIso8601String(),
            ], now()->addHour());
        } catch (Throwable $e) {
            Cache::put($this->cacheKey(), [
                'status' => 'failed',
                'ok' => false,
                'error' => $e->getMessage(),
                'finished_at' => now()->toIso8601String(),
            ], now()->addHour());

            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        Cache::put($this->cacheKey(), [
            'status' => 'failed',
            'ok' => false,
            'error' => $e?->getMessage() ?? 'AI job failed',
            'finished_at' => now()->toIso8601String(),
        ], now()->addHour());
    }

    private function cacheKey(): string
    {
        return 'ai_chat_job:'.$this->jobKey;
    }
}
