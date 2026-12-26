<?php

declare(strict_types=1);

namespace App\Services\Ml\Domains;

use App\Models\Journal;
use App\Models\User;
use App\Services\Ml\FeatureStore;
use App\Services\Ml\MlConfiguration;
use App\Services\Ml\MlEngine;

/**
 * Phase 7: Bridges trained ML models with What-If simulations and next-day forecasts.
 * Strictly distinguishes model-based observational projections from causal effects.
 */
final readonly class SimulationMlBridge
{
    public function __construct(
        private MlEngine $engine = new MlEngine(),
        private MlConfiguration $config = new MlConfiguration(),
        private FeatureStore $featureStore = new FeatureStore(),
    ) {}

    /**
     * Run paired counterfactual inference (baseline vs modified features) without mutating journal state.
     *
     * @param  array<string, mixed>  $baselineFeatures
     * @param  array<string, mixed>  $modifiedFeatures
     * @return array<string, mixed>
     */
    public function projectWhatIf(
        Journal $journal,
        User $owner,
        string $modelKey,
        array $baselineFeatures,
        array $modifiedFeatures,
    ): array {
        if (!$this->config->isEnabledForJournal($journal)) {
            return ['ok' => false, 'status' => 'disabled', 'message' => 'ML Engine is disabled.'];
        }

        $base = $this->engine->infer($journal, $owner, $modelKey, $baselineFeatures, null, false);
        if (!$base['ok']) {
            return $base;
        }

        $mod = $this->engine->infer($journal, $owner, $modelKey, array_merge($baselineFeatures, $modifiedFeatures), null, false);
        if (!$mod['ok']) {
            return $mod;
        }

        $baseVal = is_numeric($base['predicted_value'] ?? null) ? (float) $base['predicted_value'] : null;
        $modVal = is_numeric($mod['predicted_value'] ?? null) ? (float) $mod['predicted_value'] : null;

        return [
            'ok' => true,
            'model_key' => $modelKey,
            'model_version' => $base['version'] ?? null,
            'projection_type' => 'ml_model_projection',
            'baseline_prediction' => $baseVal,
            'modified_prediction' => $modVal,
            'delta' => ($baseVal !== null && $modVal !== null) ? round($modVal - $baseVal, 4) : null,
            'uncertainty_low' => $mod['uncertainty_low'] ?? null,
            'uncertainty_high' => $mod['uncertainty_high'] ?? null,
            'feature_importances' => $mod['feature_importances'] ?? [],
            'disclaimer' => 'Model-based observational projection — association does not prove causation.',
        ];
    }

    /**
     * Persist next-day forecasts for active forecasting models using strictly past features.
     *
     * @return array<string, mixed>
     */
    public function generateLatestForecasts(Journal $journal, User $owner): array
    {
        if (!$this->config->isEnabledForJournal($journal)) {
            return ['enabled' => false, 'forecasts' => []];
        }

        $matrix = $this->featureStore->buildDailyMatrix($journal, null, null, $this->config->allowSensitiveFeatures($journal), 60);
        if ($matrix['rows'] === []) {
            return ['enabled' => true, 'forecasts' => []];
        }

        $latest = $matrix['rows'][count($matrix['rows']) - 1];
        $tomorrow = now()->addDay()->toDateString();
        $forecasts = [];

        foreach (['mood_forecaster', 'energy_forecaster'] as $key) {
            $res = $this->engine->infer($journal, $owner, $key, $latest, $tomorrow, true);
            if ($res['ok']) {
                $forecasts[$key] = $res;
            }
        }

        return ['enabled' => true, 'target_date' => $tomorrow, 'forecasts' => $forecasts];
    }
}
