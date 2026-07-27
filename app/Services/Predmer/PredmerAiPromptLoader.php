<?php

namespace App\Services\Predmer;

use Illuminate\Support\Facades\File;

class PredmerAiPromptLoader
{
    public function enrichmentSystemPrompt(): string
    {
        $path = (string) config('predmer.ai.prompt_path', resource_path('ai/prompts/predmer-enrichment.md'));

        if (! is_file($path)) {
            return $this->fallbackPrompt();
        }

        $content = trim((string) File::get($path));

        return $content !== '' ? $content : $this->fallbackPrompt();
    }

    private function fallbackPrompt(): string
    {
        return 'Ti si asistent za predmer → dinamiku. Odgovori validnim JSON: {"results":[...]}';
    }
}
