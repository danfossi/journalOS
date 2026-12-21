<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\MobileAgent\V1;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\MobileDevice;
use App\Models\MobileEvidenceItem;
use App\Models\MobileSyncBatch;
use App\Models\MobileSyncCheckpoint;
use App\Services\MobileAgent\MobileEvidenceProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MobileEvidenceController extends Controller
{
    public function store(Request $request, MobileEvidenceProcessor $processor): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $result = $processor->ingestSingle($journal, $device, $request->all());

        if ($result['status'] === 'rejected') {
            return response()->json([
                'error' => $result['error'] ?? [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'Evidence record rejected.',
                ],
            ], 422);
        }

        $ev = $result['evidence'];

        return response()->json([
            'data' => [
                'status' => $result['status'],
                'duplicate' => $result['duplicate'],
                'event_id' => $ev?->event_id,
                'server_evidence_id' => $ev?->id,
                'source_record_id' => $ev?->source_record_id,
                'journal_entry_id' => $ev?->journal_entry_id,
                'life_event_id' => $ev?->life_event_id,
                'processing_status' => $ev?->processing_status,
                'processing_notes' => $ev?->processing_notes,
                'received_at' => $ev?->received_at?->toIso8601String(),
            ],
        ], $result['duplicate'] ? 200 : 201);
    }

    public function storeBatch(Request $request, MobileEvidenceProcessor $processor): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'batch_uid' => ['required', 'string', 'min:4', 'max:128'],
            'schema_version' => ['nullable', 'string', 'max:32'],
            'records' => ['required', 'array', 'min:1', 'max:500'],
            'checkpoint_collector_id' => ['nullable', 'string', 'max:64'],
            'checkpoint_cursor' => ['nullable', 'string', 'max:255'],
        ]);

        $res = $processor->ingestBatch(
            journal: $journal,
            device: $device,
            batchUid: $validated['batch_uid'],
            schemaVersion: (string) ($validated['schema_version'] ?? '1.0'),
            records: $validated['records'],
            checkpointCollector: $validated['checkpoint_collector_id'] ?? null,
            checkpointCursor: $validated['checkpoint_cursor'] ?? null,
        );

        $batch = $res['batch'];
        $checkpoints = MobileSyncCheckpoint::query()
            ->where('mobile_device_id', $device->id)
            ->get();

        return response()->json([
            'data' => [
                'batch_uid' => $batch->batch_uid,
                'idempotent_replay' => $res['idempotent_replay'],
                'status' => $batch->status,
                'submitted_count' => $batch->submitted_count,
                'accepted_count' => $batch->accepted_count,
                'duplicate_count' => $batch->duplicate_count,
                'rejected_count' => $batch->rejected_count,
                'processed_count' => $batch->processed_count,
                'accepted_event_ids' => $batch->accepted_event_ids ?? [],
                'duplicate_event_ids' => $batch->duplicate_event_ids ?? [],
                'rejected_records' => $batch->rejected_records ?? [],
                'received_at' => $batch->received_at->toIso8601String(),
                'processed_at' => $batch->processed_at?->toIso8601String(),
                'checkpoints' => $checkpoints,
            ],
        ], $res['idempotent_replay'] ? 200 : 201);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $query = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('mobile_device_id', $device->id)
            ->orderByDesc('received_at');

        if ($request->filled('collector_id')) {
            $query->where('collector_id', (string) $request->query('collector_id'));
        }
        if ($request->filled('processing_status')) {
            $query->where('processing_status', (string) $request->query('processing_status'));
        }
        if ($request->filled('event_id')) {
            $query->where('event_id', (string) $request->query('event_id'));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $paginated = $query->paginate($perPage);

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
            ],
        ]);
    }

    public function showBatch(Request $request, string $batchUid): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');

        $batch = MobileSyncBatch::query()
            ->where('mobile_device_id', $device->id)
            ->where('batch_uid', $batchUid)
            ->firstOrFail();

        return response()->json(['data' => $batch]);
    }
}
