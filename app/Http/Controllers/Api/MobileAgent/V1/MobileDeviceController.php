<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\MobileAgent\V1;

use App\Http\Controllers\Controller;
use App\Jobs\LogUserAction;
use App\Models\Journal;
use App\Models\MobileDevice;
use App\Models\User;
use App\Services\MobileAgent\MobileCollectorRegistry;
use App\Services\MobileAgent\MobileEvidenceProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

final class MobileDeviceController extends Controller
{
    public function meta(): JsonResponse
    {
        return response()->json([
            'data' => MobileCollectorRegistry::compatibilityMetadata(),
        ]);
    }

    public function collectors(): JsonResponse
    {
        return response()->json([
            'data' => [
                'api_version' => MobileCollectorRegistry::API_VERSION,
                'collectors' => array_values(MobileCollectorRegistry::all()),
            ],
        ]);
    }

    /**
     * Register (or re-bind) an Android mobile device and issue a dedicated device-scoped Sanctum token.
     * Supports authenticating either via existing Sanctum user Bearer token OR email + password.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['nullable', 'string', 'email'],
            'password' => ['nullable', 'string'],
            'journal_id' => ['nullable', 'integer'],
            'device_uid' => ['required', 'string', 'min:4', 'max:128'],
            'name' => ['required', 'string', 'max:160'],
            'platform' => ['nullable', 'string', 'in:android'],
            'os_version' => ['nullable', 'string', 'max:64'],
            'app_version' => ['nullable', 'string', 'max:64'],
            'granted_capabilities' => ['nullable', 'array'],
            'granted_capabilities.*' => ['string', 'max:120'],
            'requested_collectors' => ['nullable', 'array'],
            'requested_collectors.*' => ['string', 'max:64'],
            'ai_processing_consent' => ['nullable', 'boolean'],
        ]);

        $user = $request->user('sanctum');
        if ($user === null) {
            if (!is_string($validated['email'] ?? null) || !is_string($validated['password'] ?? null)) {
                return response()->json([
                    'error' => [
                        'code' => 'AUTH_REQUIRED',
                        'message' => 'Provide either a valid user Bearer token or email + password to register a device.',
                    ],
                ], 401);
            }

            $candidate = User::query()
                ->get()
                ->first(static fn(User $u): bool => mb_strtolower((string) $u->email) === mb_strtolower($validated['email']));

            if ($candidate === null || !Hash::check($validated['password'], $candidate->password)) {
                return response()->json([
                    'error' => [
                        'code' => 'INVALID_CREDENTIALS',
                        'message' => 'Invalid email or password.',
                    ],
                ], 401);
            }
            $user = $candidate;
        }

        $journalQuery = Journal::query()->where('user_id', $user->id);
        $journal = isset($validated['journal_id'])
            ? $journalQuery->find((int) $validated['journal_id'])
            : $journalQuery->orderBy('id')->first();

        if ($journal === null) {
            return response()->json([
                'error' => [
                    'code' => 'JOURNAL_NOT_FOUND',
                    'message' => 'Target journal not found or unauthorized.',
                ],
            ], 404);
        }

        $existing = MobileDevice::query()
            ->where('journal_id', $journal->id)
            ->where('device_uid', $validated['device_uid'])
            ->first();

        if ($existing !== null && $existing->personal_access_token_id !== null) {
            PersonalAccessToken::query()->whereKey($existing->personal_access_token_id)->delete();
        }

        $newToken = $user->createToken(
            name: sprintf('mobile-agent:%s:%s', $validated['device_uid'], $validated['name']),
            abilities: ['mobile-agent'],
        );

        $collectorConfig = ($existing !== null && $existing->configured_collectors !== null)
            ? $existing->configured_collectors
            : MobileCollectorRegistry::buildInitialCollectorConfig($validated['requested_collectors'] ?? null);

        $defaultSyncConfig = [
            'sync_interval_minutes' => 15,
            'wifi_only_media' => true,
            'max_batch_size' => 250,
        ];

        $device = MobileDevice::query()->updateOrCreate([
            'journal_id' => $journal->id,
            'device_uid' => $validated['device_uid'],
        ], [
            'user_id' => $user->id,
            'name' => $validated['name'],
            'platform' => $validated['platform'] ?? 'android',
            'os_version' => $validated['os_version'] ?? null,
            'app_version' => $validated['app_version'] ?? null,
            'status' => MobileDevice::STATUS_ACTIVE,
            'personal_access_token_id' => $newToken->accessToken->id,
            'granted_capabilities' => $validated['granted_capabilities'] ?? ($existing !== null ? ($existing->granted_capabilities ?? []) : []),
            'configured_collectors' => $collectorConfig,
            'sync_config' => ($existing !== null && $existing->sync_config !== null) ? $existing->sync_config : $defaultSyncConfig,
            'ai_processing_consent' => (bool) ($validated['ai_processing_consent'] ?? ($existing !== null ? $existing->ai_processing_consent : true)),
            'registered_at' => $existing !== null ? $existing->registered_at : now(),
            'last_activity_at' => now(),
            'revoked_at' => null,
            'revocation_reason' => null,
        ]);

        LogUserAction::dispatch(
            user: $user,
            journal: $journal,
            action: 'mobile_device_registered',
            description: sprintf('Registered mobile device "%s" (%s)', $device->name, $device->device_uid),
        )->onQueue('low');

        return response()->json([
            'data' => [
                'device' => $this->serializeDevice($device),
                'auth' => [
                    'token_type' => 'Bearer',
                    'device_token' => $newToken->plainTextToken,
                    'abilities' => ['mobile-agent'],
                ],
                'compatibility' => MobileCollectorRegistry::compatibilityMetadata(),
            ],
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $devices = MobileDevice::query()
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity_at')
            ->get()
            ->map(fn(MobileDevice $d): array => $this->serializeDevice($d))
            ->all();

        return response()->json(['data' => ['devices' => $devices]]);
    }

    public function showCurrent(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');

        return response()->json([
            'data' => [
                'device' => $this->serializeDevice($device),
                'collectors_registry' => MobileCollectorRegistry::all(),
                'compatibility' => MobileCollectorRegistry::compatibilityMetadata(),
            ],
        ]);
    }

    public function updateCurrent(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'os_version' => ['nullable', 'string', 'max:64'],
            'app_version' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', 'in:active,paused'],
            'granted_capabilities' => ['nullable', 'array'],
            'granted_capabilities.*' => ['string', 'max:120'],
            'configured_collectors' => ['nullable', 'array'],
            'sync_config' => ['nullable', 'array'],
            'ai_processing_consent' => ['nullable', 'boolean'],
        ]);

        if (isset($validated['name'])) {
            $device->name = $validated['name'];
        }
        if (array_key_exists('os_version', $validated)) {
            $device->os_version = $validated['os_version'];
        }
        if (array_key_exists('app_version', $validated)) {
            $device->app_version = $validated['app_version'];
        }
        if (isset($validated['status'])) {
            $device->status = $validated['status'];
        }
        if (isset($validated['granted_capabilities'])) {
            $device->granted_capabilities = $validated['granted_capabilities'];
        }
        if (isset($validated['configured_collectors'])) {
            $merged = is_array($device->configured_collectors) ? $device->configured_collectors : [];
            foreach ($validated['configured_collectors'] as $cid => $cfg) {
                if (is_string($cid) && MobileCollectorRegistry::exists($cid)) {
                    $enabled = is_array($cfg) ? (bool) ($cfg['enabled'] ?? false) : (bool) $cfg;
                    $merged[$cid] = [
                        'enabled' => $enabled,
                        'updated_at' => now()->toIso8601String(),
                    ];
                }
            }
            $device->configured_collectors = $merged;
        }
        if (isset($validated['sync_config'])) {
            $device->sync_config = array_merge($device->sync_config ?? [], $validated['sync_config']);
        }
        if (isset($validated['ai_processing_consent'])) {
            $device->ai_processing_consent = (bool) $validated['ai_processing_consent'];
        }

        $device->save();

        return response()->json([
            'data' => ['device' => $this->serializeDevice($device)],
        ]);
    }

    public function rotateToken(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        $user = $request->user();

        $oldPatId = $device->personal_access_token_id;
        $newToken = $user->createToken(
            name: sprintf('mobile-agent:%s:%s', $device->device_uid, $device->name),
            abilities: ['mobile-agent'],
        );

        $device->update([
            'personal_access_token_id' => $newToken->accessToken->id,
            'last_activity_at' => now(),
        ]);

        if ($oldPatId !== null) {
            PersonalAccessToken::query()->whereKey($oldPatId)->delete();
        }

        return response()->json([
            'data' => [
                'device_id' => $device->id,
                'device_uid' => $device->device_uid,
                'token_type' => 'Bearer',
                'device_token' => $newToken->plainTextToken,
            ],
        ]);
    }

    public function revokeCurrent(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');

        $this->revokeDeviceRecord($device, 'Self-revoked by mobile client');

        return response()->json([
            'data' => [
                'revoked' => true,
                'device_uid' => $device->device_uid,
            ],
        ]);
    }

    public function revokeById(Request $request, int $device): JsonResponse
    {
        $record = MobileDevice::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($device);

        $this->revokeDeviceRecord($record, (string) $request->input('reason', 'Revoked by user'));

        return response()->json([
            'data' => [
                'revoked' => true,
                'device_id' => $record->id,
                'device_uid' => $record->device_uid,
            ],
        ]);
    }

    /**
     * Issue a short-lived, single-use signed SSO URL so the Android agent can open JournalOS
     * directly inside its in-app WebView without storing user passwords on the device.
     */
    public function createWebSession(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $allowedSections = [
            'today',
            'syntheses',
            'timeline',
            'analytics',
            'owner_intelligence',
            'intelligence',
            'search',
            'people',
            'graph',
            'reports',
            'goals',
            'decisions',
            'finance',
            'media',
            'settings',
        ];

        $validated = $request->validate([
            'section' => ['nullable', 'string', 'in:' . implode(',', $allowedSections)],
        ]);

        $section = (string) ($validated['section'] ?? 'today');
        $nonce = Str::random(40);
        $expiresAt = now()->addSeconds(90);

        Cache::put("mobile_sso:{$device->id}:{$nonce}", [
            'user_id' => $device->user_id,
            'journal_id' => $journal->id,
            'section' => $section,
        ], $expiresAt);

        $relativeSigned = URL::temporarySignedRoute(
            'mobile.sso.consume',
            $expiresAt,
            ['device' => $device->id, 'nonce' => $nonce],
            absolute: false,
        );

        $baseOrigin = mb_rtrim($request->getSchemeAndHttpHost(), '/');
        $slug = $journal->slug;
        $today = now();

        $sectionUrls = [
            'today' => $baseOrigin . route('journal.entry.show', ['slug' => $slug, 'year' => $today->year, 'month' => $today->month, 'day' => $today->day], absolute: false),
            'syntheses' => $baseOrigin . route('journal.syntheses.index', ['slug' => $slug], absolute: false),
            'timeline' => $baseOrigin . route('journal.timeline.index', ['slug' => $slug], absolute: false),
            'analytics' => $baseOrigin . route('journal.analytics.index', ['slug' => $slug], absolute: false),
            'owner_intelligence' => $baseOrigin . route('journal.owner-intelligence.index', ['slug' => $slug], absolute: false),
            'intelligence' => $baseOrigin . route('journal.intelligence.index', ['slug' => $slug], absolute: false),
            'search' => $baseOrigin . route('journal.search.index', ['slug' => $slug], absolute: false),
            'people' => $baseOrigin . route('journal.people.index', ['slug' => $slug], absolute: false),
            'graph' => $baseOrigin . route('journal.graph.index', ['slug' => $slug], absolute: false),
            'reports' => $baseOrigin . route('journal.reports.index', ['slug' => $slug], absolute: false),
            'goals' => $baseOrigin . route('journal.goals.index', ['slug' => $slug], absolute: false),
            'decisions' => $baseOrigin . route('journal.decisions.index', ['slug' => $slug], absolute: false),
            'finance' => $baseOrigin . route('journal.finance.index', ['slug' => $slug], absolute: false),
            'media' => $baseOrigin . route('journal.media.index', ['slug' => $slug], absolute: false),
            'settings' => $baseOrigin . route('journal.settings.mobile.index', ['slug' => $slug], absolute: false),
        ];

        return response()->json([
            'data' => [
                'login_url' => $baseOrigin . $relativeSigned,
                'target_url' => $sectionUrls[$section] ?? $sectionUrls['today'],
                'journal_slug' => $slug,
                'expires_at' => $expiresAt->toIso8601String(),
                'sections' => $sectionUrls,
            ],
        ]);
    }

    public function purgeEvidence(Request $request, MobileEvidenceProcessor $processor): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $collectorId = is_string($request->input('collector_id')) ? $request->input('collector_id') : null;
        $res = $processor->purgeDeviceEvidence($journal, $device, $collectorId);

        return response()->json(['data' => $res]);
    }

    private function revokeDeviceRecord(MobileDevice $device, string $reason): void
    {
        if ($device->personal_access_token_id !== null) {
            PersonalAccessToken::query()->whereKey($device->personal_access_token_id)->delete();
        }

        $device->update([
            'status' => MobileDevice::STATUS_REVOKED,
            'personal_access_token_id' => null,
            'revoked_at' => now(),
            'revocation_reason' => mb_substr($reason, 0, 255),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDevice(MobileDevice $device): array
    {
        return [
            'id' => $device->id,
            'journal_id' => $device->journal_id,
            'device_uid' => $device->device_uid,
            'name' => $device->name,
            'platform' => $device->platform,
            'os_version' => $device->os_version,
            'app_version' => $device->app_version,
            'status' => $device->status,
            'granted_capabilities' => $device->granted_capabilities ?? [],
            'configured_collectors' => array_replace(
                MobileCollectorRegistry::buildInitialCollectorConfig(),
                is_array($device->configured_collectors) ? $device->configured_collectors : [],
            ),
            'sync_config' => $device->sync_config ?? [],
            'ai_processing_consent' => $device->ai_processing_consent,
            'retention_days' => $device->retention_days,
            'registered_at' => $device->registered_at->toIso8601String(),
            'last_synced_at' => $device->last_synced_at?->toIso8601String(),
            'last_activity_at' => $device->last_activity_at?->toIso8601String(),
            'revoked_at' => $device->revoked_at?->toIso8601String(),
        ];
    }
}
