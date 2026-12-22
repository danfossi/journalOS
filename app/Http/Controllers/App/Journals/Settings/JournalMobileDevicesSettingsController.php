<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Settings;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\MobileDevice;
use App\Models\MobileEvidenceItem;
use App\Services\MobileAgent\MobileCollectorRegistry;
use App\Services\MobileAgent\MobileEvidenceProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Sanctum\PersonalAccessToken;

final class JournalMobileDevicesSettingsController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $devices = MobileDevice::query()
            ->where('journal_id', $journal->id)
            ->withCount('evidenceItems')
            ->with(['checkpoints', 'diagnostics' => static function ($q): void {
                $q->orderByDesc('reported_at')->limit(5);
            }])
            ->orderByDesc('registered_at')
            ->get();

        $collectorCounts = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->selectRaw('collector_id, count(*) as total')
            ->groupBy('collector_id')
            ->pluck('total', 'collector_id')
            ->all();

        $recentEvidence = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->with(['journalEntry', 'device'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return view('app.journal.settings.mobile.index', [
            'journal' => $journal,
            'devices' => $devices,
            'collectors' => MobileCollectorRegistry::all(),
            'collectorCounts' => $collectorCounts,
            'recentEvidence' => $recentEvidence,
            'apiBaseUrl' => url('/api/mobile-agent/v1'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'device_uid' => ['nullable', 'string', 'min:4', 'max:128'],
            'enabled_collectors' => ['nullable', 'array'],
            'enabled_collectors.*' => ['string', 'max:64'],
            'ai_processing_consent' => ['nullable', 'boolean'],
            'retention_days' => ['nullable', 'integer', 'min:7', 'max:36500'],
        ]);

        $uid = is_string($validated['device_uid'] ?? null) && mb_trim($validated['device_uid']) !== ''
            ? mb_trim($validated['device_uid'])
            : 'android-' . Str::lower(Str::random(12));

        $token = $user->createToken(
            name: sprintf('mobile-agent:%s:%s', $uid, $validated['name']),
            abilities: ['mobile-agent'],
        );

        $device = MobileDevice::query()->updateOrCreate([
            'journal_id' => $journal->id,
            'device_uid' => $uid,
        ], [
            'user_id' => $user->id,
            'name' => $validated['name'],
            'platform' => 'android',
            'status' => MobileDevice::STATUS_ACTIVE,
            'personal_access_token_id' => $token->accessToken->id,
            'configured_collectors' => MobileCollectorRegistry::buildInitialCollectorConfig($validated['enabled_collectors'] ?? null),
            'sync_config' => [
                'sync_interval_minutes' => 15,
                'wifi_only_media' => true,
                'max_batch_size' => 250,
            ],
            'ai_processing_consent' => $request->boolean('ai_processing_consent', true),
            'retention_days' => isset($validated['retention_days']) ? (int) $validated['retention_days'] : null,
            'registered_at' => now(),
            'revoked_at' => null,
            'revocation_reason' => null,
        ]);

        return back()
            ->with('status', __('Mobile device ":name" paired successfully.', ['name' => $device->name]))
            ->with('paired_device_token', $token->plainTextToken)
            ->with('paired_device_uid', $device->device_uid);
    }

    public function updateCollectors(Request $request, string $slug, int $device): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = MobileDevice::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($device);

        $validated = $request->validate([
            'enabled_collectors' => ['nullable', 'array'],
            'enabled_collectors.*' => ['string', 'max:64'],
            'ai_processing_consent' => ['nullable', 'boolean'],
            'retention_days' => ['nullable', 'integer', 'min:7', 'max:36500'],
        ]);

        $record->update([
            'configured_collectors' => MobileCollectorRegistry::buildInitialCollectorConfig($validated['enabled_collectors'] ?? []),
            'ai_processing_consent' => $request->boolean('ai_processing_consent', false),
            'retention_days' => isset($validated['retention_days']) ? (int) $validated['retention_days'] : null,
        ]);

        return back()->with('status', __('Updated collector permissions for ":name".', ['name' => $record->name]));
    }

    public function revoke(Request $request, string $slug, int $device): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = MobileDevice::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($device);

        if ($record->personal_access_token_id !== null) {
            PersonalAccessToken::query()->whereKey($record->personal_access_token_id)->delete();
        }

        $record->update([
            'status' => MobileDevice::STATUS_REVOKED,
            'personal_access_token_id' => null,
            'revoked_at' => now(),
            'revocation_reason' => 'Revoked from Journal Settings UI',
        ]);

        return back()->with('status', __('Revoked device ":name". Its API token can no longer access JournalOS.', ['name' => $record->name]));
    }

    public function purgeEvidence(Request $request, string $slug, int $device, MobileEvidenceProcessor $processor): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = MobileDevice::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($device);

        $res = $processor->purgeDeviceEvidence($journal, $record);

        return back()->with('status', __(
            'Purged :count mobile evidence records and invalidated :sources derived sources for ":name".',
            ['count' => $res['deleted_evidence'], 'sources' => $res['invalidated_sources'], 'name' => $record->name],
        ));
    }
}
