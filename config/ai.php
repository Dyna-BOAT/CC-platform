<?php

return [

    'provider' => env('AI_PROVIDER', 'ollama'),

    'vector_db' => env('VECTOR_DB', 'qdrant'),

    'qdrant' => [
        'host' => env('QDRANT_HOST', 'qdrant'),
        'port' => (int) env('QDRANT_PORT', 6333),
        'scheme' => env('QDRANT_SCHEME', 'http'),
        'api_key' => env('QDRANT_API_KEY'),
        'collection_prefix' => env('QDRANT_COLLECTION_PREFIX', 'scp_'),
        'timeout' => (int) env('QDRANT_TIMEOUT', 30),
    ],

    'ollama' => [
        'base_url' => rtrim(preg_replace('#/v1/?$#', '', (string) env('OLLAMA_BASE_URL', 'http://host.docker.internal:11434')), '/'),
        'embedding_model' => env('OLLAMA_EMBEDDING_MODEL', 'nomic-embed-text'),
        'chat_model' => env('OLLAMA_MODEL', 'llama3.1:8b'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 300),
        'chat_timeout' => (int) env('OLLAMA_CHAT_TIMEOUT', env('OLLAMA_TIMEOUT', 300)),
        'connect_timeout' => (int) env('OLLAMA_CONNECT_TIMEOUT', 15),
        'max_context_chars' => (int) env('OLLAMA_MAX_CONTEXT_CHARS', 12000),
        'num_predict' => (int) env('OLLAMA_NUM_PREDICT', 1024),
    ],

    'embedding' => [
        'dimensions' => (int) env('AI_EMBEDDING_DIMENSIONS', 768),
        'distance' => env('AI_EMBEDDING_DISTANCE', 'Cosine'),
    ],

    'chunking' => [
        'size' => (int) env('AI_CHUNK_SIZE', 600),
        'overlap' => (int) env('AI_CHUNK_OVERLAP', 100),
    ],

    'collections' => [
        'documents' => [
            'name' => 'documents',
            'purpose' => 'Dinamika, plan ugovaranja, plan nabavke (MySQL tekst)',
        ],
        'contracts' => [
            'name' => 'contracts',
            'purpose' => 'Ugovori investitor / podizvođač (+ aneksi)',
        ],
        'meetings' => [
            'name' => 'meetings',
            // Tehnički naziv kolekcije ostaje scp_meetings; sadržaj = modul Komunikacija (mail), ne zapisnici sastanaka.
            'purpose' => 'Komunikacija mail (dopisi, RFI, RFC, obaveštenja…)',
        ],
        'risks' => [
            'name' => 'risks',
            'purpose' => 'Rizici (signali iz dinamike, PU, mailova, risk_events)',
        ],
        'tenders' => [
            'name' => 'tenders',
            'purpose' => 'Tenderi (vrsta projekta, način tenderisanja, način obračuna…)',
        ],
        'site_reports' => [
            'name' => 'site_reports',
            'purpose' => 'Nedeljni / gradilišni izveštaji',
        ],
        'drawings' => [
            'name' => 'drawings',
            'purpose' => 'Crteži / tehnički opis',
        ],
    ],

];
