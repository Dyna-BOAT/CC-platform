<?php

return [

    /*
    | Whisper FastAPI (~/whisper-api) — eSastanakZapisnik transkripcija
    */
    'enabled' => filter_var(env('WHISPER_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'base_url' => rtrim((string) env('WHISPER_BASE_URL', 'http://host.docker.internal:8000'), '/'),
    // Kontrolni panel (Cloudflare tunnel / lokalni Whisper UI)
    'panel_url' => rtrim((string) env(
        'WHISPER_PANEL_URL',
        env('WHISPER_BASE_URL', 'http://host.docker.internal:8000')
    ), '/'),
    'timeout' => (int) env('WHISPER_TIMEOUT', 600),
    'poll_timeout' => (int) env('WHISPER_POLL_TIMEOUT', 30),
    'connect_timeout' => (int) env('WHISPER_CONNECT_TIMEOUT', 15),
    'health_timeout' => (int) env('WHISPER_HEALTH_TIMEOUT', 2),
    'health_connect_timeout' => (int) env('WHISPER_HEALTH_CONNECT_TIMEOUT', 2),
    'health_cache_seconds' => (int) env('WHISPER_HEALTH_CACHE_SECONDS', 20),
    'language' => env('WHISPER_LANGUAGE', 'sr'),
    'beam_size' => (int) env('WHISPER_BEAM_SIZE', 8),
    'max_upload_mb' => (int) env('WHISPER_MAX_UPLOAD_MB', 200),

];
