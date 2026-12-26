<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Settings;

use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalConnector;
use App\Services\Intelligence\ConnectorManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class JournalIntegrationsSettingsController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $connectors = JournalConnector::query()
            ->where('journal_id', $journal->id)
            ->with(['syncLogs' => static function ($q): void {
                $q->orderByDesc('started_at')->limit(5);
            }])
            ->orderByDesc('created_at')
            ->get();

        return view('app.journal.settings.integrations.index', [
            'journal' => $journal,
            'connectors' => $connectors,
            'providers' => ConnectorManager::availableProviders(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $providers = array_keys(ConnectorManager::availableProviders());
        $validated = $request->validate([
            'provider_key' => ['required', 'string', 'in:' . implode(',', $providers)],
            'name' => ['required', 'string', 'max:160'],
            'sync_schedule' => ['nullable', 'string', 'in:manual,hourly,daily'],
        ]);

        $secret = $validated['provider_key'] === 'incoming_webhook'
            ? 'whsec_' . Str::random(36)
            : null;

        $connector = JournalConnector::query()->create([
            'journal_id' => $journal->id,
            'provider_key' => $validated['provider_key'],
            'name' => mb_trim($validated['name']),
            'status' => 'configured',
            'webhook_secret' => $secret,
            'sync_schedule' => $validated['sync_schedule'] ?? 'manual',
        ]);

        $redirect = back()->with('status', __('Connector ":name" created.', ['name' => $connector->name]));
        if ($secret !== null) {
            $redirect = $redirect->with('webhook_secret_created', $secret);
        }

        return $redirect;
    }

    public function ingestFile(Request $request, string $slug, int $connector, ConnectorManager $manager): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = JournalConnector::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($connector);

        $request->validate([
            'import_file' => ['required', 'file', 'max:51200'],
        ]);

        $file = $request->file('import_file');
        $raw = (string) file_get_contents($file->getRealPath());
        $originalName = $file->getClientOriginalName();
        $sha256 = hash('sha256', $raw);

        $existingRaw = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->where('sha256', $sha256)
            ->where('is_raw_source', true)
            ->first();

        if ($existingRaw === null) {
            $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName) ?: 'upload.bin';
            $safeName = mb_substr($safeName, -120);
            $relativePath = sprintf('journals/%d/raw_sources/%s_%s', $journal->id, $sha256, $safeName);
            Storage::disk('local')->put($relativePath, $raw);

            JournalAttachment::query()->create([
                'journal_id' => $journal->id,
                'is_raw_source' => true,
                'disk' => 'local',
                'storage_path' => $relativePath,
                'original_filename' => TextSanitizer::plainText($originalName),
                'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                'size_bytes' => mb_strlen($raw, '8bit'),
                'sha256' => $sha256,
                'source_reference' => 'connector:' . $record->provider_key,
                'metadata' => [
                    'connector_id' => $record->id,
                    'provider_key' => $record->provider_key,
                ],
            ]);
        }

        $log = $manager->ingestPayload(
            $journal,
            $record,
            $raw,
            'manual_upload',
            $originalName,
            ['queue_ai_synthesis' => $request->boolean('run_ai_synthesis', false)],
        );

        return back()->with('status', $log->summary ?? __('Import completed.'));
    }

    public function destroy(Request $request, string $slug, int $connector): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        JournalConnector::query()
            ->where('journal_id', $journal->id)
            ->whereKey($connector)
            ->delete();

        return back()->with('status', __('Connector deleted.'));
    }

    /**
     * Public signed webhook ingestion endpoint (`POST /api/webhooks/connectors/{connector}`).
     */
    public function receiveWebhook(Request $request, int $connector, ConnectorManager $manager): JsonResponse
    {
        $record = JournalConnector::query()->with('journal')->findOrFail($connector);
        if ($record->provider_key !== 'incoming_webhook' || $record->journal === null || $record->webhook_secret === null) {
            return response()->json(['error' => 'Webhook connector inactive.'], 404);
        }

        $provided = $request->bearerToken() ?? (string) $request->header('X-Webhook-Secret', '');
        if ($provided === '' || !hash_equals($record->webhook_secret, $provided)) {
            return response()->json(['error' => 'Invalid webhook secret.'], 401);
        }

        $log = $manager->ingestPayload($record->journal, $record, (string) $request->getContent(), 'webhook');

        return response()->json([
            'status' => $log->status,
            'items_created' => $log->items_created,
            'items_skipped_duplicate' => $log->items_skipped_duplicate,
        ]);
    }
}
