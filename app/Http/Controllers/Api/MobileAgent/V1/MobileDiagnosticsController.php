<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\MobileAgent\V1;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\MobileDevice;
use App\Models\MobileDeviceDiagnostic;
use App\Models\MobileEvidenceItem;
use App\Models\MobileSyncBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MobileDiagnosticsController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'diagnostic_type' => ['required', 'string', 'in:' . implode(',', MobileDeviceDiagnostic::DIAGNOSTIC_TYPES)],
            'severity' => ['nullable', 'string', 'in:' . implode(',', MobileDeviceDiagnostic::SEVERITIES)],
            'collector_id' => ['nullable', 'string', 'max:64'],
            'summary' => ['required', 'string', 'max:255'],
            'payload' => ['nullable', 'array'],
            'reported_at' => ['nullable', 'date'],
        ]);

        $diag = MobileDeviceDiagnostic::query()->create([
            'journal_id' => $journal->id,
            'mobile_device_id' => $device->id,
            'diagnostic_type' => $validated['diagnostic_type'],
            'severity' => $validated['severity'] ?? 'info',
            'collector_id' => $validated['collector_id'] ?? null,
            'summary' => $validated['summary'],
            'payload' => $validated['payload'] ?? null,
            'reported_at' => $validated['reported_at'] ?? now(),
        ]);

        if ($validated['diagnostic_type'] === 'capability_change' && is_array($validated['payload']['granted_capabilities'] ?? null)) {
            $device->update(['granted_capabilities' => $validated['payload']['granted_capabilities']]);
        }

        return response()->json(['data' => ['diagnostic' => $diag]], 201);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');

        $recentDiagnostics = MobileDeviceDiagnostic::query()
            ->where('mobile_device_id', $device->id)
            ->orderByDesc('reported_at')
            ->limit(50)
            ->get();

        $evidenceSummary = MobileEvidenceItem::query()
            ->where('mobile_device_id', $device->id)
            ->selectRaw('collector_id, processing_status, count(*) as total')
            ->groupBy('collector_id', 'processing_status')
            ->get();

        $recentBatches = MobileSyncBatch::query()
            ->where('mobile_device_id', $device->id)
            ->orderByDesc('received_at')
            ->limit(15)
            ->get();

        return response()->json([
            'data' => [
                'device_status' => $device->status,
                'last_synced_at' => $device->last_synced_at?->toIso8601String(),
                'evidence_summary' => $evidenceSummary,
                'recent_batches' => $recentBatches,
                'recent_diagnostics' => $recentDiagnostics,
            ],
        ]);
    }
}
