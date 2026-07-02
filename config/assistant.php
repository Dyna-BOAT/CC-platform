<?php

return [
    'provider' => env('ASSISTANT_PROVIDER', 'ollama'),

    'ollama' => [
        // U Dockeru koristite host.docker.internal (ne 127.0.0.1). Ollama na hostu: OLLAMA_HOST=0.0.0.0
        'base_url' => rtrim(env('OLLAMA_BASE_URL', 'http://host.docker.internal:11434/v1'), '/'),
        'model' => env('OLLAMA_MODEL', 'llama3.1:8b'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 120),
    ],

    'openai' => [
        'base_url' => rtrim(env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 60),
    ],

    'max_concurrent' => (int) env('ASSISTANT_MAX_CONCURRENT', 1),
    'context_cache_seconds' => (int) env('ASSISTANT_CONTEXT_CACHE_SECONDS', 300),
];
