<?php

declare(strict_types=1);

use App\Http\Controllers\App;
use App\Http\Controllers\App\Journals;
use App\Http\Controllers\App\Settings;
use App\Http\Controllers\Instance;
use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

require __DIR__ . '/marketing.php';

Route::put('/locale', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware(['throttle:30,1'])->group(function (): void {
    Route::get('demo', [App\DemoAccountController::class, 'index'])->name('demo.index');
    Route::get('mobile-agent/sso/{device}', [App\MobileAgentSsoController::class, 'consume'])
        ->whereNumber('device')
        ->name('mobile.sso.consume');
});

Route::middleware(['auth', 'throttle:600,1', 'set.locale'])->group(function (): void {
    // upgrade
    Route::get('upgrade', [App\UpgradeAccountController::class, 'index'])->name('upgrade.index');

    // claim
    Route::get('claim', [App\ClaimAccountController::class, 'index'])->name('claim.index');
    Route::post('claim', [App\ClaimAccountController::class, 'store'])->name('claim.store');

    Route::middleware(['subscription'])->group(function (): void {
        Route::get('journals', [Journals\JournalController::class, 'index'])->name('journal.index');
        Route::get('journals/create', [Journals\JournalController::class, 'create'])->name('journal.create');
        Route::post('journals', [Journals\JournalController::class, 'store'])->name('journal.store');

        // journal
        Route::middleware(['journal'])->group(function (): void {
            Route::get('journals/{slug}', [Journals\JournalController::class, 'show'])->name('journal.show');

            Route::middleware(['journal.entry'])->group(function (): void {
                Route::get('journals/{slug}/entries/{year}/{month}/{day}', [Journals\JournalEntryController::class, 'show'])
                    ->name('journal.entry.show');

                Route::get('journals/{slug}/entries/{year}/{month}/{day}/edit', [Journals\JournalEntryController::class, 'edit'])
                    ->name('journal.entry.edit');

                // toggle edit mode
                Route::get('journals/{slug}/entries/{year}/{month}/{day}/toggle-edit', [Journals\JournalEntryToggleController::class, 'edit'])
                    ->name('journal.entry.toggle-edit');

                // notes
                Route::get('journals/{slug}/entries/{year}/{month}/{day}/notes/edit', [Journals\Notes\NotesController::class, 'edit'])->name('journal.entry.notes.edit');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/notes', [Journals\Notes\NotesController::class, 'update'])->name('journal.entry.notes.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/notes/reset', [Journals\Notes\NotesResetController::class, 'update'])->name('journal.entry.notes.reset');

                // sleep tracking
                Route::get('journals/{slug}/entries/{year}/{month}/{day}/sleep/{bedtime}/{wake_up_time}', [Journals\Modules\Sleep\SleepController::class, 'show'])
                    ->where(
                        [
                            'bedtime' => '([01][0-9]|2[0-3]):[0-5][0-9]',
                            'wake_up_time' => '([01][0-9]|2[0-3]):[0-5][0-9]',
                        ],
                    )
                    ->name('journal.entry.sleep.show');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/sleep', [Journals\Modules\Sleep\SleepController::class, 'update'])->name('journal.entry.sleep.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/sleep/reset', [Journals\Modules\Sleep\SleepResetController::class, 'update'])->name('journal.entry.sleep.reset');

                // work
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/work', [Journals\Modules\Work\WorkController::class, 'update'])->name('journal.entry.work.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/work/reset', [Journals\Modules\Work\WorkResetController::class, 'update'])->name('journal.entry.work.reset');

                // travel
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/travel', [Journals\Modules\Travel\TravelController::class, 'update'])->name('journal.entry.travel.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/travel/reset', [Journals\Modules\Travel\TravelResetController::class, 'update'])->name('journal.entry.travel.reset');

                // weather
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/weather', [Journals\Modules\Weather\WeatherController::class, 'update'])->name('journal.entry.weather.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/weather/reset', [Journals\Modules\Weather\WeatherResetController::class, 'update'])->name('journal.entry.weather.reset');

                // weather influence
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/weather-influence', [Journals\Modules\WeatherInfluence\WeatherInfluenceController::class, 'update'])->name('journal.entry.weather-influence.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/weather-influence/reset', [Journals\Modules\WeatherInfluence\WeatherInfluenceResetController::class, 'update'])->name('journal.entry.weather-influence.reset');

                // shopping
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/shopping', [Journals\Modules\Shopping\ShoppingController::class, 'update'])->name('journal.entry.shopping.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/shopping/reset', [Journals\Modules\Shopping\ShoppingResetController::class, 'update'])->name('journal.entry.shopping.reset');

                // meals
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/meals', [Journals\Modules\Meals\MealsController::class, 'update'])->name('journal.entry.meals.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/meals/reset', [Journals\Modules\Meals\MealsResetController::class, 'update'])->name('journal.entry.meals.reset');

                // kids
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/kids', [Journals\Modules\Kids\KidsController::class, 'update'])->name('journal.entry.kids.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/kids/reset', [Journals\Modules\Kids\KidsResetController::class, 'update'])->name('journal.entry.kids.reset');

                // day type
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/day-type', [Journals\Modules\DayType\DayTypeController::class, 'update'])->name('journal.entry.day-type.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/day-type/reset', [Journals\Modules\DayType\DayTypeResetController::class, 'update'])->name('journal.entry.day-type.reset');

                // primary obligation
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/primary-obligation', [Journals\Modules\PrimaryObligation\PrimaryObligationController::class, 'update'])->name('journal.entry.primary-obligation.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/primary-obligation/reset', [Journals\Modules\PrimaryObligation\PrimaryObligationResetController::class, 'update'])->name('journal.entry.primary-obligation.reset');

                // physical activity
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/physical-activity', [Journals\Modules\PhysicalActivity\PhysicalActivityController::class, 'update'])->name('journal.entry.physical-activity.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/physical-activity/reset', [Journals\Modules\PhysicalActivity\PhysicalActivityResetController::class, 'update'])->name('journal.entry.physical-activity.reset');

                // sexual activity
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/sexual-activity', [Journals\Modules\SexualActivity\SexualActivityController::class, 'update'])->name('journal.entry.sexual-activity.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/sexual-activity/reset', [Journals\Modules\SexualActivity\SexualActivityResetController::class, 'update'])->name('journal.entry.sexual-activity.reset');

                // health
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/health', [Journals\Modules\Health\HealthController::class, 'update'])->name('journal.entry.health.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/health/reset', [Journals\Modules\Health\HealthResetController::class, 'update'])->name('journal.entry.health.reset');

                // hygiene
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/hygiene', [Journals\Modules\Hygiene\HygieneController::class, 'update'])->name('journal.entry.hygiene.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/hygiene/reset', [Journals\Modules\Hygiene\HygieneResetController::class, 'update'])->name('journal.entry.hygiene.reset');

                // mood
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/mood', [Journals\Modules\Mood\MoodController::class, 'update'])->name('journal.entry.mood.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/mood/reset', [Journals\Modules\Mood\MoodResetController::class, 'update'])->name('journal.entry.mood.reset');

                // reading
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/reading', [Journals\Modules\Reading\ReadingController::class, 'update'])->name('journal.entry.reading.update');
                Route::post('journals/{slug}/entries/{year}/{month}/{day}/reading/books', [Journals\Modules\Reading\ReadingBookController::class, 'store'])->name('journal.entry.reading.books.store');
                Route::delete('journals/{slug}/entries/{year}/{month}/{day}/reading/books/{book}', [Journals\Modules\Reading\ReadingBookController::class, 'destroy'])->name('journal.entry.reading.books.destroy');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/reading/reset', [Journals\Modules\Reading\ReadingResetController::class, 'update'])->name('journal.entry.reading.reset');

                // energy
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/energy', [Journals\Modules\Energy\EnergyController::class, 'update'])->name('journal.entry.energy.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/energy/reset', [Journals\Modules\Energy\EnergyResetController::class, 'update'])->name('journal.entry.energy.reset');

                // cognitive load
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/cognitive-load', [Journals\Modules\CognitiveLoad\CognitiveLoadController::class, 'update'])->name('journal.entry.cognitive-load.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/cognitive-load/reset', [Journals\Modules\CognitiveLoad\CognitiveLoadResetController::class, 'update'])->name('journal.entry.cognitive-load.reset');

                // social density
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/social-density', [Journals\Modules\SocialDensity\SocialDensityController::class, 'update'])->name('journal.entry.social-density.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/social-density/reset', [Journals\Modules\SocialDensity\SocialDensityResetController::class, 'update'])->name('journal.entry.social-density.reset');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/social-events', [Journals\Modules\SocialEvents\SocialEventsController::class, 'update'])->name('journal.entry.social-events.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/social-events/reset', [Journals\Modules\SocialEvents\SocialEventsResetController::class, 'update'])->name('journal.entry.social-events.reset');

                // hobbies
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/hobbies', [Journals\Modules\Hobbies\HobbiesController::class, 'update'])->name('journal.entry.hobbies.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/hobbies/reset', [Journals\Modules\Hobbies\HobbiesResetController::class, 'update'])->name('journal.entry.hobbies.reset');

                // substances & habits
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/substances-habits', [Journals\Modules\SubstancesHabits\SubstancesHabitsController::class, 'update'])->name('journal.entry.substances-habits.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/substances-habits/reset', [Journals\Modules\SubstancesHabits\SubstancesHabitsResetController::class, 'update'])->name('journal.entry.substances-habits.reset');

                // people & tags
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/people-tags', [Journals\Modules\PeopleTags\PeopleTagsController::class, 'update'])->name('journal.entry.people-tags.update');
                Route::put('journals/{slug}/entries/{year}/{month}/{day}/people-tags/reset', [Journals\Modules\PeopleTags\PeopleTagsResetController::class, 'update'])->name('journal.entry.people-tags.reset');
            });

            // search, timeline, goals & analytics
            Route::get('journals/{slug}/search', [Journals\JournalSearchController::class, 'index'])->name('journal.search.index');
            Route::get('journals/{slug}/timeline', [Journals\JournalTimelineController::class, 'index'])->name('journal.timeline.index');
            Route::post('journals/{slug}/timeline/events', [Journals\JournalTimelineController::class, 'storeEvent'])->name('journal.timeline.events.store');
            Route::post('journals/{slug}/timeline/events/merge', [Journals\JournalTimelineController::class, 'mergeEvents'])->name('journal.timeline.events.merge');
            Route::get('journals/{slug}/goals', [Journals\JournalGoalController::class, 'index'])->name('journal.goals.index');
            Route::post('journals/{slug}/goals', [Journals\JournalGoalController::class, 'store'])->name('journal.goals.store');
            Route::post('journals/{slug}/goals/auto-populate', [Journals\JournalGoalController::class, 'autoPopulate'])->name('journal.goals.auto-populate');
            Route::post('journals/{slug}/goals/sync', [Journals\JournalGoalController::class, 'sync'])->name('journal.goals.sync');
            Route::post('journals/{slug}/goals/{goal}/progress', [Journals\JournalGoalController::class, 'recordProgress'])->whereNumber('goal')->name('journal.goals.progress.store');
            Route::post('journals/{slug}/goals/{goal}/milestones/{milestone}/complete', [Journals\JournalGoalController::class, 'completeMilestone'])->whereNumber(['goal', 'milestone'])->name('journal.goals.milestones.complete');
            Route::put('journals/{slug}/goals/{goal}/status', [Journals\JournalGoalController::class, 'updateStatus'])->whereNumber('goal')->name('journal.goals.status.update');
            Route::get('journals/{slug}/intelligence', [Journals\JournalIntelligenceController::class, 'index'])->name('journal.intelligence.index');
            Route::post('journals/{slug}/intelligence/insights/generate', [Journals\JournalIntelligenceController::class, 'generateInsights'])->name('journal.intelligence.insights.generate');
            Route::post('journals/{slug}/intelligence/memories/sync', [Journals\JournalIntelligenceController::class, 'syncMemories'])->name('journal.intelligence.memories.sync');

            // owner intelligence (separate from analytics)
            Route::get('journals/{slug}/owner-intelligence', [Journals\JournalOwnerIntelligenceController::class, 'index'])->name('journal.owner-intelligence.index');
            Route::get('journals/{slug}/owner-intelligence/domains/{domain}', [Journals\JournalOwnerIntelligenceController::class, 'domain'])->name('journal.owner-intelligence.domain');
            Route::get('journals/{slug}/owner-intelligence/mirror', [Journals\JournalOwnerIntelligenceController::class, 'mirror'])->name('journal.owner-intelligence.mirror');
            Route::get('journals/{slug}/owner-intelligence/self-analysis', [Journals\JournalOwnerIntelligenceController::class, 'mirror'])->name('journal.owner-intelligence.self-analysis');
            Route::get('journals/{slug}/owner-intelligence/validation', [Journals\JournalOwnerIntelligenceController::class, 'validation'])->name('journal.owner-intelligence.validation');
            Route::post('journals/{slug}/owner-intelligence/validation/scan', [Journals\JournalOwnerIntelligenceController::class, 'scanValidation'])->name('journal.owner-intelligence.validation.scan');
            Route::post('journals/{slug}/owner-intelligence/validation/{issue}/resolve', [Journals\JournalOwnerIntelligenceController::class, 'resolveValidation'])->whereNumber('issue')->name('journal.owner-intelligence.validation.resolve');
            Route::get('journals/{slug}/owner-intelligence/patterns', [Journals\JournalOwnerIntelligenceController::class, 'patterns'])->name('journal.owner-intelligence.patterns');
            Route::post('journals/{slug}/owner-intelligence/patterns/discover', [Journals\JournalOwnerIntelligenceController::class, 'discoverPatterns'])->name('journal.owner-intelligence.patterns.discover');
            Route::post('journals/{slug}/owner-intelligence/patterns/{pattern}/status', [Journals\JournalOwnerIntelligenceController::class, 'updatePatternStatus'])->whereNumber('pattern')->name('journal.owner-intelligence.patterns.status');
            Route::get('journals/{slug}/owner-intelligence/evolution', [Journals\JournalOwnerIntelligenceController::class, 'evolution'])->name('journal.owner-intelligence.evolution');
            Route::post('journals/{slug}/owner-intelligence/evolution/snapshot', [Journals\JournalOwnerIntelligenceController::class, 'captureEvolutionSnapshot'])->name('journal.owner-intelligence.evolution.snapshot');
            Route::post('journals/{slug}/owner-intelligence/evolution/beliefs', [Journals\JournalOwnerIntelligenceController::class, 'storeBelief'])->name('journal.owner-intelligence.evolution.beliefs.store');
            Route::get('journals/{slug}/owner-intelligence/predictions', [Journals\JournalOwnerIntelligenceController::class, 'predictions'])->name('journal.owner-intelligence.predictions');
            Route::post('journals/{slug}/owner-intelligence/predictions/generate', [Journals\JournalOwnerIntelligenceController::class, 'generatePredictions'])->name('journal.owner-intelligence.predictions.generate');
            Route::post('journals/{slug}/owner-intelligence/predictions/evaluate', [Journals\JournalOwnerIntelligenceController::class, 'evaluatePredictions'])->name('journal.owner-intelligence.predictions.evaluate');
            Route::get('journals/{slug}/owner-intelligence/behavioral', [Journals\JournalOwnerIntelligenceController::class, 'behavioral'])->name('journal.owner-intelligence.behavioral');
            Route::post('journals/{slug}/owner-intelligence/behavioral/analyze', [Journals\JournalOwnerIntelligenceController::class, 'analyzeBehavioral'])->name('journal.owner-intelligence.behavioral.analyze');
            Route::post('journals/{slug}/owner-intelligence/behavioral/experiments/{experiment}', [Journals\JournalOwnerIntelligenceController::class, 'updateExperiment'])->whereNumber('experiment')->name('journal.owner-intelligence.behavioral.experiments.update');
            Route::get('journals/{slug}/owner-intelligence/simulations', [Journals\JournalOwnerIntelligenceController::class, 'simulations'])->name('journal.owner-intelligence.simulations');
            Route::post('journals/{slug}/owner-intelligence/simulations/run', [Journals\JournalOwnerIntelligenceController::class, 'runSimulation'])->name('journal.owner-intelligence.simulations.run');
            Route::delete('journals/{slug}/owner-intelligence/simulations/{scenario}', [Journals\JournalOwnerIntelligenceController::class, 'destroySimulation'])->whereNumber('scenario')->name('journal.owner-intelligence.simulations.destroy');
            Route::get('journals/{slug}/owner-intelligence/ml', [Journals\JournalMlController::class, 'index'])->name('journal.owner-intelligence.ml');
            Route::get('journals/{slug}/owner-intelligence/recommendations', [Journals\JournalOwnerIntelligenceController::class, 'recommendations'])->name('journal.owner-intelligence.recommendations');
            Route::post('journals/{slug}/owner-intelligence/recommendations/synthesize', [Journals\JournalOwnerIntelligenceController::class, 'synthesizeRecommendations'])->name('journal.owner-intelligence.recommendations.synthesize');
            Route::post('journals/{slug}/owner-intelligence/ml/settings', [Journals\JournalMlController::class, 'updateSettings'])->name('journal.owner-intelligence.ml.settings');
            Route::post('journals/{slug}/owner-intelligence/ml/models/{modelKey}/train', [Journals\JournalMlController::class, 'train'])->name('journal.owner-intelligence.ml.train');
            Route::post('journals/{slug}/owner-intelligence/ml/models/{model}/rollback', [Journals\JournalMlController::class, 'rollback'])->whereNumber('model')->name('journal.owner-intelligence.ml.rollback');
            Route::post('journals/{slug}/owner-intelligence/ml/feedback', [Journals\JournalMlController::class, 'feedback'])->name('journal.owner-intelligence.ml.feedback');
            Route::post('journals/{slug}/owner-intelligence/ml/maintenance', [Journals\JournalMlController::class, 'maintenance'])->name('journal.owner-intelligence.ml.maintenance');
            Route::post('journals/{slug}/owner-intelligence/analyze', [Journals\JournalOwnerIntelligenceController::class, 'analyze'])->name('journal.owner-intelligence.analyze');
            Route::post('journals/{slug}/owner-intelligence/mirror', [Journals\JournalOwnerIntelligenceController::class, 'generateMirror'])->name('journal.owner-intelligence.mirror.generate');
            Route::delete('journals/{slug}/owner-intelligence/mirror/{report}', [Journals\JournalOwnerIntelligenceController::class, 'destroyMirror'])->whereNumber('report')->name('journal.owner-intelligence.mirror.destroy');
            Route::post('journals/{slug}/owner-intelligence/self-analysis', [Journals\JournalOwnerIntelligenceController::class, 'generateMirror'])->name('journal.owner-intelligence.self-analysis.generate');
            Route::delete('journals/{slug}/owner-intelligence/self-analysis/{report}', [Journals\JournalOwnerIntelligenceController::class, 'destroyMirror'])->whereNumber('report')->name('journal.owner-intelligence.self-analysis.destroy');
            Route::post('journals/{slug}/owner-intelligence/identity', [Journals\JournalOwnerIntelligenceController::class, 'storeIdentity'])->name('journal.owner-intelligence.identity.store');
            Route::post('journals/{slug}/owner-intelligence/items/{item}/feedback', [Journals\JournalOwnerIntelligenceController::class, 'feedback'])->whereNumber('item')->name('journal.owner-intelligence.items.feedback');
            Route::delete('journals/{slug}/owner-intelligence/items/{item}', [Journals\JournalOwnerIntelligenceController::class, 'destroyItem'])->whereNumber('item')->name('journal.owner-intelligence.items.destroy');

            // knowledge graph, people intelligence, decisions, finance & media
            Route::get('journals/{slug}/people', [Journals\JournalPeopleController::class, 'index'])->name('journal.people.index');
            Route::get('journals/{slug}/people/{person}', [Journals\JournalPeopleController::class, 'show'])->whereNumber('person')->name('journal.people.show');
            Route::post('journals/{slug}/people/{person}/analyze', [Journals\JournalPeopleController::class, 'analyze'])->whereNumber('person')->name('journal.people.analyze');
            Route::put('journals/{slug}/people/{person}/profile', [Journals\JournalPeopleController::class, 'updateProfile'])->whereNumber('person')->name('journal.people.profile.update');
            Route::post('journals/{slug}/people/{person}/evidence', [Journals\JournalPeopleController::class, 'uploadEvidence'])->whereNumber('person')->name('journal.people.evidence.store');
            Route::delete('journals/{slug}/people/{person}', [Journals\JournalPeopleController::class, 'destroy'])->whereNumber('person')->name('journal.people.destroy');

            Route::get('journals/{slug}/graph', [Journals\JournalKnowledgeGraphController::class, 'index'])->name('journal.graph.index');
            Route::post('journals/{slug}/graph/sync', [Journals\JournalKnowledgeGraphController::class, 'sync'])->name('journal.graph.sync');
            Route::post('journals/{slug}/graph/edges', [Journals\JournalKnowledgeGraphController::class, 'storeEdge'])->name('journal.graph.edges.store');
            Route::delete('journals/{slug}/graph/edges/{edge}', [Journals\JournalKnowledgeGraphController::class, 'destroyEdge'])->whereNumber('edge')->name('journal.graph.edges.destroy');

            Route::get('journals/{slug}/decisions', [Journals\JournalDecisionController::class, 'index'])->name('journal.decisions.index');
            Route::post('journals/{slug}/decisions', [Journals\JournalDecisionController::class, 'store'])->name('journal.decisions.store');
            Route::post('journals/{slug}/decisions/{decision}/review', [Journals\JournalDecisionController::class, 'review'])->whereNumber('decision')->name('journal.decisions.review');
            Route::delete('journals/{slug}/decisions/{decision}', [Journals\JournalDecisionController::class, 'destroy'])->whereNumber('decision')->name('journal.decisions.destroy');

            Route::get('journals/{slug}/finance', [Journals\JournalFinanceController::class, 'index'])->name('journal.finance.index');
            Route::post('journals/{slug}/finance/accounts', [Journals\JournalFinanceController::class, 'storeAccount'])->name('journal.finance.accounts.store');
            Route::delete('journals/{slug}/finance/accounts/{account}', [Journals\JournalFinanceController::class, 'destroyAccount'])->whereNumber('account')->name('journal.finance.accounts.destroy');
            Route::post('journals/{slug}/finance/transactions', [Journals\JournalFinanceController::class, 'storeTransaction'])->name('journal.finance.transactions.store');
            Route::delete('journals/{slug}/finance/transactions/{transaction}', [Journals\JournalFinanceController::class, 'destroyTransaction'])->whereNumber('transaction')->name('journal.finance.transactions.destroy');
            Route::post('journals/{slug}/finance/budgets', [Journals\JournalFinanceController::class, 'storeBudget'])->name('journal.finance.budgets.store');
            Route::post('journals/{slug}/finance/import-csv', [Journals\JournalFinanceController::class, 'importCsv'])->name('journal.finance.import-csv');

            Route::get('journals/{slug}/media', [Journals\JournalMediaController::class, 'index'])->name('journal.media.index');
            Route::post('journals/{slug}/media', [Journals\JournalMediaController::class, 'store'])->name('journal.media.store');
            Route::delete('journals/{slug}/media/{media}', [Journals\JournalMediaController::class, 'destroy'])->whereNumber('media')->name('journal.media.destroy');
            Route::get('journals/{slug}/reports', [Journals\JournalReportController::class, 'index'])->name('journal.reports.index');
            Route::post('journals/{slug}/reports', [Journals\JournalReportController::class, 'store'])->name('journal.reports.store');
            Route::post('journals/{slug}/reports/{report}/regenerate', [Journals\JournalReportController::class, 'regenerate'])->whereNumber('report')->name('journal.reports.regenerate');
            Route::delete('journals/{slug}/reports/{report}', [Journals\JournalReportController::class, 'destroy'])->whereNumber('report')->name('journal.reports.destroy');
            Route::delete('journals/{slug}/reports/{report}/versions/{version}', [Journals\JournalReportController::class, 'destroyVersion'])->whereNumber(['report', 'version'])->name('journal.reports.versions.destroy');
            Route::get('journals/{slug}/reports/{report}/versions/{version}/pdf', [Journals\JournalReportController::class, 'downloadPdf'])->whereNumber(['report', 'version'])->name('journal.reports.pdf');
            Route::get('journals/{slug}/reports/{report}/versions/{version}/json', [Journals\JournalReportController::class, 'downloadJson'])->whereNumber(['report', 'version'])->name('journal.reports.json');
            Route::get('journals/{slug}/analytics', [Journals\JournalAnalyticsController::class, 'index'])->name('journal.analytics.index');

            // private attachments
            Route::post('journals/{slug}/attachments', [Journals\JournalAttachmentController::class, 'store'])->name('journal.attachments.store');
            Route::get('journals/{slug}/attachments/{attachment}', [Journals\JournalAttachmentController::class, 'show'])->whereNumber('attachment')->name('journal.attachments.show');
            Route::delete('journals/{slug}/attachments/{attachment}', [Journals\JournalAttachmentController::class, 'destroy'])->whereNumber('attachment')->name('journal.attachments.destroy');

            // settings
            Route::get('journals/{slug}/settings/modules', [Journals\Settings\JournalModulesSettingsController::class, 'show'])->name('journal.settings.modules.index');
            Route::get('journals/{slug}/settings/management', [Journals\Settings\JournalManagementSettingsController::class, 'show'])->name('journal.settings.management.index');
            Route::put('journals/{slug}', [Journals\JournalController::class, 'update'])->name('journal.update');
            Route::delete('journals/{slug}', [Journals\JournalController::class, 'destroy'])->name('journal.destroy');

            // settings - modules and layouts
            Route::get('journals/{slug}/settings/layouts/create', [Journals\Settings\JournalLayoutsController::class, 'create'])->name('journal.settings.layouts.create');
            Route::post('journals/{slug}/settings/layouts', [Journals\Settings\JournalLayoutsController::class, 'store'])->name('journal.settings.layouts.store');
            Route::delete('journals/{slug}/settings/layouts/{layout}', [Journals\Settings\JournalLayoutsController::class, 'destroy'])->name('journal.settings.layouts.destroy');
            Route::put('journals/{slug}/settings/layouts/{layout}', [Journals\Settings\JournalLayoutsController::class, 'update'])->name('journal.settings.layouts.update');
            Route::put('journals/{slug}/settings/layouts/{layout}/default', [Journals\Settings\JournalLayoutDefaultController::class, 'update'])->name('journal.settings.layouts.default');
            Route::get('journals/{slug}/settings/layouts/{layout}/modules', [Journals\Settings\JournalLayoutModulesController::class, 'show'])->name('journal.settings.layouts.modules.index');
            Route::post('journals/{slug}/settings/layouts/{layout}/modules', [Journals\Settings\JournalLayoutModulesController::class, 'store'])->name('journal.settings.layouts.modules.store');
            Route::delete('journals/{slug}/settings/layouts/{layout}/modules/{moduleKey}', [Journals\Settings\JournalLayoutModulesController::class, 'destroy'])->name('journal.settings.layouts.modules.destroy');
            Route::put('journals/{slug}/settings/layouts/{layout}/modules/reorder', [Journals\Settings\JournalLayoutModulesController::class, 'reorder'])->name('journal.settings.layouts.modules.reorder');

            // settings - edit past
            Route::put('journals/{slug}/settings/edit-past', [Journals\Settings\JournalPastEditingController::class, 'update'])->name('journal.settings.edit-past.update');

            // llm
            Route::get('journals/{slug}/settings/llm', [Journals\Settings\JournalLLMSettingsController::class, 'show'])->name('journal.settings.llm.index');
            Route::put('journals/{slug}/settings/llm', [Journals\Settings\JournalLLMSettingsController::class, 'update'])->name('journal.settings.llm.update');
            Route::put('journals/{slug}/settings/llm/local', [Journals\Settings\JournalLLMSettingsController::class, 'updateLocal'])->name('journal.settings.llm.local.update');
            Route::post('journals/{slug}/settings/llm/local/test', [Journals\Settings\JournalLLMSettingsController::class, 'testLocal'])->name('journal.settings.llm.local.test');
            Route::get('journals/{slug}/settings/llm/logs', [Journals\Settings\JournalLlmAccessLogController::class, 'index'])
                ->name('journal.settings.llm.logs.index');

            // backups, export/import & decrypt key
            Route::get('journals/{slug}/settings/backups', [Journals\Settings\JournalBackupSettingsController::class, 'index'])->name('journal.settings.backups.index');
            Route::post('journals/{slug}/settings/backups/portable', [Journals\Settings\JournalBackupSettingsController::class, 'exportPortable'])->name('journal.settings.backups.portable');
            Route::post('journals/{slug}/settings/backups/selective', [Journals\Settings\JournalBackupSettingsController::class, 'exportSelective'])->name('journal.settings.backups.selective');
            Route::post('journals/{slug}/settings/backups/sqlite', [Journals\Settings\JournalBackupSettingsController::class, 'snapshotSqlite'])->name('journal.settings.backups.sqlite');
            Route::post('journals/{slug}/settings/backups/import', [Journals\Settings\JournalBackupSettingsController::class, 'import'])->name('journal.settings.backups.import');
            Route::post('journals/{slug}/settings/backups/{backup}/restore', [Journals\Settings\JournalBackupSettingsController::class, 'restore'])->whereNumber('backup')->name('journal.settings.backups.restore');
            Route::get('journals/{slug}/settings/backups/{backup}/download', [Journals\Settings\JournalBackupSettingsController::class, 'download'])->whereNumber('backup')->name('journal.settings.backups.download');
            Route::get('journals/{slug}/settings/backups/decrypt-key', [Journals\Settings\JournalBackupSettingsController::class, 'downloadKeyBundle'])->name('journal.settings.backups.key');
            Route::delete('journals/{slug}/settings/backups/{backup}', [Journals\Settings\JournalBackupSettingsController::class, 'destroy'])->whereNumber('backup')->name('journal.settings.backups.destroy');

            // android mobile agent devices & collectors
            Route::get('journals/{slug}/settings/mobile-devices', [Journals\Settings\JournalMobileDevicesSettingsController::class, 'index'])->name('journal.settings.mobile.index');
            Route::post('journals/{slug}/settings/mobile-devices', [Journals\Settings\JournalMobileDevicesSettingsController::class, 'store'])->name('journal.settings.mobile.store');
            Route::put('journals/{slug}/settings/mobile-devices/{device}/collectors', [Journals\Settings\JournalMobileDevicesSettingsController::class, 'updateCollectors'])->whereNumber('device')->name('journal.settings.mobile.collectors');
            Route::post('journals/{slug}/settings/mobile-devices/{device}/revoke', [Journals\Settings\JournalMobileDevicesSettingsController::class, 'revoke'])->whereNumber('device')->name('journal.settings.mobile.revoke');
            Route::delete('journals/{slug}/settings/mobile-devices/{device}/evidence', [Journals\Settings\JournalMobileDevicesSettingsController::class, 'purgeEvidence'])->whereNumber('device')->name('journal.settings.mobile.purge');

            // AI daily synthesis & review inbox
            Route::get('journals/{slug}/syntheses', [Journals\JournalDaySynthesesController::class, 'index'])->name('journal.syntheses.index');
            Route::post('journals/{slug}/syntheses/generate', [Journals\JournalDaySynthesesController::class, 'generate'])->name('journal.syntheses.generate');
            Route::post('journals/{slug}/syntheses/approve-all', [Journals\JournalDaySynthesesController::class, 'approveAll'])->name('journal.syntheses.approve-all');
            Route::post('journals/{slug}/syntheses/resynthesize-all', [Journals\JournalDaySynthesesController::class, 'resynthesizeAll'])->name('journal.syntheses.resynthesize-all');
            Route::post('journals/{slug}/syntheses/{synthesis}/approve', [Journals\JournalDaySynthesesController::class, 'approve'])->whereNumber('synthesis')->name('journal.syntheses.approve');
            Route::post('journals/{slug}/syntheses/{synthesis}/reject', [Journals\JournalDaySynthesesController::class, 'reject'])->whereNumber('synthesis')->name('journal.syntheses.reject');
            Route::put('journals/{slug}/syntheses/mode', [Journals\JournalDaySynthesesController::class, 'updateMode'])->name('journal.syntheses.mode');
            Route::post('journals/{slug}/syntheses/purge-noise', [Journals\JournalDaySynthesesController::class, 'purgeNoise'])->name('journal.syntheses.purge-noise');

            // modular data connectors & imports
            Route::get('journals/{slug}/settings/integrations', [Journals\Settings\JournalIntegrationsSettingsController::class, 'index'])->name('journal.settings.integrations.index');
            Route::post('journals/{slug}/settings/integrations', [Journals\Settings\JournalIntegrationsSettingsController::class, 'store'])->name('journal.settings.integrations.store');
            Route::post('journals/{slug}/settings/integrations/{connector}/ingest', [Journals\Settings\JournalIntegrationsSettingsController::class, 'ingestFile'])->whereNumber('connector')->name('journal.settings.integrations.ingest');
            Route::delete('journals/{slug}/settings/integrations/{connector}', [Journals\Settings\JournalIntegrationsSettingsController::class, 'destroy'])->whereNumber('connector')->name('journal.settings.integrations.destroy');

            // journal statistics, storage & raw evidence explorer
            Route::get('journals/{slug}/settings/stats', [Journals\Settings\JournalStatsSettingsController::class, 'index'])->name('journal.settings.stats.index');
            Route::get('journals/{slug}/settings/stats/evidence/{evidence}/download', [Journals\Settings\JournalStatsSettingsController::class, 'downloadEvidence'])->whereNumber('evidence')->name('journal.settings.stats.evidence.download');
        });
    });

    // settings redirect
    Route::redirect('settings', 'settings/profile');

    // settings
    Route::get('settings/profile', [Settings\ProfileController::class, 'edit'])->name('settings.profile.index');
    Route::put('settings/profile', [Settings\ProfileController::class, 'update'])->name('settings.profile.update');
    Route::post('settings/theme', [Settings\ProfileController::class, 'updateTheme'])->name('settings.theme.update');
    Route::delete('settings/profile', [Settings\ProfileController::class, 'destroy'])->name('settings.profile.destroy');

    // logs
    Route::get('settings/profile/logs', [Settings\LogController::class, 'index'])->name('settings.logs.index');

    // emails
    Route::get('settings/profile/emails', [Settings\EmailSentController::class, 'index'])->name('settings.emails.index');

    // security
    Route::get('settings/security', [Settings\Security\SecurityController::class, 'index'])->name('settings.security.index');
    Route::put('settings/password', [Settings\Security\PasswordController::class, 'update'])->name('settings.password.update');

    // 2fa
    Route::put('settings/security/2fa', [Settings\Security\PreferredTwoFAController::class, 'update'])->name('settings.security.2fa.update');
    Route::get('settings/security/2fa/create', [Settings\Security\TwoFAController::class, 'create'])->name('settings.security.2fa.create');
    Route::post('settings/security/2fa', [Settings\Security\TwoFAController::class, 'store'])->name('settings.security.2fa.store');
    Route::get('settings/security/recovery-codes', [Settings\Security\RecoveryCodeController::class, 'show'])->name('settings.security.recoverycodes.show');

    // auto delete account
    Route::put('settings/security/auto-delete-account', [Settings\Security\AutoDeleteAccountController::class, 'update'])->name('settings.security.auto-delete.update');

    // api keys
    Route::get('settings/api-keys/create', [Settings\Security\ApiKeyController::class, 'create'])->name('settings.api-keys.create');
    Route::post('settings/api-keys', [Settings\Security\ApiKeyController::class, 'store'])->name('settings.api-keys.store');
    Route::delete('settings/api-keys/{apiKey}', [Settings\Security\ApiKeyController::class, 'destroy'])->name('settings.api-keys.destroy');

    // account
    Route::get('settings/account', [Settings\AccountController::class, 'index'])->name('settings.account.index');
    Route::put('settings/prune', [Settings\PruneAccountController::class, 'update'])->name('settings.account.prune');
    Route::delete('settings/account', [Settings\AccountController::class, 'destroy'])->name('settings.account.destroy');

    Route::middleware(['instance.admin'])->group(function (): void {
        Route::get('instance', [Instance\InstanceController::class, 'index'])->name('instance.index');
        Route::get('instance/users/{user}', [Instance\InstanceController::class, 'show'])->name('instance.show');
        Route::delete('instance/users/{user}', [Instance\InstanceDestroyAccountController::class, 'destroy'])->name('instance.destroy');
        Route::put('instance/users/{user}/free', [Instance\InstanceFreeAccountController::class, 'update'])->name('instance.users.free');
    });
});

require __DIR__ . '/auth.php';
