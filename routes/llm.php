<?php

declare(strict_types=1);

use App\Http\Controllers\Llm;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:60,1', 'journal.llm'])->group(function (): void {
    Route::match(['get', 'post', 'delete'], 'llm/{accessKey}/mcp', [Llm\McpController::class, 'handle'])
        ->name('llm.mcp');

    Route::get('llm/{accessKey}/search', [Llm\JournalSearchController::class, 'index'])
        ->name('llm.journal.search');
    Route::get('llm/{accessKey}/timeline', [Llm\JournalTimelineController::class, 'index'])
        ->name('llm.journal.timeline');
    Route::get('llm/{accessKey}/stats', [Llm\JournalStatsController::class, 'show'])
        ->name('llm.journal.stats');
    Route::get('llm/{accessKey}/assertions', [Llm\JournalIntelligenceFoundationController::class, 'indexAssertions'])
        ->name('llm.journal.assertions.index');
    Route::get('llm/{accessKey}/events', [Llm\JournalIntelligenceFoundationController::class, 'indexEvents'])
        ->name('llm.journal.events.index');
    Route::get('llm/{accessKey}/entities', [Llm\JournalIntelligenceFoundationController::class, 'indexEntities'])
        ->name('llm.journal.entities.index');
    Route::get('llm/{accessKey}/tracking/health-metrics', [Llm\JournalTrackingController::class, 'indexHealthMetrics'])
        ->name('llm.journal.tracking.health-metrics.index');
    Route::get('llm/{accessKey}/tracking/nutrition', [Llm\JournalTrackingController::class, 'indexNutrition'])
        ->name('llm.journal.tracking.nutrition.index');
    Route::get('llm/{accessKey}/tracking/social-interactions', [Llm\JournalTrackingController::class, 'indexSocialInteractions'])
        ->name('llm.journal.tracking.social-interactions.index');
    Route::get('llm/{accessKey}/tracking/finance/transactions', [Llm\JournalTrackingController::class, 'indexTransactions'])
        ->name('llm.journal.tracking.finance.transactions.index');
    Route::get('llm/{accessKey}/goals', [Llm\JournalTrackingController::class, 'indexGoals'])
        ->name('llm.journal.goals.index');
    Route::post('llm/{accessKey}/intelligence', [Llm\JournalIntelligenceQueryController::class, 'query'])
        ->name('llm.journal.intelligence.query');
    Route::get('llm/{accessKey}/reports', [Llm\JournalReportController::class, 'index'])
        ->name('llm.journal.reports.index');
    Route::get('llm/{accessKey}/reports/{report}/versions/{version}', [Llm\JournalReportController::class, 'showVersion'])
        ->whereNumber(['report', 'version'])
        ->name('llm.journal.reports.versions.show');

    // PLIS endpoints (Knowledge Graph, Life Impacts, Decisions, Media, Finance, AI Memory, Insights, Simulation)
    Route::get('llm/{accessKey}/graph', [Llm\JournalPlisController::class, 'graph'])->name('llm.journal.graph');
    Route::get('llm/{accessKey}/people', [Llm\JournalPeopleLlmController::class, 'index'])->name('llm.journal.people.index');
    Route::get('llm/{accessKey}/people/{person}', [Llm\JournalPeopleLlmController::class, 'show'])->name('llm.journal.people.show');
    Route::get('llm/{accessKey}/impacts', [Llm\JournalPlisController::class, 'impacts'])->name('llm.journal.impacts');
    Route::get('llm/{accessKey}/decisions', [Llm\JournalPlisController::class, 'decisions'])->name('llm.journal.decisions.index');
    Route::get('llm/{accessKey}/media', [Llm\JournalPlisController::class, 'media'])->name('llm.journal.media.index');
    Route::get('llm/{accessKey}/finance', [Llm\JournalPlisController::class, 'finance'])->name('llm.journal.finance');
    Route::get('llm/{accessKey}/memories', [Llm\JournalPlisController::class, 'memories'])->name('llm.journal.memories');
    Route::get('llm/{accessKey}/insights', [Llm\JournalPlisController::class, 'insights'])->name('llm.journal.insights');
    Route::post('llm/{accessKey}/simulate', [Llm\JournalPlisController::class, 'simulate'])->name('llm.journal.simulate');
    Route::get('llm/{accessKey}/mobile/raw-evidence', [Llm\JournalPlisController::class, 'rawMobileEvidence'])->name('llm.journal.mobile.raw-evidence');
    Route::get('llm/{accessKey}/evidence', [Llm\JournalPlisController::class, 'indexRawEvidence'])->name('llm.journal.evidence.index');
    Route::get('llm/{accessKey}/attachments', [Llm\JournalAttachmentLlmController::class, 'index'])->name('llm.journal.attachments.index');
    Route::get('llm/{accessKey}/attachments/{attachment}', [Llm\JournalAttachmentLlmController::class, 'show'])->whereNumber('attachment')->name('llm.journal.attachments.show');
    Route::get('llm/{accessKey}/owner-intelligence', [Llm\JournalPlisController::class, 'ownerIntelligence'])->name('llm.journal.owner-intelligence');
    Route::get('llm/{accessKey}/quality', [Llm\JournalPlisController::class, 'quality'])->name('llm.journal.quality');
    Route::get('llm/{accessKey}/patterns', [Llm\JournalPlisController::class, 'patterns'])->name('llm.journal.patterns');
    Route::get('llm/{accessKey}/evolution', [Llm\JournalPlisController::class, 'evolution'])->name('llm.journal.evolution');
    Route::get('llm/{accessKey}/predictions', [Llm\JournalPlisController::class, 'predictions'])->name('llm.journal.predictions');
    Route::get('llm/{accessKey}/behavioral', [Llm\JournalPlisController::class, 'behavioral'])->name('llm.journal.behavioral');
    Route::get('llm/{accessKey}/decisions/analysis', [Llm\JournalPlisController::class, 'decisionAnalysis'])->name('llm.journal.decisions.analysis');
    Route::get('llm/{accessKey}/scenarios', [Llm\JournalPlisController::class, 'scenarios'])->name('llm.journal.scenarios.index');
    Route::get('llm/{accessKey}/scenarios/compare', [Llm\JournalPlisController::class, 'compareScenarios'])->name('llm.journal.scenarios.compare');
    Route::get('llm/{accessKey}/self-analysis', [Llm\JournalPlisController::class, 'selfAnalysis'])->name('llm.journal.self-analysis.index');
    Route::get('llm/{accessKey}/self-analysis/compare', [Llm\JournalPlisController::class, 'compareSelfAnalysis'])->name('llm.journal.self-analysis.compare');
    Route::get('llm/{accessKey}/ml/status', [Llm\JournalPlisController::class, 'mlStatus'])->name('llm.journal.ml.status');
    Route::get('llm/{accessKey}/ml/models', [Llm\JournalPlisController::class, 'mlModels'])->name('llm.journal.ml.models');
    Route::get('llm/{accessKey}/ml/predictions', [Llm\JournalPlisController::class, 'mlPredictions'])->name('llm.journal.ml.predictions');
    Route::get('llm/{accessKey}/ml/overlay', [Llm\JournalPlisController::class, 'mlOverlay'])->name('llm.journal.ml.overlay');
    Route::get('llm/{accessKey}/recommendations', [Llm\JournalPlisController::class, 'recommendations'])->name('llm.journal.recommendations');

    Route::get('llm/{accessKey}', [Llm\JournalSchemaController::class, 'show'])
        ->name('llm.journal.schema');

    Route::get('llm/{accessKey}/{year}/{month}/{day}', [Llm\JournalEntryController::class, 'show'])
        ->whereNumber(['year', 'month', 'day'])
        ->name('llm.journal.entry.show');
    Route::get('llm/{accessKey}/{year}/{month}', [Llm\JournalEntryMonthController::class, 'index'])
        ->whereNumber(['year', 'month'])
        ->name('llm.journal.month.show');
    Route::get('llm/{accessKey}/{year}', [Llm\JournalEntryYearController::class, 'index'])
        ->whereNumber('year')
        ->name('llm.journal.year.show');
});

Route::middleware(['throttle:60,1', 'journal.llm:write'])->group(function (): void {
    Route::post('llm/{accessKey}/bulk', [Llm\JournalBulkController::class, 'store'])
        ->name('llm.journal.bulk');
    Route::post('llm/{accessKey}/assertions', [Llm\JournalIntelligenceFoundationController::class, 'storeAssertion'])
        ->name('llm.journal.assertions.store');
    Route::put('llm/{accessKey}/assertions/{assertion}', [Llm\JournalIntelligenceFoundationController::class, 'updateAssertion'])
        ->whereNumber('assertion')
        ->name('llm.journal.assertions.update');
    Route::post('llm/{accessKey}/events', [Llm\JournalIntelligenceFoundationController::class, 'storeEvent'])
        ->name('llm.journal.events.store');
    Route::post('llm/{accessKey}/events/merge', [Llm\JournalIntelligenceFoundationController::class, 'mergeEvents'])
        ->name('llm.journal.events.merge');
    Route::post('llm/{accessKey}/entities/merge', [Llm\JournalIntelligenceFoundationController::class, 'mergeEntities'])
        ->name('llm.journal.entities.merge');
    Route::post('llm/{accessKey}/sources/{source}/invalidate', [Llm\JournalIntelligenceFoundationController::class, 'invalidateSource'])
        ->whereNumber('source')
        ->name('llm.journal.sources.invalidate');
    Route::post('llm/{accessKey}/tracking/health-metrics', [Llm\JournalTrackingController::class, 'storeHealthMetric'])
        ->name('llm.journal.tracking.health-metrics.store');
    Route::post('llm/{accessKey}/tracking/nutrition', [Llm\JournalTrackingController::class, 'storeNutrition'])
        ->name('llm.journal.tracking.nutrition.store');
    Route::post('llm/{accessKey}/tracking/social-interactions', [Llm\JournalTrackingController::class, 'storeSocialInteraction'])
        ->name('llm.journal.tracking.social-interactions.store');
    Route::post('llm/{accessKey}/tracking/finance/transactions', [Llm\JournalTrackingController::class, 'storeTransaction'])
        ->name('llm.journal.tracking.finance.transactions.store');
    Route::post('llm/{accessKey}/tracking/digital-activity', [Llm\JournalTrackingController::class, 'storeDigitalActivity'])
        ->name('llm.journal.tracking.digital-activity.store');
    Route::post('llm/{accessKey}/goals', [Llm\JournalTrackingController::class, 'storeGoal'])
        ->name('llm.journal.goals.store');
    Route::post('llm/{accessKey}/goals/{goal}/progress', [Llm\JournalTrackingController::class, 'storeGoalProgress'])
        ->whereNumber('goal')
        ->name('llm.journal.goals.progress.store');
    Route::post('llm/{accessKey}/reports', [Llm\JournalReportController::class, 'store'])
        ->name('llm.journal.reports.store');
    Route::post('llm/{accessKey}/reports/{report}/regenerate', [Llm\JournalReportController::class, 'regenerate'])
        ->whereNumber('report')
        ->name('llm.journal.reports.regenerate');
    Route::delete('llm/{accessKey}/reports/{report}', [Llm\JournalReportController::class, 'destroy'])
        ->whereNumber('report')
        ->name('llm.journal.reports.destroy');

    Route::post('llm/{accessKey}/graph/edges', [Llm\JournalPlisController::class, 'storeGraphEdge'])
        ->name('llm.journal.graph.edges.store');
    Route::match(['post', 'put'], 'llm/{accessKey}/people', [Llm\JournalPeopleLlmController::class, 'upsert'])
        ->name('llm.journal.people.upsert');
    Route::match(['put', 'post'], 'llm/{accessKey}/people/{person}', [Llm\JournalPeopleLlmController::class, 'upsert'])
        ->name('llm.journal.people.update');
    Route::post('llm/{accessKey}/decisions', [Llm\JournalPlisController::class, 'storeDecision'])
        ->name('llm.journal.decisions.store');
    Route::post('llm/{accessKey}/decisions/{decision}/review', [Llm\JournalPlisController::class, 'reviewDecision'])
        ->whereNumber('decision')
        ->name('llm.journal.decisions.review');
    Route::post('llm/{accessKey}/media', [Llm\JournalPlisController::class, 'storeMedia'])
        ->name('llm.journal.media.store');
    Route::post('llm/{accessKey}/mobile/syntheses', [Llm\JournalPlisController::class, 'storeMobileSynthesis'])
        ->name('llm.journal.mobile.syntheses.store');
    Route::post('llm/{accessKey}/mobile/synthesize', [Llm\JournalPlisController::class, 'triggerAiMobileSynthesis'])
        ->name('llm.journal.mobile.synthesize');
    Route::post('llm/{accessKey}/evidence', [Llm\JournalPlisController::class, 'storeRawEvidence'])
        ->name('llm.journal.evidence.store');
    Route::post('llm/{accessKey}/attachments', [Llm\JournalAttachmentLlmController::class, 'store'])
        ->name('llm.journal.attachments.store');
    Route::post('llm/{accessKey}/quality/scan', [Llm\JournalPlisController::class, 'scanQuality'])
        ->name('llm.journal.quality.scan');
    Route::post('llm/{accessKey}/quality/issues/{issue}/resolve', [Llm\JournalPlisController::class, 'resolveQualityIssue'])
        ->whereNumber('issue')
        ->name('llm.journal.quality.issues.resolve');
    Route::post('llm/{accessKey}/patterns/discover', [Llm\JournalPlisController::class, 'discoverPatterns'])
        ->name('llm.journal.patterns.discover');
    Route::post('llm/{accessKey}/patterns/{pattern}/status', [Llm\JournalPlisController::class, 'updatePatternStatus'])
        ->whereNumber('pattern')
        ->name('llm.journal.patterns.status');
    Route::post('llm/{accessKey}/evolution/snapshot', [Llm\JournalPlisController::class, 'captureEvolutionSnapshot'])
        ->name('llm.journal.evolution.snapshot');
    Route::post('llm/{accessKey}/evolution/beliefs', [Llm\JournalPlisController::class, 'storeBelief'])
        ->name('llm.journal.evolution.beliefs.store');
    Route::post('llm/{accessKey}/predictions/generate', [Llm\JournalPlisController::class, 'generatePredictions'])
        ->name('llm.journal.predictions.generate');
    Route::post('llm/{accessKey}/predictions/evaluate', [Llm\JournalPlisController::class, 'evaluatePredictions'])
        ->name('llm.journal.predictions.evaluate');
    Route::post('llm/{accessKey}/behavioral/analyze', [Llm\JournalPlisController::class, 'analyzeBehavioral'])
        ->name('llm.journal.behavioral.analyze');
    Route::post('llm/{accessKey}/scenarios', [Llm\JournalPlisController::class, 'storeScenario'])
        ->name('llm.journal.scenarios.store');
    Route::post('llm/{accessKey}/self-analysis', [Llm\JournalPlisController::class, 'generateSelfAnalysis'])
        ->name('llm.journal.self-analysis.store');
    Route::post('llm/{accessKey}/ml/train', [Llm\JournalPlisController::class, 'mlTrain'])
        ->name('llm.journal.ml.train');
    Route::post('llm/{accessKey}/ml/infer', [Llm\JournalPlisController::class, 'mlInfer'])
        ->name('llm.journal.ml.infer');
    Route::post('llm/{accessKey}/ml/feedback', [Llm\JournalPlisController::class, 'mlFeedback'])
        ->name('llm.journal.ml.feedback');
    Route::post('llm/{accessKey}/ml/rollback', [Llm\JournalPlisController::class, 'mlRollback'])
        ->name('llm.journal.ml.rollback');

    Route::match(['put', 'post'], 'llm/{accessKey}/{year}/{month}/{day}', [Llm\JournalEntryController::class, 'update'])
        ->whereNumber(['year', 'month', 'day'])
        ->name('llm.journal.entry.update');

    Route::match(['put', 'post'], 'llm/{accessKey}/{year}/{month}/{day}/notes', [Llm\JournalEntryNotesController::class, 'update'])
        ->name('llm.journal.entry.notes.update');
    Route::delete('llm/{accessKey}/{year}/{month}/{day}/notes', [Llm\JournalEntryNotesController::class, 'destroy'])
        ->name('llm.journal.entry.notes.destroy');

    Route::match(['put', 'post'], 'llm/{accessKey}/{year}/{month}/{day}/modules/{module}', [Llm\JournalEntryModuleController::class, 'update'])
        ->name('llm.journal.entry.module.update');
    Route::delete('llm/{accessKey}/{year}/{month}/{day}/modules/{module}', [Llm\JournalEntryModuleController::class, 'destroy'])
        ->name('llm.journal.entry.module.destroy');
});
