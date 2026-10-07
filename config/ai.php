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
        // Poseban model za eSastanakZapisnik (ako nije setovan = chat_model).
        // Na CPU koristi llama3.1:8b (qwen2.5:14b je kvalitetniji ali često 10–60+ min).
        'zapisnik_model' => env('OLLAMA_ZAPISNIK_MODEL', env('OLLAMA_MODEL', 'llama3.1:8b')),
        // Max sekundi po AI pozivu; posle toga heuristika / sentence fallback
        'zapisnik_timeout' => (int) env('OLLAMA_ZAPISNIK_TIMEOUT', 180),
        // Koliko Whisper teksta ući u „Detaljan tok“ (ne sažimati jako)
        'zapisnik_transcript_chars' => (int) env('OLLAMA_ZAPISNIK_TRANSCRIPT_CHARS', 60000),
        // Gramatika celog transkripta troši GPU/CPU i često sruši pravu ekstrakciju.
        'zapisnik_polish' => filter_var(env('OLLAMA_ZAPISNIK_POLISH', false), FILTER_VALIDATE_BOOLEAN),
        // Max znakova za polish (ostatak ostaje light-clean; sprečava preduge job-ove)
        'zapisnik_polish_chars' => (int) env('OLLAMA_ZAPISNIK_POLISH_CHARS', 28000),
        // 0 = CPU (ne dira Whisper CUDA na istom PC-u / RTX 3050 4GB). Veći broj = GPU slojevi.
        'zapisnik_num_gpu' => (int) env('OLLAMA_ZAPISNIK_NUM_GPU', 0),
        // 0 = odmah skini model posle poziva (VRAM/RAM za Whisper). '15m' drži model u memoriji.
        'zapisnik_keep_alive' => env('OLLAMA_ZAPISNIK_KEEP_ALIVE', '0'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 600),
        'chat_timeout' => (int) env('OLLAMA_CHAT_TIMEOUT', env('OLLAMA_TIMEOUT', 600)),
        'connect_timeout' => (int) env('OLLAMA_CONNECT_TIMEOUT', 20),
        'max_context_chars' => (int) env('OLLAMA_MAX_CONTEXT_CHARS', 16000),
        'num_predict' => (int) env('OLLAMA_NUM_PREDICT', 2048),
    ],

    /*
    | PaddleOCR FastAPI (PDF skenovi) — isti obrazac kao Ollama za Project Assistant:
    | servis radi na tvom računaru, Laravel (.env) pokazuje na njega.
    | Lokalni Docker: http://host.docker.internal:8092
    | Remote server → tvoj PC: javna/VPN IP ili Cloudflare tunnel (kao Whisper).
    | Provera: php artisan paddleocr:test
    */
    'paddleocr' => [
        'enabled' => filter_var(env('PADDLEOCR_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'base_url' => rtrim((string) env('PADDLEOCR_BASE_URL', 'http://host.docker.internal:8092'), '/'),
        'timeout' => (int) env('PADDLEOCR_TIMEOUT', 600),
        'connect_timeout' => (int) env('PADDLEOCR_CONNECT_TIMEOUT', 15),
        'min_chars' => (int) env('PADDLEOCR_MIN_CHARS', 80),
        'max_pages' => (int) env('PADDLEOCR_MAX_PAGES', 40),
        'dpi' => (int) env('PADDLEOCR_DPI', 150),
    ],

    /*
    | Docling Serve — čitanje PDF ponuda za Asistent direktora (glas).
    | Isti obrazac kao PaddleOCR: servis na računaru, Laravel pokazuje na njega.
    | Pokretanje: docker compose --profile docling up -d docling
    | Provera: php artisan docling:test
    */
    'docling' => [
        'enabled' => filter_var(env('DOCLING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'base_url' => rtrim((string) env('DOCLING_BASE_URL', 'http://host.docker.internal:5001'), '/'),
        'timeout' => (int) env('DOCLING_TIMEOUT', 300),
        'connect_timeout' => (int) env('DOCLING_CONNECT_TIMEOUT', 8),
        'min_chars' => (int) env('DOCLING_MIN_CHARS', 80),
        'do_ocr' => filter_var(env('DOCLING_DO_OCR', true), FILTER_VALIDATE_BOOLEAN),
        'force_ocr' => filter_var(env('DOCLING_FORCE_OCR', false), FILTER_VALIDATE_BOOLEAN),
        'table_mode' => env('DOCLING_TABLE_MODE', 'fast'),
    ],

    /*
    | Document AI za PDF ponude / odobrene (tabela pozicija).
    | providers: redosled waterfall (docling → pp_structure → mistral → native_ocr).
    */
    'offer_pdf' => [
        'force_scan' => false,
        'document_ai' => [
            'providers' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('OFFER_PDF_DOCUMENT_AI_PROVIDERS', 'docling,pp_structure,native_ocr'))
            ))),
        ],
    ],

    'pp_structure' => [
        'enabled' => filter_var(env('PP_STRUCTURE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'base_url' => rtrim((string) env('PP_STRUCTURE_BASE_URL', 'http://host.docker.internal:8093'), '/'),
        'timeout' => (int) env('PP_STRUCTURE_TIMEOUT', 600),
        'connect_timeout' => (int) env('PP_STRUCTURE_CONNECT_TIMEOUT', 15),
    ],

    'mistral_ocr' => [
        'enabled' => filter_var(env('MISTRAL_OCR_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'api_key' => env('MISTRAL_OCR_API_KEY'),
        'base_url' => rtrim((string) env('MISTRAL_OCR_BASE_URL', 'https://api.mistral.ai'), '/'),
        'model' => env('MISTRAL_OCR_MODEL', 'mistral-ocr-latest'),
        'timeout' => (int) env('MISTRAL_OCR_TIMEOUT', 300),
    ],

    /*
    | Vision za fotodokumentaciju / građevinsku knjigu (lokalno, NIJE Ollama, NIJE cloud).
    | Servis: ~/site-vision-api (port 8094) — Moondream / Florence / Qwen2-VL, kasnije Docker.
    | provider=http → SITE_VISION_BASE_URL/v1/describe
    */
    'site_vision' => [
        // true/1/yes/on — i ako je env string; default false dok se eksplicitno ne uključi.
        'enabled' => filter_var(
            env('SITE_VISION_ENABLED', env('SITE_VISION', false)),
            FILTER_VALIDATE_BOOLEAN
        ),
        'provider' => env('SITE_VISION_PROVIDER', 'http'),
        'base_url' => rtrim((string) env('SITE_VISION_BASE_URL', 'http://host.docker.internal:8094'), '/'),
        'api_key' => env('SITE_VISION_API_KEY'),
        'model' => env('SITE_VISION_MODEL', 'vikhyatk/moondream2'),
        'timeout' => (int) env('SITE_VISION_TIMEOUT', 300),
        'connect_timeout' => (int) env('SITE_VISION_CONNECT_TIMEOUT', 15),
    ],

    'embedding' => [
        'dimensions' => (int) env('AI_EMBEDDING_DIMENSIONS', 768),
        'distance' => env('AI_EMBEDDING_DISTANCE', 'Cosine'),
        'batch_size' => (int) env('AI_EMBEDDING_BATCH_SIZE', 16),
    ],

    'chunking' => [
        'size' => (int) env('AI_CHUNK_SIZE', 600),
        'overlap' => (int) env('AI_CHUNK_OVERLAP', 100),
    ],

    'collections' => [
        'documents' => [
            'name' => 'documents',
            'purpose' => 'Dinamika, plan ugovaranja, plan nabavke (MySQL tekst) + prilagođeni tipovi',
        ],
        'contracts' => [
            'name' => 'contracts',
            'purpose' => 'Ugovori investitor / podizvođač (+ aneksi)',
        ],
        'meetings' => [
            'name' => 'meetings',
            // Tehnički naziv kolekcije ostaje scp_meetings; sadržaj = mail komunikacija + ručni zapisnici.
            'purpose' => 'Komunikacija mail + zapisnici sastanaka',
        ],
        'legal' => [
            'name' => 'legal',
            'purpose' => 'Zakoni / pravna podloga (npr. Zakon o planiranju i izgradnji)',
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
        'web' => [
            'name' => 'web',
            'purpose' => 'Kurirani internet izvori (whitelist domena, ručno dodati URL-ovi)',
        ],
        'predmer_playbook' => [
            'name' => 'predmer_playbook',
            'purpose' => 'Smernice parsiranja predmera Excel, layout sheet-ova, edge case primeri (globalno, ne po projektu)',
        ],
        'normativi' => [
            'name' => 'normativi',
            'purpose' => 'Građevinski normativi za semantičko povezivanje sa predmerima i predračunima',
        ],
    ],

    /*
    | Veliki PDF normativi: privatni upload, nastavivi OCR po rasponima strana,
    | pa indeksiranje kompletnog teksta u posebnu Qdrant kolekciju.
    */
    'normativi' => [
        'max_upload_mb' => (int) env('NORMATIVI_MAX_UPLOAD_MB', 120),
        'max_files_per_upload' => (int) env('NORMATIVI_MAX_FILES', 20),
        'ocr_batch_pages' => (int) env('NORMATIVI_OCR_BATCH_PAGES', 80),
        'ocr_dpi' => (int) env('NORMATIVI_OCR_DPI', 150),
        'ocr_lang' => env('NORMATIVI_OCR_LANG', 'latin'),
        'job_timeout' => (int) env('NORMATIVI_JOB_TIMEOUT', 1800),
    ],

    'web_sources' => [
        'max_bytes' => (int) env('AI_WEB_MAX_BYTES', 512000),
        'timeout_seconds' => (int) env('AI_WEB_FETCH_TIMEOUT', 25),
        'rate_limit_domain_seconds' => (int) env('AI_WEB_RATE_DOMAIN_SECONDS', 30),
        'rate_limit_global_per_hour' => (int) env('AI_WEB_RATE_GLOBAL_HOUR', 10),
    ],

    /*
    | Drive → ai_documents ingest (tekst iz projektnih fajlova).
    | max_bytes važi za sve dozvoljene tipove (pdf, docx, xlsx, …).
    */
    'drive_ingest' => [
        'max_bytes' => (int) env('AI_DRIVE_INGEST_MAX_BYTES', 209715200),
        'max_content_chars' => (int) env('AI_DRIVE_INGEST_MAX_CONTENT_CHARS', 2_000_000),
        'job_timeout' => (int) env('AI_DRIVE_INGEST_JOB_TIMEOUT', 600),
        'roots' => [
            '1.0 Administracija',
            '4.0 Izvođenje',
            '4.0 Izvodjenje',
            '3.0 Projektovanje',
        ],
        'exclude_path_contains' => [
            'Fotodokumentacija',
            'Fotografije',
            'Foto dokumentacija',
            '3.09 3D modeli',
            '3D modeli',
            '/Crteži/',
            '360 Izvođenje - Crteži',
        ],
        'allowed_extensions' => [
            'pdf', 'doc', 'docx', 'odt', 'txt', 'rtf',
            'xls', 'xlsx', 'xlsm', 'csv', 'ods',
        ],
        // Mime sa FileAttributes (Masbug) — i kada fajl nema ekstenziju u imenu.
        'allowed_mimes' => [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-excel.sheet.macroEnabled.12',
            'application/rtf',
            'text/plain',
            'text/csv',
            'application/vnd.oasis.opendocument.text',
            'application/vnd.oasis.opendocument.spreadsheet',
        ],
        'google_mimes' => [
            'application/vnd.google-apps.document',
            'application/vnd.google-apps.spreadsheet',
        ],
    ],

    /*
    | Vremenska prognoza preko MET Norway API (Locationforecast 2.0, osnova yr.no).
    | Obavezno postavite AI_WEATHER_USER_AGENT sa kontakt emailom ili domenom.
    */
    'weather' => [
        'provider' => env('AI_WEATHER_PROVIDER', 'met_norway'),
        'base_url' => env('AI_WEATHER_BASE_URL', 'https://api.met.no/weatherapi/locationforecast/2.0'),
        'user_agent' => env('AI_WEATHER_USER_AGENT', 'StructuraCollision/1.0 contact@structura.rs'),
        'timeout_seconds' => (int) env('AI_WEATHER_TIMEOUT', 20),
        'cache_seconds' => (int) env('AI_WEATHER_CACHE_SECONDS', 1800),
        'geocoder_url' => env('AI_WEATHER_GEOCODER_URL', 'https://nominatim.openstreetmap.org/search'),
        'geocoder_timeout_seconds' => (int) env('AI_WEATHER_GEOCODER_TIMEOUT', 15),
        'geocoder_cache_seconds' => (int) env('AI_WEATHER_GEOCODER_CACHE_SECONDS', 86400),
    ],

    /*
    | Built-in document types for manual copy-paste ingest (AI dashboard).
    | Custom types are stored in ai_document_types and default to collection "documents".
    */
    'document_types' => [
        'normativ' => [
            'label' => 'Građevinski normativ',
            'collection_key' => 'normativi',
            'requires_project' => false,
            'default_scope' => 'global',
        ],
        'zakon' => [
            'label' => 'Zakon',
            'collection_key' => 'legal',
            'requires_project' => false,
            'default_scope' => 'global',
        ],
        'ugovor_investitor' => [
            'label' => 'Ugovor Investitor',
            'collection_key' => 'contracts',
            'requires_project' => true,
            'default_scope' => 'project',
        ],
        'ugovor_podizvodjac' => [
            'label' => 'Ugovor Podizvođač',
            'collection_key' => 'contracts',
            'requires_project' => true,
            'default_scope' => 'project',
        ],
        'zapisnik_sastanka' => [
            'label' => 'Zapisnik sastanka',
            'collection_key' => 'meetings',
            'requires_project' => true,
            'default_scope' => 'project',
        ],
    ],

];
