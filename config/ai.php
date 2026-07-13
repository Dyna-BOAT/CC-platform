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
        'timeout' => (int) env('OLLAMA_TIMEOUT', 120),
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
            'purpose' => 'Opšta dokumentacija',
        ],
        'contracts' => [
            'name' => 'contracts',
            'purpose' => 'Ugovori',
        ],
        'meetings' => [
            'name' => 'meetings',
            'purpose' => 'Zapisnici / sastanci',
        ],
        'risks' => [
            'name' => 'risks',
            'purpose' => 'Rizici',
        ],
        'tenders' => [
            'name' => 'tenders',
            'purpose' => 'Tenderi / ponude',
        ],
        'site_reports' => [
            'name' => 'site_reports',
            'purpose' => 'Gradilišni / nedeljni izveštaji',
        ],
        'drawings' => [
            'name' => 'drawings',
            'purpose' => 'Crteži / tehnički opis',
        ],
    ],

];
