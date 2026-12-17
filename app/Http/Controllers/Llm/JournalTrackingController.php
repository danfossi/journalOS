<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\Intelligence\ResolveSourceRecord;
use App\Actions\LogJournalLlmAccess;
use App\Actions\Tracking\LogDigitalActivity;
use App\Actions\Tracking\LogFinancialTransaction;
use App\Actions\Tracking\LogHealthMetric;
use App\Actions\Tracking\LogNutritionItem;
use App\Actions\Tracking\LogSocialInteraction;
use App\Actions\Tracking\ManageGoal;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\FinancialBudget;
use App\Models\FinancialTransaction;
use App\Models\Goal;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\NutritionItem;
use App\Models\SocialInteraction;
use App\Models\SourceRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

final class JournalTrackingController extends Controller
{
    public function indexHealthMetrics(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $query = HealthMetric::query()->where('journal_id', $journal->id)->with('sourceRecord');
        if (is_string($request->input('metric_type')) && $request->input('metric_type') !== '') {
            $query->where('metric_type', $request->input('metric_type'));
        }
        if (is_string($request->input('from')) && $request->input('from') !== '') {
            $query->where('measured_at', '>=', Date::parse($request->input('from'))->startOfDay());
        }
        if (is_string($request->input('to')) && $request->input('to') !== '') {
            $query->where('measured_at', '<=', Date::parse($request->input('to'))->endOfDay());
        }

        return response()->json([
            'health_metrics' => $query->orderByDesc('measured_at')->limit(500)->get(),
        ]);
    }

    public function storeHealthMetric(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'metric_type' => ['required', 'string'],
            'value' => ['required', 'numeric'],
            'unit' => ['required', 'string', 'max:32'],
            'date' => ['nullable', 'date'],
            'measured_at' => ['nullable', 'date'],
            'device' => ['nullable', 'string', 'max:120'],
            'methodology' => ['nullable', 'string', 'max:120'],
            'measurement_kind' => ['nullable', 'string'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'inference_level' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'source' => ['nullable', 'array'],
        ]);

        $entry = $this->resolveEntry($journal, $validated['date'] ?? $validated['measured_at'] ?? null);
        $source = $this->resolveSource($journal, $validated['source'] ?? null);

        $metric = new LogHealthMetric(
            journal: $journal,
            metricType: $validated['metric_type'],
            value: (float) $validated['value'],
            unit: $validated['unit'],
            entry: $entry,
            measuredAt: $validated['measured_at'] ?? null,
            device: $validated['device'] ?? null,
            methodology: $validated['methodology'] ?? null,
            measurementKind: $validated['measurement_kind'] ?? 'measured',
            confidence: isset($validated['confidence']) ? (float) $validated['confidence'] : null,
            inferenceLevel: $validated['inference_level'] ?? 'observed',
            sourceRecord: $source,
            notes: $validated['notes'] ?? null,
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), $entry?->year, $entry?->month, $entry?->day, LlmAccessAction::WRITE)->execute();

        return response()->json(['health_metric' => $metric], 201);
    }

    public function indexNutrition(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $query = NutritionItem::query()->where('journal_id', $journal->id)->with('sourceRecord');
        if (is_string($request->input('from')) && $request->input('from') !== '') {
            $query->where('eaten_at', '>=', Date::parse($request->input('from'))->startOfDay());
        }
        if (is_string($request->input('to')) && $request->input('to') !== '') {
            $query->where('eaten_at', '<=', Date::parse($request->input('to'))->endOfDay());
        }

        return response()->json([
            'nutrition_items' => $query->orderByDesc('eaten_at')->limit(500)->get(),
        ]);
    }

    public function storeNutrition(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'food_name' => ['required', 'string', 'max:255'],
            'meal_type' => ['nullable', 'string'],
            'date' => ['nullable', 'date'],
            'eaten_at' => ['nullable', 'date'],
            'calories' => ['nullable', 'numeric', 'min:0'],
            'protein_g' => ['nullable', 'numeric', 'min:0'],
            'carbs_g' => ['nullable', 'numeric', 'min:0'],
            'fats_g' => ['nullable', 'numeric', 'min:0'],
            'fiber_g' => ['nullable', 'numeric', 'min:0'],
            'water_ml' => ['nullable', 'integer', 'min:0'],
            'measurement_kind' => ['nullable', 'string'],
            'estimation_source' => ['nullable', 'string'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'source' => ['nullable', 'array'],
        ]);

        $entry = $this->resolveEntry($journal, $validated['date'] ?? $validated['eaten_at'] ?? null);
        $source = $this->resolveSource($journal, $validated['source'] ?? null);

        $item = new LogNutritionItem(
            journal: $journal,
            foodName: $validated['food_name'],
            mealType: $validated['meal_type'] ?? 'meal',
            entry: $entry,
            eatenAt: $validated['eaten_at'] ?? null,
            calories: isset($validated['calories']) ? (float) $validated['calories'] : null,
            proteinG: isset($validated['protein_g']) ? (float) $validated['protein_g'] : null,
            carbsG: isset($validated['carbs_g']) ? (float) $validated['carbs_g'] : null,
            fatsG: isset($validated['fats_g']) ? (float) $validated['fats_g'] : null,
            fiberG: isset($validated['fiber_g']) ? (float) $validated['fiber_g'] : null,
            waterMl: isset($validated['water_ml']) ? (int) $validated['water_ml'] : null,
            measurementKind: $validated['measurement_kind'] ?? 'estimated',
            estimationSource: $validated['estimation_source'] ?? null,
            confidence: isset($validated['confidence']) ? (float) $validated['confidence'] : null,
            sourceRecord: $source,
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), $entry?->year, $entry?->month, $entry?->day, LlmAccessAction::WRITE)->execute();

        return response()->json(['nutrition_item' => $item], 201);
    }

    public function indexSocialInteractions(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $query = SocialInteraction::query()->where('journal_id', $journal->id)->with(['person', 'entity', 'sourceRecord']);
        if (is_string($request->input('channel')) && $request->input('channel') !== '') {
            $query->where('channel', $request->input('channel'));
        }
        if (is_string($request->input('from')) && $request->input('from') !== '') {
            $query->where('interacted_at', '>=', Date::parse($request->input('from'))->startOfDay());
        }
        if (is_string($request->input('to')) && $request->input('to') !== '') {
            $query->where('interacted_at', '<=', Date::parse($request->input('to'))->endOfDay());
        }

        return response()->json([
            'social_interactions' => $query->orderByDesc('interacted_at')->limit(500)->get(),
        ]);
    }

    public function storeSocialInteraction(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'person_name' => ['required', 'string', 'max:160'],
            'interaction_type' => ['nullable', 'string'],
            'channel' => ['nullable', 'string'],
            'date' => ['nullable', 'date'],
            'interacted_at' => ['nullable', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:0'],
            'initiator' => ['nullable', 'string'],
            'context' => ['nullable', 'string', 'max:255'],
            'shared_activity' => ['nullable', 'string', 'max:255'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'inference_level' => ['nullable', 'string'],
            'source' => ['nullable', 'array'],
        ]);

        $entry = $this->resolveEntry($journal, $validated['date'] ?? $validated['interacted_at'] ?? null);
        $source = $this->resolveSource($journal, $validated['source'] ?? null);

        $interaction = new LogSocialInteraction(
            journal: $journal,
            personName: $validated['person_name'],
            interactionType: $validated['interaction_type'] ?? 'conversation',
            channel: $validated['channel'] ?? 'in_person',
            entry: $entry,
            durationMinutes: isset($validated['duration_minutes']) ? (int) $validated['duration_minutes'] : null,
            initiator: $validated['initiator'] ?? null,
            context: $validated['context'] ?? null,
            sharedActivity: $validated['shared_activity'] ?? null,
            interactedAt: $validated['interacted_at'] ?? null,
            sourceRecord: $source,
            confidence: isset($validated['confidence']) ? (float) $validated['confidence'] : null,
            inferenceLevel: $validated['inference_level'] ?? 'observed',
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), $entry?->year, $entry?->month, $entry?->day, LlmAccessAction::WRITE)->execute();

        return response()->json(['social_interaction' => $interaction], 201);
    }

    public function indexTransactions(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $query = FinancialTransaction::query()->where('journal_id', $journal->id)->with('sourceRecord');
        if (is_string($request->input('transaction_type')) && $request->input('transaction_type') !== '') {
            $query->where('transaction_type', $request->input('transaction_type'));
        }
        if (is_string($request->input('category')) && $request->input('category') !== '') {
            $query->where('category', $request->input('category'));
        }
        if (is_string($request->input('from')) && $request->input('from') !== '') {
            $query->where('transacted_at', '>=', Date::parse($request->input('from'))->startOfDay());
        }
        if (is_string($request->input('to')) && $request->input('to') !== '') {
            $query->where('transacted_at', '<=', Date::parse($request->input('to'))->endOfDay());
        }

        return response()->json([
            'transactions' => $query->orderByDesc('transacted_at')->limit(500)->get(),
            'budgets' => FinancialBudget::query()->where('journal_id', $journal->id)->orderBy('category')->get(),
        ]);
    }

    public function storeTransaction(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'transaction_type' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:8'],
            'category' => ['nullable', 'string', 'max:80'],
            'merchant' => ['nullable', 'string', 'max:160'],
            'payment_method' => ['nullable', 'string', 'max:64'],
            'is_recurring' => ['nullable', 'boolean'],
            'is_subscription' => ['nullable', 'boolean'],
            'transaction_status' => ['nullable', 'string'],
            'date' => ['nullable', 'date'],
            'transacted_at' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:1000'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'inference_level' => ['nullable', 'string'],
            'source' => ['nullable', 'array'],
        ]);

        $entry = $this->resolveEntry($journal, $validated['date'] ?? $validated['transacted_at'] ?? null);
        $source = $this->resolveSource($journal, $validated['source'] ?? null);

        $tx = new LogFinancialTransaction(
            journal: $journal,
            transactionType: $validated['transaction_type'],
            amount: (float) $validated['amount'],
            currency: $validated['currency'] ?? 'EUR',
            category: $validated['category'] ?? null,
            merchant: $validated['merchant'] ?? null,
            paymentMethod: $validated['payment_method'] ?? null,
            isRecurring: (bool) ($validated['is_recurring'] ?? false),
            isSubscription: (bool) ($validated['is_subscription'] ?? false),
            transactionStatus: $validated['transaction_status'] ?? 'unverified',
            entry: $entry,
            transactedAt: $validated['transacted_at'] ?? null,
            description: $validated['description'] ?? null,
            sourceRecord: $source,
            confidence: isset($validated['confidence']) ? (float) $validated['confidence'] : null,
            inferenceLevel: $validated['inference_level'] ?? 'observed',
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), $entry?->year, $entry?->month, $entry?->day, LlmAccessAction::WRITE)->execute();

        return response()->json(['transaction' => $tx], 201);
    }

    public function storeDigitalActivity(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'screen_time_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'desktop_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'social_media_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'gaming_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'music_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'video_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'app_usage' => ['nullable', 'array'],
            'browser_activity' => ['nullable', 'array'],
            'content_consumed' => ['nullable', 'array'],
            'measurement_kind' => ['nullable', 'string'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'inference_level' => ['nullable', 'string'],
            'source' => ['nullable', 'array'],
        ]);

        $d = Date::parse($validated['date']);
        $entry = JournalEntry::query()->firstOrCreate([
            'journal_id' => $journal->id,
            'year' => $d->year,
            'month' => $d->month,
            'day' => $d->day,
        ]);
        $source = $this->resolveSource($journal, $validated['source'] ?? null);

        $record = new LogDigitalActivity(
            entry: $entry,
            screenTimeMinutes: isset($validated['screen_time_minutes']) ? (int) $validated['screen_time_minutes'] : null,
            desktopMinutes: isset($validated['desktop_minutes']) ? (int) $validated['desktop_minutes'] : null,
            socialMediaMinutes: isset($validated['social_media_minutes']) ? (int) $validated['social_media_minutes'] : null,
            gamingMinutes: isset($validated['gaming_minutes']) ? (int) $validated['gaming_minutes'] : null,
            musicMinutes: isset($validated['music_minutes']) ? (int) $validated['music_minutes'] : null,
            videoMinutes: isset($validated['video_minutes']) ? (int) $validated['video_minutes'] : null,
            appUsage: $validated['app_usage'] ?? null,
            browserActivity: $validated['browser_activity'] ?? null,
            contentConsumed: $validated['content_consumed'] ?? null,
            measurementKind: $validated['measurement_kind'] ?? 'measured',
            sourceRecord: $source,
            confidence: isset($validated['confidence']) ? (float) $validated['confidence'] : null,
            inferenceLevel: $validated['inference_level'] ?? 'observed',
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), $entry->year, $entry->month, $entry->day, LlmAccessAction::WRITE)->execute();

        return response()->json(['digital_activity' => $record], 201);
    }

    public function indexGoals(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $goals = Goal::query()
            ->where('journal_id', $journal->id)
            ->with(['milestones', 'progressLogs'])
            ->orderByDesc('updated_at')
            ->get()
            ->map(static fn(Goal $g): array => array_merge($g->toArray(), [
                'progress_percent' => $g->progressPercent(),
            ]))
            ->all();

        return response()->json(['goals' => $goals]);
    }

    public function storeGoal(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string'],
            'description' => ['nullable', 'string', 'max:2000'],
            'start_date' => ['nullable', 'date'],
            'target_date' => ['nullable', 'date'],
            'status' => ['nullable', 'string'],
            'target_value' => ['nullable', 'numeric'],
            'current_value' => ['nullable', 'numeric'],
            'unit' => ['nullable', 'string', 'max:40'],
            'linked_module' => ['nullable', 'string', 'max:64'],
            'milestones' => ['nullable', 'array'],
        ]);

        $goal = ManageGoal::create($journal, $validated, is_array($validated['milestones'] ?? null) ? $validated['milestones'] : []);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json([
            'goal' => array_merge($goal->toArray(), ['progress_percent' => $goal->progressPercent()]),
        ], 201);
    }

    public function storeGoalProgress(Request $request, string $accessKey, int $goal): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = Goal::query()->where('journal_id', $journal->id)->findOrFail($goal);

        $validated = $request->validate([
            'value' => ['required', 'numeric'],
            'recorded_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
            'is_cumulative' => ['nullable', 'boolean'],
            'source' => ['nullable', 'array'],
        ]);

        $entry = $this->resolveEntry($journal, $validated['recorded_date'] ?? null);
        $source = $this->resolveSource($journal, $validated['source'] ?? null);

        $log = ManageGoal::recordProgress(
            goal: $record,
            value: (float) $validated['value'],
            recordedDate: $validated['recorded_date'] ?? null,
            note: $validated['note'] ?? null,
            entry: $entry,
            sourceRecord: $source,
            isCumulative: (bool) ($validated['is_cumulative'] ?? false),
        );

        new LogJournalLlmAccess($journal, $request->fullUrl(), $entry?->year, $entry?->month, $entry?->day, LlmAccessAction::WRITE)->execute();

        return response()->json([
            'progress_log' => $log,
            'goal' => $record->fresh(['milestones']),
        ], 201);
    }

    private function resolveEntry(Journal $journal, ?string $dateStr): ?JournalEntry
    {
        if ($dateStr === null || mb_trim($dateStr) === '') {
            return null;
        }

        $d = Date::parse($dateStr);

        return JournalEntry::query()->firstOrCreate([
            'journal_id' => $journal->id,
            'year' => $d->year,
            'month' => $d->month,
            'day' => $d->day,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $raw
     */
    private function resolveSource(Journal $journal, ?array $raw): ?SourceRecord
    {
        if ($raw === null || !is_string($raw['source_type'] ?? null) || !is_string($raw['source_identifier'] ?? null)) {
            return null;
        }

        return new ResolveSourceRecord(
            journal: $journal,
            sourceType: $raw['source_type'],
            sourceIdentifier: $raw['source_identifier'],
            sourceTimestamp: is_string($raw['source_timestamp'] ?? null) ? $raw['source_timestamp'] : null,
            title: is_string($raw['title'] ?? null) ? $raw['title'] : null,
            excerpt: is_string($raw['excerpt'] ?? null) ? $raw['excerpt'] : null,
        )->execute();
    }
}
