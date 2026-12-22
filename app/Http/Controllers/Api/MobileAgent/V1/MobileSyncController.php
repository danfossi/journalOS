<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\MobileAgent\V1;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\MobileDevice;
use App\Models\MobileEvidenceItem;
use App\Models\MobileMediaUpload;
use App\Models\MobileSyncCheckpoint;
use App\Services\MobileAgent\MobileCollectorRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MobileSyncController extends Controller
{
    public function config(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');

        return response()->json([
            'data' => [
                'device_uid' => $device->device_uid,
                'status' => $device->status,
                'sync_config' => array_merge([
                    'sync_interval_minutes' => 15,
                    'wifi_only_media' => true,
                    'max_batch_size' => 250,
                    'retry_backoff_seconds' => [5, 30, 120, 600],
                ], $device->sync_config ?? []),
                'configured_collectors' => array_replace(
                    MobileCollectorRegistry::buildInitialCollectorConfig(),
                    is_array($device->configured_collectors) ? $device->configured_collectors : [],
                ),
                'compatibility' => MobileCollectorRegistry::compatibilityMetadata(),
            ],
        ]);
    }

    public function checkpoints(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');

        $checkpoints = MobileSyncCheckpoint::query()
            ->where('mobile_device_id', $device->id)
            ->orderBy('collector_id')
            ->get();

        $pendingUploads = MobileMediaUpload::query()
            ->where('mobile_device_id', $device->id)
            ->whereIn('status', ['initiated', 'uploading'])
            ->get(['upload_uid', 'media_kind', 'original_filename', 'chunk_count', 'received_chunks', 'status']);

        $pendingEvidenceCount = MobileEvidenceItem::query()
            ->where('mobile_device_id', $device->id)
            ->where('processing_status', 'pending')
            ->count();

        return response()->json([
            'data' => [
                'checkpoints' => $checkpoints,
                'resumable_uploads' => $pendingUploads,
                'pending_processing_count' => $pendingEvidenceCount,
            ],
        ]);
    }

    public function upsertCheckpoint(Request $request, string $collectorId): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        if (!MobileCollectorRegistry::exists($collectorId)) {
            return response()->json([
                'error' => [
                    'code' => 'UNKNOWN_COLLECTOR',
                    'message' => sprintf('Unknown collector_id "%s".', $collectorId),
                ],
            ], 422);
        }

        $validated = $request->validate([
            'cursor_token' => ['nullable', 'string', 'max:255'],
            'last_event_id' => ['nullable', 'string', 'max:160'],
            'last_occurred_at' => ['nullable', 'date'],
            'metadata' => ['nullable', 'array'],
        ]);

        $checkpoint = MobileSyncCheckpoint::query()->updateOrCreate([
            'mobile_device_id' => $device->id,
            'collector_id' => $collectorId,
        ], [
            'journal_id' => $journal->id,
            'cursor_token' => $validated['cursor_token'] ?? null,
            'last_event_id' => $validated['last_event_id'] ?? null,
            'last_occurred_at' => $validated['last_occurred_at'] ?? null,
            'last_synced_at' => now(),
            'metadata' => $validated['metadata'] ?? null,
        ]);

        return response()->json(['data' => ['checkpoint' => $checkpoint]]);
    }
}
