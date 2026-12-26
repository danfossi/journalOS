<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\Journals;
use App\Http\Controllers\Api\MlApiController;
use App\Http\Controllers\Api\OwnerIntelligenceApiController;
use App\Http\Controllers\Api\Journals\JournalEntryController;
use App\Http\Controllers\Api\Journals\Modules\DayType\DayTypeController;
use App\Http\Controllers\Api\Journals\Modules\CognitiveLoad\CognitiveLoadController as CognitiveLoadModuleController;
use App\Http\Controllers\Api\Journals\Modules\Energy\EnergyController as EnergyModuleController;
use App\Http\Controllers\Api\Journals\Modules\Health\HealthController as HealthModuleController;
use App\Http\Controllers\Api\Journals\Modules\Hobbies\HobbiesController as HobbiesModuleController;
use App\Http\Controllers\Api\Journals\Modules\Hygiene\HygieneController as HygieneModuleController;
use App\Http\Controllers\Api\Journals\Modules\Kids\KidsController as KidsModuleController;
use App\Http\Controllers\Api\Journals\Modules\Meals\MealsController as MealsModuleController;
use App\Http\Controllers\Api\Journals\Modules\Mood\MoodController as MoodModuleController;
use App\Http\Controllers\Api\Journals\Modules\PeopleTags\PeopleTagsController as PeopleTagsModuleController;
use App\Http\Controllers\Api\Journals\Modules\PhysicalActivity\PhysicalActivityController;
use App\Http\Controllers\Api\Journals\Modules\Reading\ReadingBookController;
use App\Http\Controllers\Api\Journals\Modules\Reading\ReadingController as ReadingModuleController;
use App\Http\Controllers\Api\Journals\Modules\PrimaryObligation\PrimaryObligationController as PrimaryObligationModuleController;
use App\Http\Controllers\Api\Journals\Modules\Shopping\ShoppingController;
use App\Http\Controllers\Api\Journals\Modules\SexualActivity\SexualActivityController;
use App\Http\Controllers\Api\Journals\Modules\SocialDensity\SocialDensityController as SocialDensityModuleController;
use App\Http\Controllers\Api\Journals\Modules\SocialEvents\SocialEventsController as SocialEventsModuleController;
use App\Http\Controllers\Api\Journals\Modules\Sleep\SleepController;
use App\Http\Controllers\Api\Journals\Modules\SubstancesHabits\SubstancesHabitsController as SubstancesHabitsModuleController;
use App\Http\Controllers\Api\Journals\Modules\Travel\TravelController;
use App\Http\Controllers\Api\Journals\Modules\Weather\WeatherController as WeatherModuleController;
use App\Http\Controllers\Api\Journals\Modules\WeatherInfluence\WeatherInfluenceController;
use App\Http\Controllers\Api\Journals\Modules\Work\WorkController;
use App\Http\Controllers\Api\Journals\Notes\NotesController;
use App\Http\Controllers\Api\Journals\Notes\NotesResetController;
use App\Http\Controllers\Api\Settings;
use App\Http\Controllers\Api\Settings\Account\DestroyAccountController;
use App\Http\Controllers\Api\Settings\Account\PruneAccountController;
use App\Http\Controllers\Api\Settings\Security\AutoDeleteAccountController;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function (): void {
    Route::get('health', [HealthController::class, 'show'])->middleware('throttle:60,1');
    Route::post('webhooks/connectors/{connector}', [App\Http\Controllers\App\Journals\Settings\JournalIntegrationsSettingsController::class, 'receiveWebhook'])
        ->whereNumber('connector')
        ->middleware('throttle:60,1')
        ->name('webhooks.connectors.receive');

    // login
    Route::post('/login', [LoginController::class, 'store']);

    Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function (): void {
        // logout
        Route::delete('/logout', [LoginController::class, 'destroy']);

        // logged user
        Route::get('me', [Settings\Profile\ProfileController::class, 'show'])->name('me');
        Route::put('me', [Settings\Profile\ProfileController::class, 'update'])->name('me.update');

        // Owner Intelligence (user's primary or ?journal_id=X)
        Route::prefix('owner-intelligence')->name('owner-intelligence.')->group(function (): void {
            Route::get('overview', [OwnerIntelligenceApiController::class, 'overview'])->name('overview');
            Route::get('profile', [OwnerIntelligenceApiController::class, 'profile'])->name('profile');
            Route::get('domains', [OwnerIntelligenceApiController::class, 'domains'])->name('domains');
            Route::get('domains/{domain}', [OwnerIntelligenceApiController::class, 'domainShow'])->name('domains.show');
            Route::get('items', [OwnerIntelligenceApiController::class, 'items'])->name('items');
            Route::get('items/{item}', [OwnerIntelligenceApiController::class, 'itemShow'])->whereNumber('item')->name('items.show');
            Route::get('patterns', [OwnerIntelligenceApiController::class, 'patterns'])->name('patterns');
            Route::post('patterns/discover', [OwnerIntelligenceApiController::class, 'discoverPatterns'])->name('patterns.discover');
            Route::post('patterns/{pattern}/status', [OwnerIntelligenceApiController::class, 'updatePatternStatus'])->whereNumber('pattern')->name('patterns.status');
            Route::get('correlations', [OwnerIntelligenceApiController::class, 'correlations'])->name('correlations');
            Route::get('anomalies', [OwnerIntelligenceApiController::class, 'anomalies'])->name('anomalies');
            Route::get('predictions', [OwnerIntelligenceApiController::class, 'predictions'])->name('predictions');
            Route::post('predictions/generate', [OwnerIntelligenceApiController::class, 'generatePredictions'])->name('predictions.generate');
            Route::post('predictions/evaluate', [OwnerIntelligenceApiController::class, 'evaluatePredictions'])->name('predictions.evaluate');
            Route::get('behavioral', [OwnerIntelligenceApiController::class, 'behavioral'])->name('behavioral');
            Route::post('behavioral/analyze', [OwnerIntelligenceApiController::class, 'analyzeBehavioral'])->name('behavioral.analyze');
            Route::patch('behavioral/experiments/{experiment}', [OwnerIntelligenceApiController::class, 'updateExperiment'])->whereNumber('experiment')->name('behavioral.experiments.update');
            Route::get('scenarios', [OwnerIntelligenceApiController::class, 'scenarios'])->name('scenarios');
            Route::post('scenarios', [OwnerIntelligenceApiController::class, 'runScenario'])->name('scenarios.store');
            Route::get('scenarios/compare', [OwnerIntelligenceApiController::class, 'compareScenarios'])->name('scenarios.compare');
            Route::get('evolution', [OwnerIntelligenceApiController::class, 'evolution'])->name('evolution');
            Route::post('evolution/snapshot', [OwnerIntelligenceApiController::class, 'captureEvolutionSnapshot'])->name('evolution.snapshot');
            Route::post('evolution/beliefs', [OwnerIntelligenceApiController::class, 'storeBelief'])->name('evolution.beliefs.store');
            Route::get('comparisons', [OwnerIntelligenceApiController::class, 'comparisons'])->name('comparisons');
            Route::get('mirror', [OwnerIntelligenceApiController::class, 'mirror'])->name('mirror');
            Route::get('self-analysis', [OwnerIntelligenceApiController::class, 'mirror'])->name('self-analysis');
            Route::post('self-analysis/generate', [OwnerIntelligenceApiController::class, 'generateSelfAnalysis'])->name('self-analysis.generate');
            Route::get('self-analysis/compare', [OwnerIntelligenceApiController::class, 'compareSelfAnalysis'])->name('self-analysis.compare');
            Route::get('quality', [OwnerIntelligenceApiController::class, 'quality'])->name('quality');
            Route::post('quality/scan', [OwnerIntelligenceApiController::class, 'scanQuality'])->name('quality.scan');
            Route::post('quality/issues/{issue}/resolve', [OwnerIntelligenceApiController::class, 'resolveQualityIssue'])->whereNumber('issue')->name('quality.issues.resolve');
            Route::post('analyze', [OwnerIntelligenceApiController::class, 'analyze'])->name('analyze');
            Route::post('recalculate', [OwnerIntelligenceApiController::class, 'recalculate'])->name('recalculate');
            Route::post('feedback', [OwnerIntelligenceApiController::class, 'feedback'])->name('feedback');
            Route::patch('items/{item}', [OwnerIntelligenceApiController::class, 'updateItem'])->whereNumber('item')->name('items.update');
            Route::delete('items/{item}', [OwnerIntelligenceApiController::class, 'destroyItem'])->whereNumber('item')->name('items.destroy');
        });

        // Unified ML Engine (global primary or ?journal_id=X)
        Route::prefix('ml')->name('ml.')->group(function (): void {
            Route::get('status', [MlApiController::class, 'status'])->name('status');
            Route::get('models', [MlApiController::class, 'models'])->name('models');
            Route::get('models/{model}', [MlApiController::class, 'modelShow'])->whereNumber('model')->name('models.show');
            Route::post('models/{modelKey}/train', [MlApiController::class, 'train'])->name('models.train');
            Route::post('models/{model}/rollback', [MlApiController::class, 'rollback'])->whereNumber('model')->name('models.rollback');
            Route::get('training-runs', [MlApiController::class, 'trainingRuns'])->name('training-runs');
            Route::get('features', [MlApiController::class, 'features'])->name('features');
            Route::get('predictions', [MlApiController::class, 'predictions'])->name('predictions');
            Route::post('inference', [MlApiController::class, 'infer'])->name('inference');
            Route::post('feedback', [MlApiController::class, 'feedback'])->name('feedback');
            Route::get('monitoring', [MlApiController::class, 'monitoring'])->name('monitoring');
            Route::patch('settings', [MlApiController::class, 'updateSettings'])->name('settings');
        });

        // journals
        Route::post('journals', [Journals\JournalController::class, 'create'])->name('journal.create');
        Route::get('journals', [Journals\JournalController::class, 'index'])->name('journal.index');

        Route::middleware(['journal.api'])->group(function (): void {
            Route::get('journals/{id}', [Journals\JournalController::class, 'show'])->name('journal.show');

            Route::middleware(['journal.entry.api'])->group(function (): void {
                Route::prefix('journals/{id}/{year}/{month}/{day}')
                    ->whereNumber('year')
                    ->whereNumber('month')
                    ->whereNumber('day')
                    ->group(function (): void {
                        Route::get('', [JournalEntryController::class, 'show'])
                            ->name('journal.entry.show');

                        Route::put('sleep', [SleepController::class, 'update'])
                            ->name('journal.entry.sleep.update');

                        Route::put('work', [WorkController::class, 'update'])
                            ->name('journal.entry.work.update');

                        Route::put('travel', [TravelController::class, 'update'])
                            ->name('journal.entry.travel.update');

                        Route::put('weather', [WeatherModuleController::class, 'update'])
                            ->name('journal.entry.weather.update');

                        Route::put('weather-influence', [WeatherInfluenceController::class, 'update'])
                            ->name('journal.entry.weather-influence.update');

                        Route::put('shopping', [ShoppingController::class, 'update'])
                            ->name('journal.entry.shopping.update');

                        Route::put('meals', [MealsModuleController::class, 'update'])
                            ->name('journal.entry.meals.update');


                        Route::put('kids', [KidsModuleController::class, 'update'])
                            ->name('journal.entry.kids.update');

                        Route::put('day-type', [DayTypeController::class, 'update'])
                            ->name('journal.entry.day-type.update');

                        Route::put('primary-obligation', [PrimaryObligationModuleController::class, 'update'])
                            ->name('journal.entry.primary-obligation.update');

                        Route::put('physical-activity', [PhysicalActivityController::class, 'update'])
                            ->name('journal.entry.physical-activity.update');

                        Route::put('sexual-activity', [SexualActivityController::class, 'update'])
                            ->name('journal.entry.sexual-activity.update');


                        Route::put('health', [HealthModuleController::class, 'update'])
                            ->name('journal.entry.health.update');

                        Route::put('hygiene', [HygieneModuleController::class, 'update'])
                            ->name('journal.entry.hygiene.update');

                        Route::put('mood', [MoodModuleController::class, 'update'])
                            ->name('journal.entry.mood.update');

                        Route::put('reading', [ReadingModuleController::class, 'update'])
                            ->name('journal.entry.reading.update');

                        Route::post('reading/books', [ReadingBookController::class, 'store'])
                            ->name('journal.entry.reading.books.store');

                        Route::delete('reading/books/{book}', [ReadingBookController::class, 'destroy'])
                            ->name('journal.entry.reading.books.destroy');

                        Route::put('energy', [EnergyModuleController::class, 'update'])
                            ->name('journal.entry.energy.update');

                        Route::put('cognitive-load', [CognitiveLoadModuleController::class, 'update'])
                            ->name('journal.entry.cognitive-load.update');

                        Route::put('social-density', [SocialDensityModuleController::class, 'update'])
                            ->name('journal.entry.social-density.update');

                        Route::put('social-events', [SocialEventsModuleController::class, 'update'])
                            ->name('journal.entry.social-events.update');

                        Route::put('hobbies', [HobbiesModuleController::class, 'update'])
                            ->name('journal.entry.hobbies.update');

                        Route::put('substances-habits', [SubstancesHabitsModuleController::class, 'update'])
                            ->name('journal.entry.substances-habits.update');

                        Route::put('people-tags', [PeopleTagsModuleController::class, 'update'])
                            ->name('journal.entry.people-tags.update');

                        Route::put('notes', [NotesController::class, 'update'])
                            ->name('journal.entry.notes.update');

                        Route::put('notes/reset', [NotesResetController::class, 'update'])
                            ->name('journal.entry.notes.reset');
                    });
            });

            // settings
            Route::put('journals/{id}', [Journals\JournalController::class, 'update'])->name('journal.update');
            Route::delete('journals/{id}', [Journals\JournalController::class, 'destroy'])->name('journal.destroy');

            // Unified ML Engine scoped to specific journal
            Route::prefix('journals/{id}/ml')->name('journal.ml.')->group(function (): void {
                Route::get('status', [MlApiController::class, 'status'])->name('status');
                Route::get('models', [MlApiController::class, 'models'])->name('models');
                Route::get('models/{model}', [MlApiController::class, 'modelShow'])->whereNumber('model')->name('models.show');
                Route::post('models/{modelKey}/train', [MlApiController::class, 'train'])->name('models.train');
                Route::post('models/{model}/rollback', [MlApiController::class, 'rollback'])->whereNumber('model')->name('models.rollback');
                Route::get('training-runs', [MlApiController::class, 'trainingRuns'])->name('training-runs');
                Route::get('features', [MlApiController::class, 'features'])->name('features');
                Route::get('predictions', [MlApiController::class, 'predictions'])->name('predictions');
                Route::post('inference', [MlApiController::class, 'infer'])->name('inference');
                Route::post('feedback', [MlApiController::class, 'feedback'])->name('feedback');
                Route::get('monitoring', [MlApiController::class, 'monitoring'])->name('monitoring');
                Route::patch('settings', [MlApiController::class, 'updateSettings'])->name('settings');
            });

            // Owner Intelligence scoped to specific journal
            Route::prefix('journals/{id}/owner-intelligence')->name('journal.owner-intelligence.')->group(function (): void {
                Route::get('overview', [OwnerIntelligenceApiController::class, 'overview'])->name('overview');
                Route::get('profile', [OwnerIntelligenceApiController::class, 'profile'])->name('profile');
                Route::get('domains', [OwnerIntelligenceApiController::class, 'domains'])->name('domains');
                Route::get('domains/{domain}', [OwnerIntelligenceApiController::class, 'domainShow'])->name('domains.show');
                Route::get('items', [OwnerIntelligenceApiController::class, 'items'])->name('items');
                Route::get('items/{item}', [OwnerIntelligenceApiController::class, 'itemShow'])->whereNumber('item')->name('items.show');
                Route::get('patterns', [OwnerIntelligenceApiController::class, 'patterns'])->name('patterns');
                Route::post('patterns/discover', [OwnerIntelligenceApiController::class, 'discoverPatterns'])->name('patterns.discover');
                Route::post('patterns/{pattern}/status', [OwnerIntelligenceApiController::class, 'updatePatternStatus'])->whereNumber('pattern')->name('patterns.status');
                Route::get('correlations', [OwnerIntelligenceApiController::class, 'correlations'])->name('correlations');
                Route::get('anomalies', [OwnerIntelligenceApiController::class, 'anomalies'])->name('anomalies');
                Route::get('predictions', [OwnerIntelligenceApiController::class, 'predictions'])->name('predictions');
                Route::post('predictions/generate', [OwnerIntelligenceApiController::class, 'generatePredictions'])->name('predictions.generate');
                Route::post('predictions/evaluate', [OwnerIntelligenceApiController::class, 'evaluatePredictions'])->name('predictions.evaluate');
                Route::get('behavioral', [OwnerIntelligenceApiController::class, 'behavioral'])->name('behavioral');
                Route::post('behavioral/analyze', [OwnerIntelligenceApiController::class, 'analyzeBehavioral'])->name('behavioral.analyze');
                Route::patch('behavioral/experiments/{experiment}', [OwnerIntelligenceApiController::class, 'updateExperiment'])->whereNumber('experiment')->name('behavioral.experiments.update');
                Route::get('scenarios', [OwnerIntelligenceApiController::class, 'scenarios'])->name('scenarios');
                Route::post('scenarios', [OwnerIntelligenceApiController::class, 'runScenario'])->name('scenarios.store');
                Route::get('scenarios/compare', [OwnerIntelligenceApiController::class, 'compareScenarios'])->name('scenarios.compare');
                Route::get('evolution', [OwnerIntelligenceApiController::class, 'evolution'])->name('evolution');
                Route::post('evolution/snapshot', [OwnerIntelligenceApiController::class, 'captureEvolutionSnapshot'])->name('evolution.snapshot');
                Route::post('evolution/beliefs', [OwnerIntelligenceApiController::class, 'storeBelief'])->name('evolution.beliefs.store');
                Route::get('comparisons', [OwnerIntelligenceApiController::class, 'comparisons'])->name('comparisons');
                Route::get('mirror', [OwnerIntelligenceApiController::class, 'mirror'])->name('mirror');
                Route::get('self-analysis', [OwnerIntelligenceApiController::class, 'mirror'])->name('self-analysis');
                Route::post('self-analysis/generate', [OwnerIntelligenceApiController::class, 'generateSelfAnalysis'])->name('self-analysis.generate');
                Route::get('self-analysis/compare', [OwnerIntelligenceApiController::class, 'compareSelfAnalysis'])->name('self-analysis.compare');
                Route::get('quality', [OwnerIntelligenceApiController::class, 'quality'])->name('quality');
                Route::post('quality/scan', [OwnerIntelligenceApiController::class, 'scanQuality'])->name('quality.scan');
                Route::post('quality/issues/{issue}/resolve', [OwnerIntelligenceApiController::class, 'resolveQualityIssue'])->whereNumber('issue')->name('quality.issues.resolve');
                Route::post('analyze', [OwnerIntelligenceApiController::class, 'analyze'])->name('analyze');
                Route::post('recalculate', [OwnerIntelligenceApiController::class, 'recalculate'])->name('recalculate');
                Route::post('feedback', [OwnerIntelligenceApiController::class, 'feedback'])->name('feedback');
                Route::patch('items/{item}', [OwnerIntelligenceApiController::class, 'updateItem'])->whereNumber('item')->name('items.update');
                Route::delete('items/{item}', [OwnerIntelligenceApiController::class, 'destroyItem'])->whereNumber('item')->name('items.destroy');
            });
        });

        // settings
        // settings -logs
        Route::get('settings/logs', [Settings\Profile\LogController::class, 'index'])->name('settings.logs');
        Route::get('settings/logs/{id}', [Settings\Profile\LogController::class, 'show'])->name('settings.logs.show');

        // settings - emails
        Route::get('settings/emails', [Settings\EmailSentController::class, 'index'])->name('settings.emails');
        Route::get('settings/emails/{id}', [Settings\EmailSentController::class, 'show'])->name('settings.emails.show');

        // settings - api keys
        Route::get('settings/api', [Settings\Security\ApiKeyController::class, 'index'])->name('settings.api');
        Route::get('settings/api/{id}', [Settings\Security\ApiKeyController::class, 'show'])->name('settings.api.show');
        Route::post('settings/api', [Settings\Security\ApiKeyController::class, 'create'])->name('settings.api.create');
        Route::delete('settings/api/{id}', [Settings\Security\ApiKeyController::class, 'destroy'])->name('settings.api.destroy');

        // settings - account
        Route::put('settings/prune', [PruneAccountController::class, 'update'])->name('settings.account.prune');
        Route::put('settings/security/auto-delete-account', [AutoDeleteAccountController::class, 'update'])->name('settings.security.auto-delete.update');
        Route::delete('settings/account', [DestroyAccountController::class, 'destroy'])->name('settings.account.destroy');
    });
});
