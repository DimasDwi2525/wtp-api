<?php

return [
    'api_key' => env('OPENAI_API_KEY'),
    'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    'analysis_model' => env('OPENAI_ANALYSIS_MODEL', 'gpt-5.4-mini'),
    'critical_model' => env('OPENAI_CRITICAL_MODEL', 'gpt-5.4'),
    'analysis_max_events' => (int) env('OPENAI_ANALYSIS_MAX_EVENTS', 50),
    'analysis_max_log_rows' => (int) env('OPENAI_ANALYSIS_MAX_LOG_ROWS', 200),
    'analysis_retry_max' => (int) env('OPENAI_ANALYSIS_RETRY_MAX', 3),
    'timeout' => (int) env('OPENAI_TIMEOUT', 120),
];
