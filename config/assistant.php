<?php

return [
    'provider' => env('ASSISTANT_PROVIDER', 'ollama'),

    'ollama' => [
        'base_url' => rtrim(env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434/v1'), '/'),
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
    'context_cache_seconds' => (int) env('ASSISTANT_CONTEXT_CACHE_SECONDS', 3600),
    'session_ttl' => (int) env('ASSISTANT_SESSION_TTL', 3600),
    'admin_scope' => filter_var(env('ASSISTANT_ADMIN_SCOPE', true), FILTER_VALIDATE_BOOL),
    'drive_index_ttl' => (int) env('ASSISTANT_DRIVE_INDEX_TTL', 3600),
    'drive_scan_max_seconds' => (int) env('ASSISTANT_DRIVE_SCAN_MAX_SECONDS', 12),

    'ponude_search_max_results' => (int) env('ASSISTANT_PONUDE_SEARCH_MAX_RESULTS', 50),
    'ponude_search_max_projects' => (int) env('ASSISTANT_PONUDE_SEARCH_MAX_PROJECTS', 10),
    'ponude_cache_ttl' => (int) env('ASSISTANT_PONUDE_CACHE_TTL', 3600),

    'komunikacija_limit_per_list' => 100,

    'allowed_roles' => [
        'Pravnik',
        'Rukovodilac pravne službe',
        'Rukovodilac pravne sluzbe',
        'Direktor',
        'Izvršni direktor',
        'Izvrsni direktor',
        'Operativni direktor',
        'admin',
        'superadmin',
        'Menadžer projekta',
        'Menadzer projekta',
        'Project Manager',
        'Koordinator projekta',
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
        'Šef gradilišta',
        'Sef gradilista',
    ],

    'report_drive_paths' => [
        'dnevni' => '4.0 Izvođenje/4.08 Izveštavanje/4.08.01 Dnevni izveštaji',
        'nedeljni' => '4.0 Izvođenje/4.08 Izveštavanje/4.08.02 Nedeljni izveštaji',
        'mesecni' => '4.0 Izvođenje/4.08 Izveštavanje/4.08.03 Mesečni izveštaji',
    ],
];
