<?php

declare(strict_types=1);

namespace App\Services\Ml;

use App\Models\Journal;

/**
 * Resolves global and per-journal ML configuration, kill switches, and local hardware profile.
 */
final class MlConfiguration
{
    public function isGloballyEnabled(): bool
    {
        return (bool) config('ml.enabled', true);
    }

    public function isEnabledForJournal(?Journal $journal): bool
    {
        if (!$this->isGloballyEnabled()) {
            return false;
        }

        if ($journal === null) {
            return true;
        }

        return (bool) ($journal->ml_enabled ?? true);
    }

    public function allowSensitiveFeatures(Journal $journal): bool
    {
        $settings = is_array($journal->ml_settings) ? $journal->ml_settings : [];

        return (bool) ($settings['allow_sensitive_features'] ?? config('ml.allow_sensitive_features_default', false));
    }

    public function runtime(): string
    {
        return (string) config('ml.runtime', 'native_php');
    }

    public function maxTrainingRows(): int
    {
        return max(50, (int) config('ml.max_training_rows', 5000));
    }

    public function temporalValidationRatio(): float
    {
        $ratio = (float) config('ml.temporal_validation_ratio', 0.20);

        return max(0.10, min(0.40, $ratio));
    }

    public function driftMaeIncreaseThreshold(): float
    {
        return max(0.05, (float) config('ml.drift_mae_increase_threshold', 0.25));
    }

    public function retrainMinNewRows(): int
    {
        return max(5, (int) config('ml.retrain_min_new_rows', 14));
    }

    /**
     * @return array<string, mixed>
     */
    public function hardwareProfile(): array
    {
        return [
            'runtime' => $this->runtime(),
            'cpu_only' => !(bool) config('ml.gpu_enabled', false),
            'gpu_enabled' => (bool) config('ml.gpu_enabled', false),
            'max_cpu_threads' => (int) config('ml.max_cpu_threads', 2),
            'max_training_rows' => $this->maxTrainingRows(),
            'inference_timeout_ms' => (int) config('ml.inference_timeout_ms', 3000),
            'model_cache_size' => (int) config('ml.model_cache_size', 8),
            'php_version' => PHP_VERSION,
        ];
    }
}
