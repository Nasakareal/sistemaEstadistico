<?php

return [
    'consolidation' => [
        // hybrid: actividad_fotos con fallback legacy. canonical: nunca lee el
        // padre. legacy permite reversión inmediata durante el canario.
        'read_mode' => env('ACTIVIDAD_FOTOS_READ_MODE', 'hybrid'),
        'dual_write_enabled' => filter_var(env('ACTIVIDAD_FOTOS_DUAL_WRITE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'legacy_pipeline_enabled' => filter_var(env('ACTIVIDAD_FOTOS_LEGACY_PIPELINE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'legacy_aliases_enabled' => filter_var(env('ACTIVIDAD_FOTOS_LEGACY_ALIASES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'limit' => (int) env('ACTIVIDAD_FOTOS_CONSOLIDATION_LIMIT', 50),
    ],
    'verification' => [
        'enabled' => filter_var(env('ACTIVIDAD_FOTOS_VERIFICATION_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'limit' => (int) env('ACTIVIDAD_FOTOS_VERIFICATION_LIMIT', 20),
        'max_operations' => (int) env('ACTIVIDAD_FOTOS_VERIFICATION_MAX_OPERATIONS', 20),
        'max_download_bytes' => (int) env('ACTIVIDAD_FOTOS_VERIFICATION_MAX_DOWNLOAD_BYTES', 20971520),
        'repair_metadata' => filter_var(env('ACTIVIDAD_FOTOS_VERIFICATION_REPAIR_METADATA', false), FILTER_VALIDATE_BOOLEAN),
        'schedule_time' => env('ACTIVIDAD_FOTOS_VERIFICATION_SCHEDULE_TIME', '06:10'),
    ],
    'pipeline' => [
        'enabled' => filter_var(env('ACTIVIDAD_FOTOS_PIPELINE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'limit' => (int) env('ACTIVIDAD_FOTOS_PIPELINE_LIMIT', 50),
        'max_seconds' => (int) env('ACTIVIDAD_FOTOS_PIPELINE_MAX_SECONDS', 180),
        'memory_mb' => (int) env('ACTIVIDAD_FOTOS_PIPELINE_MEMORY_MB', 192),
        'lock_seconds' => (int) env('ACTIVIDAD_FOTOS_PIPELINE_LOCK_SECONDS', 900),
        'cache_store' => env('ACTIVIDAD_FOTOS_PIPELINE_CACHE_STORE'),
        'schedule_time' => env('ACTIVIDAD_FOTOS_PIPELINE_SCHEDULE_TIME', '05:30'),
        'backoff_base_minutes' => (int) env('ACTIVIDAD_FOTOS_BACKOFF_BASE_MINUTES', 15),
        'backoff_max_minutes' => (int) env('ACTIVIDAD_FOTOS_BACKOFF_MAX_MINUTES', 1440),
    ],
    'cleanup' => [
        'enabled' => filter_var(env('ACTIVIDAD_FOTOS_CLEANUP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'limit' => (int) env('ACTIVIDAD_FOTOS_CLEANUP_LIMIT', 25),
        'zip_limit' => (int) env('ACTIVIDAD_FOTOS_CLEANUP_ZIP_LIMIT', 5),
        'pdf_cache_ttl_hours' => (int) env('ACTIVIDAD_FOTOS_PDF_CACHE_TTL_HOURS', 48),
        'pdf_cache_limit' => (int) env('ACTIVIDAD_FOTOS_PDF_CACHE_LIMIT', 100),
    ],
];
