<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Settings;

use App\Actions\Intelligence\SynthesizeWithLocalLlm;
use App\Actions\UpdateJournalLlmAccess;
use App\Enums\LlmAccessMode;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class JournalLLMSettingsController extends Controller
{
    public function show(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $accessLogs = $journal
            ->llmAccessLogs()
            ->latest()
            ->take(11)
            ->get();

        return view('app.journal.settings.llm.index', [
            'journal' => $journal,
            'accessLogs' => $accessLogs->take(10)->values(),
            'hasMoreAccessLogs' => $accessLogs->count() > 10,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'llm_access_mode' => ['required', 'string', Rule::enum(LlmAccessMode::class)],
        ]);

        $newMode = LlmAccessMode::from($validated['llm_access_mode']);

        if ($journal->llmAccessMode() !== $newMode) {
            $action = new UpdateJournalLlmAccess(
                user: Auth::user(),
                journal: $journal,
                mode: $newMode,
            );
            $journal = $action->execute();
        }

        return to_route('journal.settings.llm.index', [
            'slug' => $journal->slug,
        ])->with('status', __('Changes saved'));
    }

    public function updateLocal(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'local_llm_enabled' => ['nullable', 'boolean'],
            'local_llm_provider' => ['required', 'string', Rule::in(SynthesizeWithLocalLlm::PROVIDERS)],
            'local_llm_endpoint' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'local_llm_model' => ['nullable', 'string', 'max:120'],
            'local_llm_api_key' => ['nullable', 'string', 'max:500'],
            'clear_local_llm_api_key' => ['nullable', 'boolean'],
            'local_llm_timeout' => ['nullable', 'integer', 'min:5', 'max:300'],
            'allow_finance_in_external_ai' => ['nullable', 'boolean'],
        ]);

        $enabled = $request->boolean('local_llm_enabled');
        $endpoint = isset($validated['local_llm_endpoint']) && is_string($validated['local_llm_endpoint'])
            ? SynthesizeWithLocalLlm::normalizeEndpoint($validated['local_llm_endpoint'])
            : null;
        $model = isset($validated['local_llm_model']) && is_string($validated['local_llm_model']) && mb_trim($validated['local_llm_model']) !== ''
            ? mb_trim($validated['local_llm_model'])
            : null;

        if ($enabled && ($endpoint === null || $model === null)) {
            return to_route('journal.settings.llm.index', ['slug' => $journal->slug])
                ->withErrors([
                    'local_llm_endpoint' => $endpoint === null ? __('Please provide a valid http:// or https:// endpoint URL.') : null,
                    'local_llm_model' => $model === null ? __('Please specify a local model name.') : null,
                ])
                ->withInput();
        }

        $journal->local_llm_enabled = $enabled;
        $journal->local_llm_provider = $validated['local_llm_provider'];
        $journal->local_llm_endpoint = $endpoint;
        $journal->local_llm_model = $model;
        $journal->local_llm_timeout = (int) ($validated['local_llm_timeout'] ?? 60);
        $journal->allow_finance_in_external_ai = $request->boolean('allow_finance_in_external_ai', false);

        if ($request->boolean('clear_local_llm_api_key')) {
            $journal->local_llm_api_key = null;
            $journal->ai_provider_credentials = null;
        } elseif (isset($validated['local_llm_api_key']) && is_string($validated['local_llm_api_key']) && mb_trim($validated['local_llm_api_key']) !== '') {
            $cleanKey = mb_trim($validated['local_llm_api_key']);
            $journal->local_llm_api_key = $cleanKey;
            $creds = is_array($journal->ai_provider_credentials) ? $journal->ai_provider_credentials : [];
            $creds[$validated['local_llm_provider']] = $cleanKey;
            $journal->ai_provider_credentials = $creds;
        }

        $journal->save();

        return to_route('journal.settings.llm.index', [
            'slug' => $journal->slug,
        ])->with('status', __('Local LLM settings saved'));
    }

    public function testLocal(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'local_llm_provider' => ['required', 'string', Rule::in(SynthesizeWithLocalLlm::PROVIDERS)],
            'local_llm_endpoint' => ['required', 'string', 'max:255', 'url:http,https'],
            'local_llm_api_key' => ['nullable', 'string', 'max:500'],
        ]);

        $apiKey = isset($validated['local_llm_api_key']) && is_string($validated['local_llm_api_key']) && mb_trim($validated['local_llm_api_key']) !== ''
            ? mb_trim($validated['local_llm_api_key'])
            : $journal->local_llm_api_key;

        $result = SynthesizeWithLocalLlm::testConnection(
            provider: $validated['local_llm_provider'],
            rawEndpoint: $validated['local_llm_endpoint'],
            apiKey: $apiKey,
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }
}
