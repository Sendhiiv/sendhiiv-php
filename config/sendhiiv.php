<?php

return [
    // Your API key: sh_live_… to send, sh_test_… to run every check without
    // sending. Create one under API keys in the Sendhiiv dashboard.
    'api_key' => env('SENDHIIV_API_KEY'),

    // Leave as is unless Sendhiiv support tells you otherwise.
    'base_url' => env('SENDHIIV_BASE_URL', 'https://api.sendhiiv.com/api/v1'),

    'timeout_ms' => (int) env('SENDHIIV_TIMEOUT_MS', 30000),

    // Retries for rate limits (429), and for reads, SMS and Verify on
    // network errors. Email sends are never retried in a way that could
    // send twice.
    'max_retries' => (int) env('SENDHIIV_MAX_RETRIES', 2),
];
