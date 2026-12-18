<?php

$envKeys = [];
$rawEnv = array_merge($_SERVER, $_ENV);

foreach ($rawEnv as $envName => $rawValue) {
    if (! is_string($envName) || ! is_string($rawValue)) {
        continue;
    }

    $trimmed = trim($rawValue);
    if ($trimmed === '') {
        continue;
    }

    if (preg_match('/^(?:LUNA_KEY_|LUNA)(\d+)$/i', $envName)) {
        $envKeys[$envName] = [
            'provider' => 'luna',
            'name' => $envName,
            'account_id' => 'luna',
            'api_token' => $trimmed,
        ];

        continue;
    }

    if (preg_match('/^(?:GROQ_KEY_|GROQ)(\d+)$/i', $envName)) {
        $envKeys[$envName] = [
            'provider' => 'groq',
            'name' => $envName,
            'account_id' => 'groq',
            'api_token' => $trimmed,
        ];

        continue;
    }

    if (! preg_match('/^(?:CF_KEY_|KEY)(\d+)$/i', $envName)) {
        continue;
    }

    // Also allow dropping a raw gsk_ Groq key directly into KEYn without a pipe
    if (! str_contains($trimmed, '|') && ! str_contains($trimmed, ',') && str_starts_with($trimmed, 'gsk_')) {
        $envKeys[$envName] = [
            'provider' => 'groq',
            'name' => $envName,
            'account_id' => 'groq',
            'api_token' => $trimmed,
        ];

        continue;
    }

    $parts = preg_split('/[|,]/', $trimmed, 2);
    if (! is_array($parts) || count($parts) !== 2) {
        continue;
    }

    $accountId = trim($parts[0]);
    $apiToken = trim($parts[1]);

    if ($accountId === '' || $apiToken === '') {
        continue;
    }

    $envKeys[$envName] = [
        'provider' => 'cloudflare',
        'name' => $envName,
        'account_id' => $accountId,
        'api_token' => $apiToken,
    ];
}

uksort($envKeys, 'strnatcasecmp');

return [
    'base_url' => env('CF_AI_BASE_URL', 'https://api.cloudflare.com/client/v4'),

    'groq_base_url' => env('GROQ_BASE_URL', 'https://api.groq.com/openai/v1'),

    'luna_base_url' => env('LUNA_BASE_URL', 'https://api.openai.com/v1'),

    'default_model' => env('CF_AI_DEFAULT_MODEL', '@cf/openai/gpt-oss-120b'),

    'groq_default_model' => env('GROQ_DEFAULT_MODEL', 'openai/gpt-oss-120b'),

    'luna_default_model' => env('LUNA_DEFAULT_MODEL', 'gpt-6-luna'),

    'luna_main_reasoning_effort' => env('LUNA_MAIN_REASONING_EFFORT', 'low'),

    'luna_fast_reasoning_effort' => env('LUNA_FAST_REASONING_EFFORT', 'none'),

    'system1_model' => env('CF_AI_SYSTEM1_MODEL', '@cf/openai/gpt-oss-20b'),

    'groq_system1_model' => env('GROQ_SYSTEM1_MODEL', 'openai/gpt-oss-20b'),

    'adaptive_model_routing_enabled' => filter_var(env('CF_AI_ADAPTIVE_MODEL_ROUTING_ENABLED', true), FILTER_VALIDATE_BOOL),

    'scope_routing_enabled' => filter_var(env('CF_AI_SCOPE_ROUTING_ENABLED', true), FILTER_VALIDATE_BOOL),

    'scope_routing_min_score' => (float) env('CF_AI_SCOPE_ROUTING_MIN_SCORE', 0.35),

    'repair_use_system1' => filter_var(env('CF_AI_REPAIR_USE_SYSTEM1', true), FILTER_VALIDATE_BOOL),

    'model_aliases' => [
        'default' => '@cf/openai/gpt-oss-120b',
        'gpt-oss-120b' => '@cf/openai/gpt-oss-120b',
        'gpt-oss-20b' => '@cf/openai/gpt-oss-20b',
        'gpt-6-luna' => 'gpt-6-luna',
        'luna' => 'gpt-6-luna',
    ],

    'default_reasoning_effort' => env('CF_AI_DEFAULT_REASONING_EFFORT', 'low'),

    'default_max_tokens' => (int) env('CF_AI_DEFAULT_MAX_TOKENS', 2048),

    'timeout' => (int) env('CF_AI_TIMEOUT', 60),

    'max_retries' => (int) env('CF_AI_MAX_RETRIES', 5),

    'cooldown_seconds' => (int) env('CF_AI_COOLDOWN_SECONDS', 60),

    'pool_strategy' => env('CF_AI_POOL_STRATEGY', 'smart_balance'),

    'daily_neurons_per_key' => (int) env('CF_AI_DAILY_NEURONS_PER_KEY', 10000),

    'groq_daily_requests_per_key' => (int) env('GROQ_DAILY_REQUESTS_PER_KEY', 1000),

    'groq_daily_tokens_per_key' => (int) env('GROQ_DAILY_TOKENS_PER_KEY', 200000),

    'luna_daily_requests_per_key' => (int) env('LUNA_DAILY_REQUESTS_PER_KEY', 5000),

    'luna_daily_tokens_per_key' => (int) env('LUNA_DAILY_TOKENS_PER_KEY', 1000000),

    // Prepaid OpenAI Luna budget & exact token pricing (USD -> VND) for transparent admin cost tracking
    'luna_budget_usd' => max((float) env('LUNA_BUDGET_USD', 5.0), 0.01),

    'luna_usd_to_vnd' => max((int) env('LUNA_USD_TO_VND', 25500), 1),

    'luna_price_input_per_1m' => max((float) env('LUNA_PRICE_INPUT_PER_1M', 0.10), 0.0),

    'luna_price_cached_input_per_1m' => max((float) env('LUNA_PRICE_CACHED_INPUT_PER_1M', 0.01), 0.0),

    'luna_price_output_per_1m' => max((float) env('LUNA_PRICE_OUTPUT_PER_1M', 0.50), 0.0),

    'luna_budget_since' => trim((string) env('LUNA_BUDGET_SINCE', '')),

    'groq_max_input_tokens_per_call' => (int) env('GROQ_MAX_INPUT_TOKENS_PER_CALL', 5500),

    'satek_guard_enabled' => filter_var(env('CF_AI_SATEK_GUARD_ENABLED', true), FILTER_VALIDATE_BOOL),

    'tone_warmth_enabled' => filter_var(env('CF_AI_TONE_WARMTH_ENABLED', true), FILTER_VALIDATE_BOOL),

    'tone_warmth_mode' => env('CF_AI_TONE_WARMTH_MODE', 'balanced'),

    'cloud_rag_enabled' => filter_var(env('CF_AI_CLOUD_RAG_ENABLED', true), FILTER_VALIDATE_BOOL),

    'cloud_rag_min_tokens' => (int) env('CF_AI_CLOUD_RAG_MIN_TOKENS', 2800),

    'cloud_rag_max_chunks' => (int) env('CF_AI_CLOUD_RAG_MAX_CHUNKS', 3),

    'cloud_rag_max_qna' => (int) env('CF_AI_CLOUD_RAG_MAX_QNA', 3),

    'cloud_rag_max_chars' => (int) env('CF_AI_CLOUD_RAG_MAX_CHARS', 2500),

    'max_history_messages' => (int) env('CF_AI_MAX_HISTORY_MESSAGES', 6),

    'dense_rag_enabled' => filter_var(env('CF_AI_DENSE_RAG_ENABLED', true), FILTER_VALIDATE_BOOL),

    'embedding_model' => env('CF_AI_EMBEDDING_MODEL', '@cf/baai/bge-m3'),

    'embedding_timeout' => (int) env('CF_AI_EMBEDDING_TIMEOUT', 4),

    // Cross-Encoder Reranker (@cf/baai/bge-reranker-base: 283 neurons / 1M input tokens)
    'reranker_enabled' => filter_var(env('CF_AI_RERANKER_ENABLED', true), FILTER_VALIDATE_BOOL),

    'reranker_model' => env('CF_AI_RERANKER_MODEL', '@cf/baai/bge-reranker-base'),

    'reranker_timeout' => (int) env('CF_AI_RERANKER_TIMEOUT', 2),

    // Unified 1-Call Batch Gatekeeper & Zero-LLM Fast Router
    'fast_router_enabled' => filter_var(env('CF_AI_FAST_ROUTER_ENABLED', true), FILTER_VALIDATE_BOOL),

    'fast_router_chitchat_enabled' => filter_var(env('CF_AI_FAST_ROUTER_CHITCHAT_ENABLED', true), FILTER_VALIDATE_BOOL),

    'fast_router_lead_only_enabled' => filter_var(env('CF_AI_FAST_ROUTER_LEAD_ONLY_ENABLED', true), FILTER_VALIDATE_BOOL),

    'fast_router_qna_direct_enabled' => filter_var(env('CF_AI_FAST_ROUTER_QNA_DIRECT_ENABLED', true), FILTER_VALIDATE_BOOL),

    'fast_router_offtopic_enabled' => filter_var(env('CF_AI_FAST_ROUTER_OFFTOPIC_ENABLED', false), FILTER_VALIDATE_BOOL),

    'fast_router_handoff_enabled' => filter_var(env('CF_AI_FAST_ROUTER_HANDOFF_ENABLED', true), FILTER_VALIDATE_BOOL),

    'fast_router_qna_threshold' => (float) env('CF_AI_FAST_ROUTER_QNA_THRESHOLD', 0.84),

    'fast_router_qna_margin' => (float) env('CF_AI_FAST_ROUTER_QNA_MARGIN', 0.10),

    'fast_router_max_batch_files' => (int) env('CF_AI_FAST_ROUTER_MAX_BATCH_FILES', 20),

    'fast_router_max_batch_qna' => (int) env('CF_AI_FAST_ROUTER_MAX_BATCH_QNA', 18),

    'fast_router_max_batch_cache' => (int) env('CF_AI_FAST_ROUTER_MAX_BATCH_CACHE', 10),

    // File-Level Pruning & Chunk-Level Cross-Encoder Reranking inside Cloud RAG
    'rag_file_pruning_enabled' => filter_var(env('CF_AI_RAG_FILE_PRUNING_ENABLED', true), FILTER_VALIDATE_BOOL),

    'rag_file_pruning_max_files' => (int) env('CF_AI_RAG_FILE_PRUNING_MAX_FILES', 3),

    'rag_file_pruning_min_score' => (float) env('CF_AI_RAG_FILE_PRUNING_MIN_SCORE', 0.35),

    'rag_reranker_enabled' => filter_var(env('CF_AI_RAG_RERANKER_ENABLED', true), FILTER_VALIDATE_BOOL),

    'rag_reranker_candidates' => (int) env('CF_AI_RAG_RERANKER_CANDIDATES', 10),

    'rag_skip_dense_on_exact_sku' => filter_var(env('CF_AI_RAG_SKIP_DENSE_ON_EXACT_SKU', true), FILTER_VALIDATE_BOOL),

    // Semantic FAQ Cache Promotion (Gray-zone token similarity 0.45..minSimilarity)
    'faq_cache_reranker_enabled' => filter_var(env('CF_AI_FAQ_CACHE_RERANKER_ENABLED', true), FILTER_VALIDATE_BOOL),

    'faq_cache_reranker_threshold' => (float) env('CF_AI_FAQ_CACHE_RERANKER_THRESHOLD', 0.86),

    'hallucination_guard_enabled' => filter_var(env('CF_AI_HALLUCINATION_GUARD_ENABLED', true), FILTER_VALIDATE_BOOL),

    'output_quality_guard_enabled' => filter_var(env('CF_AI_OUTPUT_QUALITY_GUARD_ENABLED', true), FILTER_VALIDATE_BOOL),

    'query_normalizer_enabled' => filter_var(env('CF_AI_QUERY_NORMALIZER_ENABLED', true), FILTER_VALIDATE_BOOL),

    'query_normalizer_timeout' => (int) env('CF_AI_QUERY_NORMALIZER_TIMEOUT', 5),

    'hallucination_auto_repair' => filter_var(env('CF_AI_HALLUCINATION_AUTO_REPAIR', true), FILTER_VALIDATE_BOOL),

    'language_consistency_guard' => filter_var(env('CF_AI_LANGUAGE_CONSISTENCY_GUARD', true), FILTER_VALIDATE_BOOL),

    'filter_fake_phones' => filter_var(env('CF_AI_FILTER_FAKE_PHONES', true), FILTER_VALIDATE_BOOL),

    'fast_path_injection_shield' => filter_var(env('CF_AI_FAST_PATH_INJECTION_SHIELD', true), FILTER_VALIDATE_BOOL),

    'max_user_message_chars' => (int) env('CF_AI_MAX_USER_MESSAGE_CHARS', 1500),

    'text_only_media_guard' => filter_var(env('CF_AI_TEXT_ONLY_MEDIA_GUARD', true), FILTER_VALIDATE_BOOL),

    'rate_limit_enabled' => filter_var(env('CF_AI_RATE_LIMIT_ENABLED', true), FILTER_VALIDATE_BOOL),

    'rate_limit_10s' => (int) env('CF_AI_RATE_LIMIT_10S', 6),

    'rate_limit_60s' => (int) env('CF_AI_RATE_LIMIT_60S', 20),

    'abuse_burst_shield' => filter_var(env('CF_AI_ABUSE_BURST_SHIELD', true), FILTER_VALIDATE_BOOL),

    'abuse_duplicate_limit_per_min' => (int) env('CF_AI_ABUSE_DUPLICATE_LIMIT_PER_MIN', 8),

    'faq_cache_enabled' => filter_var(env('CF_AI_FAQ_CACHE_ENABLED', true), FILTER_VALIDATE_BOOL),

    'faq_cache_ttl_days' => (int) env('CF_AI_FAQ_CACHE_TTL_DAYS', 7),

    'faq_cache_min_similarity' => (float) env('CF_AI_FAQ_CACHE_MIN_SIMILARITY', 0.88),

    'faq_cache_max_rows' => (int) env('CF_AI_FAQ_CACHE_MAX_ROWS', 5000),

    // Zero-cron Lazy DB Maintenance (runs in post-response defer behind a cache lock)
    'auto_maintenance_enabled' => filter_var(env('CF_AI_AUTO_MAINTENANCE_ENABLED', true), FILTER_VALIDATE_BOOL),

    'maintenance_interval_seconds' => (int) env('CF_AI_MAINTENANCE_INTERVAL_SECONDS', 21600),

    'embedding_ttl_days' => (int) env('CF_AI_EMBEDDING_TTL_DAYS', 30),

    'embedding_max_rows' => (int) env('CF_AI_EMBEDDING_MAX_ROWS', 10000),

    'request_log_ttl_days' => (int) env('CF_AI_REQUEST_LOG_TTL_DAYS', 30),

    'request_log_max_rows' => (int) env('CF_AI_REQUEST_LOG_MAX_ROWS', 15000),

    'log_requests' => filter_var(env('CF_AI_LOG_REQUESTS', true), FILTER_VALIDATE_BOOL),

    'log_content' => filter_var(env('CF_AI_LOG_CONTENT', true), FILTER_VALIDATE_BOOL),

    'cache_store' => env('CF_AI_KEY_POOL_CACHE_STORE') ?: null,

    'env_keys' => array_values($envKeys),
];
