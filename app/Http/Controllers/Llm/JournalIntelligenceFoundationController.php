<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\Intelligence\CorrectDataAssertion;
use App\Actions\Intelligence\InvalidateSourceRecord;
use App\Actions\Intelligence\MergeEntities;
use App\Actions\Intelligence\MergeLifeEvents;
use App\Actions\Intelligence\RecordDataAssertion;
use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\Intelligence\ResolveEntity;
use App\Actions\Intelligence\ResolveSourceRecord;
use App\Actions\LogJournalLlmAccess;
use App\Enums\LlmAccessAction;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Models\DataAssertion;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\LifeEvent;
use App\Models\SourceRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class JournalIntelligenceFoundationController extends Controller
{
    public function indexAssertions(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $query = DataAssertion::query()
            ->where('journal_id', $journal->id)
            ->with(['evidences.sourceRecord', 'subjectEntity']);

        if (!$request->boolean('include_invalidated')) {
            $query->whereNull('invalidated_at');
        }
        if (is_string($request->input('domain')) && $request->input('domain') !== '') {
            $query->where('domain', $request->input('domain'));
        }
        if (is_string($request->input('attribute_key')) && $request->input('attribute_key') !== '') {
            $query->where('attribute_key', $request->input('attribute_key'));
        }
        if (is_string($request->input('inference_level')) && $request->input('inference_level') !== '') {
            $query->where('inference_level', $request->input('inference_level'));
        }
        if ($request->boolean('conflicts_only')) {
            $query->whereNotNull('conflict_group_key');
        }

        $items = $query->orderByDesc('observed_at')->orderByDesc('id')->limit(200)->get();

        return response()->json(['data' => $items], 200);
    }

    public function storeAssertion(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:64'],
            'attribute_key' => ['required', 'string', 'max:120'],
            'value' => ['nullable'],
            'unit' => ['nullable', 'string', 'max:40'],
            'assertion_kind' => ['nullable', 'string'],
            'missing_state' => ['nullable', 'string'],
            'inference_level' => ['nullable', 'string'],
            'verification_status' => ['nullable', 'string'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'extraction_method' => ['nullable', 'string', 'max:80'],
            'valid_from' => ['nullable', 'string'],
            'valid_to' => ['nullable', 'string'],
            'observed_at' => ['nullable', 'string'],
            'source_type' => ['nullable', 'string'],
            'source_identifier' => ['nullable', 'string', 'max:255'],
            'source_timestamp' => ['nullable', 'string'],
            'evidence_excerpt' => ['nullable', 'string'],
            'subject_type' => ['nullable', 'string'],
            'subject_name' => ['nullable', 'string', 'max:160'],
        ]);

        $source = null;
        if (!empty($validated['source_type']) && !empty($validated['source_identifier'])) {
            $source = new ResolveSourceRecord(
                journal: $journal,
                sourceType: $validated['source_type'],
                sourceIdentifier: $validated['source_identifier'],
                sourceTimestamp: $validated['source_timestamp'] ?? null,
                excerpt: $validated['evidence_excerpt'] ?? null,
            )->execute();
        }

        $subject = null;
        if (!empty($validated['subject_type']) && !empty($validated['subject_name'])) {
            $subject = new ResolveEntity($journal, $validated['subject_type'], $validated['subject_name'])->execute();
        }

        $assertion = new RecordDataAssertion(
            journal: $journal,
            domain: $validated['domain'],
            attributeKey: $validated['attribute_key'],
            value: $validated['value'] ?? null,
            unit: $validated['unit'] ?? null,
            assertionKind: $validated['assertion_kind'] ?? 'fact',
            missingState: $validated['missing_state'] ?? 'true',
            inferenceLevel: $validated['inference_level'] ?? 'extracted',
            verificationStatus: $validated['verification_status'] ?? 'unverified',
            confidence: isset($validated['confidence']) ? (float) $validated['confidence'] : null,
            extractionMethod: $validated['extraction_method'] ?? 'llm_api',
            subjectEntity: $subject,
            validFrom: $validated['valid_from'] ?? null,
            validTo: $validated['valid_to'] ?? null,
            observedAt: $validated['observed_at'] ?? null,
            evidences: $source !== null ? [['source' => $source, 'excerpt' => $validated['evidence_excerpt'] ?? null]] : [],
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['data' => $assertion], 201);
    }

    public function updateAssertion(Request $request, string $accessKey, int $assertion): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = DataAssertion::query()->where('journal_id', $journal->id)->findOrFail($assertion);

        $validated = $request->validate([
            'value' => ['sometimes'],
            'verification_status' => ['sometimes', 'string'],
            'invalidate' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $status = isset($validated['verification_status'])
            ? VerificationStatus::tryFrom($validated['verification_status'])
            : null;

        $updated = new CorrectDataAssertion(
            assertion: $record,
            newValue: $validated['value'] ?? null,
            updateValue: array_key_exists('value', $validated),
            verificationStatus: $status,
            invalidate: (bool) ($validated['invalidate'] ?? false),
            reason: $validated['reason'] ?? null,
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['data' => $updated], 200);
    }

    public function indexEvents(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $query = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->with(['eventSources.sourceRecord', 'entities', 'outgoingRelations', 'attachments']);

        if (is_string($request->input('from')) && $request->input('from') !== '') {
            $query->where('event_date', '>=', $request->input('from'));
        }
        if (is_string($request->input('to')) && $request->input('to') !== '') {
            $query->where('event_date', '<=', $request->input('to'));
        }
        if (is_string($request->input('event_type')) && $request->input('event_type') !== '') {
            $query->where('event_type', $request->input('event_type'));
        }

        return response()->json([
            'data' => $query->orderByDesc('event_date')->orderByDesc('id')->limit(200)->get(),
        ], 200);
    }

    public function storeEvent(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'event_type' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'event_date' => ['nullable', 'string'],
            'started_at' => ['nullable', 'string'],
            'ended_at' => ['nullable', 'string'],
            'duration_minutes' => ['nullable', 'integer', 'min:0'],
            'temporal_precision' => ['nullable', 'string'],
            'date_uncertainty' => ['nullable', 'string', 'max:120'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string'],
            'inference_level' => ['nullable', 'string'],
            'verification_status' => ['nullable', 'string'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'source_type' => ['nullable', 'string'],
            'source_identifier' => ['nullable', 'string', 'max:255'],
            'source_timestamp' => ['nullable', 'string'],
            'evidence_excerpt' => ['nullable', 'string'],
            'people' => ['sometimes', 'array'],
            'locations' => ['sometimes', 'array'],
            'organizations' => ['sometimes', 'array'],
            'projects' => ['sometimes', 'array'],
            'activities' => ['sometimes', 'array'],
            'related_modules' => ['sometimes', 'array'],
            'allow_auto_fusion' => ['sometimes', 'boolean'],
        ]);

        $source = null;
        if (!empty($validated['source_type']) && !empty($validated['source_identifier'])) {
            $source = new ResolveSourceRecord(
                journal: $journal,
                sourceType: $validated['source_type'],
                sourceIdentifier: $validated['source_identifier'],
                sourceTimestamp: $validated['source_timestamp'] ?? null,
                excerpt: $validated['evidence_excerpt'] ?? null,
            )->execute();
        }

        $result = new RecordLifeEvent(
            journal: $journal,
            eventType: $validated['event_type'],
            name: $validated['name'],
            description: $validated['description'] ?? null,
            eventDate: $validated['event_date'] ?? null,
            startedAt: $validated['started_at'] ?? null,
            endedAt: $validated['ended_at'] ?? null,
            durationMinutes: isset($validated['duration_minutes']) ? (int) $validated['duration_minutes'] : null,
            temporalPrecision: $validated['temporal_precision'] ?? 'day',
            dateUncertainty: $validated['date_uncertainty'] ?? null,
            timezone: $validated['timezone'] ?? null,
            status: $validated['status'] ?? 'actual',
            inferenceLevel: $validated['inference_level'] ?? 'extracted',
            verificationStatus: $validated['verification_status'] ?? 'unverified',
            confidence: isset($validated['confidence']) ? (float) $validated['confidence'] : null,
            extractionMethod: 'llm_api',
            sourceRecord: $source,
            evidenceExcerpt: $validated['evidence_excerpt'] ?? null,
            people: $validated['people'] ?? [],
            locations: $validated['locations'] ?? [],
            organizations: $validated['organizations'] ?? [],
            projects: $validated['projects'] ?? [],
            activities: $validated['activities'] ?? [],
            relatedModules: $validated['related_modules'] ?? [],
            allowAutoFusion: (bool) ($validated['allow_auto_fusion'] ?? true),
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json($result, 200);
    }

    public function mergeEvents(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'source_event_id' => ['required', 'integer'],
            'target_event_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $source = LifeEvent::query()->where('journal_id', $journal->id)->findOrFail($validated['source_event_id']);
        $target = LifeEvent::query()->where('journal_id', $journal->id)->findOrFail($validated['target_event_id']);

        $merged = new MergeLifeEvents($source, $target, reason: $validated['reason'] ?? null)->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['data' => $merged], 200);
    }

    public function indexEntities(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $query = JournalEntity::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_entity_id')
            ->with('aliases');

        if (is_string($request->input('entity_type')) && $request->input('entity_type') !== '') {
            $query->where('entity_type', $request->input('entity_type'));
        }

        return response()->json(['data' => $query->orderBy('canonical_name')->limit(300)->get()], 200);
    }

    public function mergeEntities(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'source_entity_id' => ['required', 'integer'],
            'target_entity_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $source = JournalEntity::query()->where('journal_id', $journal->id)->findOrFail($validated['source_entity_id']);
        $target = JournalEntity::query()->where('journal_id', $journal->id)->findOrFail($validated['target_entity_id']);

        $merge = new MergeEntities($source, $target, reason: $validated['reason'] ?? null)->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['data' => $merge], 200);
    }

    public function invalidateSource(Request $request, string $accessKey, int $source): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = SourceRecord::query()->where('journal_id', $journal->id)->findOrFail($source);

        $result = new InvalidateSourceRecord(
            sourceRecord: $record,
            reason: is_string($request->input('reason')) ? $request->input('reason') : 'Source invalidated via LLM API',
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json($result, 200);
    }
}
