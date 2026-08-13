<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Predmer AI enrichment agent
    |--------------------------------------------------------------------------
    | none   — NullPredmerAiEnrichmentAgent (datumi/količine, bez LLM)
    | ollama — OllamaPredmerAiEnrichmentAgent (napomena, tip, kategorije)
    | Kasnije: openai, cloud-agent, … (nova implementacija istog interfejsa)
    */
    'ai' => [
        'agent' => env('PREDMER_AI_AGENT', 'ollama'),
        'enabled' => env('PREDMER_AI_ENABLED', true),
        'batch_size' => (int) env('PREDMER_AI_BATCH_SIZE', 8),
        'max_rows' => (int) env('PREDMER_AI_MAX_ROWS', 150),
        'timeout' => (int) env('PREDMER_AI_TIMEOUT', 120),
        'model' => env('PREDMER_AI_MODEL', env('OLLAMA_MODEL', 'llama3.1:8b')),
        'num_predict' => (int) env('PREDMER_AI_NUM_PREDICT', 2048),
        'prompt_path' => env('PREDMER_AI_PROMPT_PATH', resource_path('ai/prompts/predmer-enrichment.md')),
        /** AI u HTTP zahtevu samo za mali predmer (0 = uvek pozadina). */
        'sync_max_stavke' => (int) env('PREDMER_AI_SYNC_MAX_STAVKE', 0),
        'use_queue' => env('PREDMER_AI_USE_QUEUE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Playbook — smernice i primeri (lokalni MD + opciono Qdrant)
    |--------------------------------------------------------------------------
    | Dokumentacija: docs/PREDMER_PARSING.md
    | Sinhronizacija: php artisan predmer:sync-playbook [--index]
    */
    'playbook' => [
        'enabled' => env('PREDMER_PLAYBOOK_ENABLED', true),
        'path' => env('PREDMER_PLAYBOOK_PATH', resource_path('ai/predmer-playbook')),
        'rag_enabled' => env('PREDMER_PLAYBOOK_RAG', false),
        'max_context_chars' => (int) env('PREDMER_PLAYBOOK_MAX_CHARS', 4000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Parsiranje Excel-a (referenca — implementacija u PredmerRowMerger itd.)
    |--------------------------------------------------------------------------
    */
    'parsing' => [
        'jm_priority' => ['kom', 'm2', 'm²', 'm3', 'm³', "m'", 'm´', 'kg', 't', 'paušalno', 'pausalno', 'komplet', 'kpl', 'kutija'],
        'merge_max_row_gap' => (int) env('PREDMER_MERGE_MAX_ROW_GAP', 3),
        'docs' => base_path('docs/PREDMER_PARSING.md'),
    ],

    /*
    |--------------------------------------------------------------------------
    | PDF predmer (native tekst, pa PaddleOCR za sken)
    |--------------------------------------------------------------------------
    */
    'pdf' => [
        'max_pages' => (int) env('PREDMER_PDF_MAX_PAGES', 80),
        'dpi' => (int) env('PREDMER_PDF_DPI', 150),
    ],

];
