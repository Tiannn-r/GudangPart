<?php

return [
    'fa_pull_enabled' => filter_var(env('FA_PULL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'delta_interval_minutes' => (int) env('FA_PULL_DELTA_INTERVAL_MINUTES', 5),
    'manual_cooldown_seconds' => (int) env('FA_PULL_MANUAL_COOLDOWN_SECONDS', 90),
    'chunk_size' => (int) env('FA_PULL_CHUNK_SIZE', 500),
    'chunk_sleep_ms' => (int) env('FA_PULL_CHUNK_SLEEP_MS', 150),
    'query_timeout' => (int) env('FA_PULL_QUERY_TIMEOUT', 5),
    'max_change_count' => (int) env('FA_PULL_MAX_CHANGE_COUNT', 500),
    'max_change_percent' => (float) env('FA_PULL_MAX_CHANGE_PERCENT', 10),
];
