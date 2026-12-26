<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('ML_ENABLED', true),
    'runtime' => (string) env('ML_RUNTIME', 'native_php'),
    'gpu_enabled' => (bool) env('ML_GPU_ENABLED', false),
    'artifact_disk' => (string) env('ML_ARTIFACT_DISK', 'local'),
    'artifact_dir' => (string) env('ML_ARTIFACT_DIR', 'private/ml_artifacts'),
    'max_training_rows' => (int) env('ML_MAX_TRAINING_ROWS', 5000),
    'max_cpu_threads' => (int) env('ML_MAX_CPU_THREADS', 2),
    'inference_timeout_ms' => (int) env('ML_INFERENCE_TIMEOUT_MS', 3000),
    'model_cache_size' => (int) env('ML_MODEL_CACHE_SIZE', 8),
    'default_min_samples' => 30,
    'temporal_validation_ratio' => 0.20,
    'drift_mae_increase_threshold' => 0.25,
    'retrain_min_new_rows' => 14,
    'allow_sensitive_features_default' => false,
];
