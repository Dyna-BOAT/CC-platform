<?php

namespace App\Services\AI\Agents;

interface AiAgentInterface
{
    public function name(): string;

    /**
     * @return list<string>
     */
    public function intents(): array;

    public function canHandle(string $question): bool;

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string, risks?: list<array<string, mixed>>}
     */
    public function handle(\App\Models\Project $project, string $question): array;
}
