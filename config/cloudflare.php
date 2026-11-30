<?php

$envKeys = [];
$rawEnv = array_merge($_SERVER, $_ENV);

foreach ($rawEnv as $envName => $rawValue) {
    if (! is_string($envName) || ! is_string($rawValue)) {
        continue;
    }

    if (! preg_match('/^(?:CF_KEY_|KEY)(\d+)$/i', $envName)) {
        continue;
    }

    $trimmed = trim($rawValue);
    if ($trimmed === '') {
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
        'name' => $envName,
        'account_id' => $accountId,
        'api_token' => $apiToken,
    ];
}

uksort($envKeys, 'strnatcasecmp');

return [
    'base_url' => env('CF_AI_BASE_URL', 'https://api.cloudflare.com/client/v4'),

    'default_model' => env('CF_AI_DEFAULT_MODEL', '@cf/openai/gpt-oss-120b'),

    'model_aliases' => [
        'default' => '@cf/openai/gpt-oss-120b',
        'gpt-oss-120b' => '@cf/openai/gpt-oss-120b',
        'gpt-oss-20b' => '@cf/openai/gpt-oss-20b',
    ],

    'default_reasoning_effort' => env('CF_AI_DEFAULT_REASONING_EFFORT', 'low'),

    'timeout' => (int) env('CF_AI_TIMEOUT', 60),

    'max_retries' => (int) env('CF_AI_MAX_RETRIES', 3),

    'cooldown_seconds' => (int) env('CF_AI_COOLDOWN_SECONDS', 60),

    'pool_strategy' => env('CF_AI_POOL_STRATEGY', 'least_neurons'),

    'daily_neurons_per_key' => (int) env('CF_AI_DAILY_NEURONS_PER_KEY', 10000),

    'log_requests' => filter_var(env('CF_AI_LOG_REQUESTS', true), FILTER_VALIDATE_BOOL),

    'log_content' => filter_var(env('CF_AI_LOG_CONTENT', true), FILTER_VALIDATE_BOOL),

    'cache_store' => env('CF_AI_KEY_POOL_CACHE_STORE') ?: null,

    'env_keys' => array_values($envKeys),
];
