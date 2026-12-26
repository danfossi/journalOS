<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\IntelligencePredictionRecord;
use App\Models\Journal;
use App\Services\Intelligence\KnowledgeValidationService;
use App\Services\Ml\ContinuousLearningService;
use App\Services\OwnerIntelligence\LifePatternDiscoveryService;
use App\Services\OwnerIntelligence\PredictiveIntelligenceService;
use Illuminate\Console\Command;

final class RunPredictiveIntelligenceCommand extends Command
{
    protected $signature = 'journalos:run-predictive-intelligence
        {--journal-id= : Restrict execution to a single journal ID}
        {--horizon=medium : Forecast horizon (short|medium|long)}
        {--skip-predictions : Skip generating new forecasts}
        {--retrain-ml : Retrain eligible ML models passing baseline gates}';

    protected $description = 'Run incremental knowledge validation, life pattern discovery, prediction evaluation, and optional ML maintenance without external LLM calls.';

    public function handle(
        KnowledgeValidationService $validationService,
        LifePatternDiscoveryService $patternService,
        PredictiveIntelligenceService $predictionService,
        ContinuousLearningService $mlLearning,
    ): int {
        $journalIdOption = $this->option('journal-id');
        $rawHorizon = $this->option('horizon');
        $horizon = is_string($rawHorizon) && in_array($rawHorizon, ['short', 'medium', 'long'], true)
            ? $rawHorizon
            : 'medium';
        $skipPredictions = (bool) $this->option('skip-predictions');

        $query = Journal::query()->with('user');
        if ($journalIdOption !== null && is_numeric($journalIdOption)) {
            $query->whereKey((int) $journalIdOption);
        }

        $processed = 0;
        foreach ($query->get() as $journal) {
            $owner = $journal->user;
            if ($owner === null) {
                continue;
            }

            $val = $validationService->scan($journal, $owner);
            $pat = $patternService->discover($journal, $owner);
            $eval = $predictionService->evaluateMaturedPredictions($journal, $owner);

            $generatedCount = 0;
            if (!$skipPredictions) {
                $hasRecent = IntelligencePredictionRecord::query()
                    ->where('journal_id', $journal->id)
                    ->where('horizon_type', $horizon)
                    ->where('predicted_at', '>=', now()->subDays(7))
                    ->exists();

                if (!$hasRecent) {
                    $generatedCount = $predictionService->generateForecasts($journal, $owner, $horizon)->count();
                }
            }

            $mlRes = $mlLearning->runMaintenanceCycle($journal, $owner, (bool) $this->option('retrain-ml'));

            $processed++;
            $this->info(sprintf(
                'Journal #%d: open_issues=%d discovered=%d evaluated=%d generated=%d ml_eval=%d ml_retrained=%d',
                $journal->id,
                $val['open_issues_count'],
                $pat['discovered_count'],
                $eval['evaluated'],
                $generatedCount,
                $mlRes['evaluated'],
                count($mlRes['retrained']),
            ));
        }

        $this->info("Completed predictive intelligence maintenance for {$processed} journal(s).");

        return self::SUCCESS;
    }
}
