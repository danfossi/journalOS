<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\AiUsageLog;
use App\Models\Journal;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Provider-independent AI abstraction layer supporting Ollama, OpenAI-compatible local endpoints,
 * OpenAI, Anthropic, and Google Gemini with per-task routing, automatic fallback, finance privacy
 * enforcement, and token/cost telemetry.
 */
final class AiProviderManager
{
    public const array SUPPORTED_PROVIDERS = [
        'ollama',
        'openai_compatible',
        'openai',
        'anthropic',
        'gemini',
    ];

    public const array TASK_TYPES = [
        'embeddings',
        'classification',
        'entity_extraction',
        'summarization',
        'historical_reconstruction',
        'analytical_reasoning',
        'report_generation',
    ];

    /**
     * Execute a task-routed prompt across the configured AI provider with optional fallback.
     *
     * @return array{
     *   ok: bool,
     *   provider: string,
     *   model: string,
     *   text: string|null,
     *   error: string|null,
     *   duration_ms: int,
     *   used_fallback: bool
     * }
     */
    public function generate(
        Journal $journal,
        string $systemPrompt,
        string $userPrompt,
        string $taskType = 'analytical_reasoning',
        bool $containsFinancialData = false,
        ?int $userId = null,
    ): array {
        if (!$journal->local_llm_enabled) {
            return [
                'ok' => false,
                'provider' => $journal->local_llm_provider ?? 'ollama',
                'model' => (string) ($journal->local_llm_model ?? ''),
                'text' => null,
                'error' => 'AI synthesis is disabled on this journal.',
                'duration_ms' => 0,
                'used_fallback' => false,
            ];
        }

        $primary = $this->resolveRoute($journal, $taskType, false);
        $result = $this->dispatchToProvider($journal, $primary, $systemPrompt, $userPrompt, $taskType, $containsFinancialData, $userId);

        if ($result['ok']) {
            return array_merge($result, ['used_fallback' => false]);
        }

        if ($journal->ai_fallback_provider !== null && $journal->ai_fallback_provider !== '') {
            $fallback = $this->resolveRoute($journal, $taskType, true);
            $fbResult = $this->dispatchToProvider($journal, $fallback, $systemPrompt, $userPrompt, $taskType, $containsFinancialData, $userId);
            if ($fbResult['ok']) {
                return array_merge($fbResult, ['used_fallback' => true]);
            }
        }

        return array_merge($result, ['used_fallback' => false]);
    }

    /**
     * @return array{provider: string, model: string, endpoint: string, api_key: string|null}
     */
    public function resolveRoute(Journal $journal, string $taskType, bool $isFallback): array
    {
        $creds = is_array($journal->ai_provider_credentials) ? $journal->ai_provider_credentials : [];

        if ($isFallback) {
            $provider = (string) ($journal->ai_fallback_provider ?: 'ollama');
            $model = (string) ($journal->ai_fallback_model ?: $journal->local_llm_model ?: 'llama3.2');
            $endpoint = (string) ($journal->ai_fallback_endpoint ?: $this->defaultEndpoint($provider));
            $apiKey = $creds[$provider] ?? $journal->local_llm_api_key;

            return [
                'provider' => $provider,
                'model' => $model,
                'endpoint' => mb_rtrim($endpoint, '/'),
                'api_key' => is_string($apiKey) && $apiKey !== '' ? $apiKey : null,
            ];
        }

        $taskModels = is_array($journal->ai_task_models) ? $journal->ai_task_models : [];
        $override = is_array($taskModels[$taskType] ?? null) ? $taskModels[$taskType] : [];

        $provider = is_string($override['provider'] ?? null) && in_array($override['provider'], self::SUPPORTED_PROVIDERS, true)
            ? $override['provider']
            : ($journal->local_llm_provider ?: 'ollama');

        $model = is_string($override['model'] ?? null) && $override['model'] !== ''
            ? $override['model']
            : (string) ($journal->local_llm_model ?: 'llama3.2');

        $endpoint = is_string($override['endpoint'] ?? null) && $override['endpoint'] !== ''
            ? $override['endpoint']
            : (string) ($journal->local_llm_endpoint ?: $this->defaultEndpoint($provider));

        $apiKey = $creds[$provider] ?? $journal->local_llm_api_key;

        return [
            'provider' => $provider,
            'model' => $model,
            'endpoint' => mb_rtrim($endpoint, '/'),
            'api_key' => is_string($apiKey) && $apiKey !== '' ? $apiKey : null,
        ];
    }

    public function isExternalCloudProvider(string $provider, string $endpoint): bool
    {
        if (in_array($provider, ['openai', 'anthropic', 'gemini'], true)) {
            return true;
        }

        $host = (string) parse_url($endpoint, PHP_URL_HOST);

        return !in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && !str_starts_with($host, '192.168.')
            && !str_starts_with($host, '10.')
            && !str_starts_with($host, '172.');
    }

    /**
     * @param  array{provider: string, model: string, endpoint: string, api_key: string|null}  $route
     * @return array{ok: bool, provider: string, model: string, text: string|null, error: string|null, duration_ms: int}
     */
    private function dispatchToProvider(
        Journal $journal,
        array $route,
        string $systemPrompt,
        string $userPrompt,
        string $taskType,
        bool $containsFinancialData,
        ?int $userId,
    ): array {
        $provider = $route['provider'];
        $model = $route['model'];
        $endpoint = $route['endpoint'];

        if ($containsFinancialData && !$journal->allow_finance_in_external_ai && $this->isExternalCloudProvider($provider, $endpoint)) {
            return [
                'ok' => false,
                'provider' => $provider,
                'model' => $model,
                'text' => null,
                'error' => 'Blocked by privacy policy: financial data cannot be sent to external cloud AI providers without explicit opt-in.',
                'duration_ms' => 0,
            ];
        }

        $timeout = max(5, min(180, (int) ($journal->local_llm_timeout ?: 45)));
        $t0 = microtime(true);

        try {
            [$text, $promptTokens, $completionTokens] = match ($provider) {
                'anthropic' => $this->callAnthropic($route, $systemPrompt, $userPrompt, $timeout),
                'gemini' => $this->callGemini($route, $systemPrompt, $userPrompt, $timeout),
                'ollama' => $this->callOllama($route, $systemPrompt, $userPrompt, $timeout),
                default => $this->callOpenAiCompatible($route, $systemPrompt, $userPrompt, $timeout),
            };

            $durationMs = (int) round((microtime(true) - $t0) * 1000);
            AiUsageLog::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $userId,
                'provider' => $provider,
                'model' => $model,
                'task_type' => $taskType,
                'status' => 'ok',
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'estimated_cost_usd' => $this->estimateCostUsd($provider, $promptTokens, $completionTokens),
                'duration_ms' => $durationMs,
            ]);

            return [
                'ok' => true,
                'provider' => $provider,
                'model' => $model,
                'text' => $text,
                'error' => null,
                'duration_ms' => $durationMs,
            ];
        } catch (Throwable $e) {
            $durationMs = (int) round((microtime(true) - $t0) * 1000);
            AiUsageLog::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $userId,
                'provider' => $provider,
                'model' => $model,
                'task_type' => $taskType,
                'status' => 'error',
                'duration_ms' => $durationMs,
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ]);

            return [
                'ok' => false,
                'provider' => $provider,
                'model' => $model,
                'text' => null,
                'error' => $e->getMessage(),
                'duration_ms' => $durationMs,
            ];
        }
    }

    /**
     * @param  array{provider: string, model: string, endpoint: string, api_key: string|null}  $route
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private function callOllama(array $route, string $system, string $user, int $timeout): array
    {
        $url = str_ends_with($route['endpoint'], '/api/chat')
            ? $route['endpoint']
            : $route['endpoint'] . '/api/chat';

        $resp = Http::timeout($timeout)->acceptJson()->post($url, [
            'model' => $route['model'],
            'stream' => false,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
        ])->throw();

        $json = $resp->json();
        $content = mb_trim((string) ($json['message']['content'] ?? ''));

        return [
            $content,
            isset($json['prompt_eval_count']) ? (int) $json['prompt_eval_count'] : null,
            isset($json['eval_count']) ? (int) $json['eval_count'] : null,
        ];
    }

    /**
     * @param  array{provider: string, model: string, endpoint: string, api_key: string|null}  $route
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private function callOpenAiCompatible(array $route, string $system, string $user, int $timeout): array
    {
        $base = $route['endpoint'];
        $url = str_ends_with($base, '/chat/completions')
            ? $base
            : (str_ends_with($base, '/v1') ? $base . '/chat/completions' : $base . '/v1/chat/completions');

        $req = Http::timeout($timeout)->acceptJson();
        if ($route['api_key'] !== null) {
            $req = $req->withToken($route['api_key']);
        }

        $resp = $req->post($url, [
            'model' => $route['model'],
            'temperature' => 0.2,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
        ])->throw();

        $json = $resp->json();
        $content = mb_trim((string) ($json['choices'][0]['message']['content'] ?? ''));

        return [
            $content,
            isset($json['usage']['prompt_tokens']) ? (int) $json['usage']['prompt_tokens'] : null,
            isset($json['usage']['completion_tokens']) ? (int) $json['usage']['completion_tokens'] : null,
        ];
    }

    /**
     * @param  array{provider: string, model: string, endpoint: string, api_key: string|null}  $route
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private function callAnthropic(array $route, string $system, string $user, int $timeout): array
    {
        $url = str_ends_with($route['endpoint'], '/v1/messages')
            ? $route['endpoint']
            : $route['endpoint'] . '/v1/messages';

        $resp = Http::timeout($timeout)
            ->acceptJson()
            ->withHeaders([
                'x-api-key' => (string) $route['api_key'],
                'anthropic-version' => '2023-06-01',
            ])
            ->post($url, [
                'model' => $route['model'],
                'max_tokens' => 2048,
                'system' => $system,
                'messages' => [
                    ['role' => 'user', 'content' => $user],
                ],
            ])->throw();

        $json = $resp->json();
        $content = mb_trim((string) ($json['content'][0]['text'] ?? ''));

        return [
            $content,
            isset($json['usage']['input_tokens']) ? (int) $json['usage']['input_tokens'] : null,
            isset($json['usage']['output_tokens']) ? (int) $json['usage']['output_tokens'] : null,
        ];
    }

    /**
     * @param  array{provider: string, model: string, endpoint: string, api_key: string|null}  $route
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private function callGemini(array $route, string $system, string $user, int $timeout): array
    {
        $url = sprintf(
            '%s/v1beta/models/%s:generateContent?key=%s',
            $route['endpoint'],
            urlencode($route['model']),
            urlencode((string) $route['api_key']),
        );

        $resp = Http::timeout($timeout)->acceptJson()->post($url, [
            'systemInstruction' => [
                'parts' => [['text' => $system]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $user]]],
            ],
        ])->throw();

        $json = $resp->json();
        $content = mb_trim((string) ($json['candidates'][0]['content']['parts'][0]['text'] ?? ''));

        return [
            $content,
            isset($json['usageMetadata']['promptTokenCount']) ? (int) $json['usageMetadata']['promptTokenCount'] : null,
            isset($json['usageMetadata']['candidatesTokenCount']) ? (int) $json['usageMetadata']['candidatesTokenCount'] : null,
        ];
    }

    private function defaultEndpoint(string $provider): string
    {
        return match ($provider) {
            'openai' => 'https://api.openai.com',
            'anthropic' => 'https://api.anthropic.com',
            'gemini' => 'https://generativelanguage.googleapis.com',
            default => 'http://127.0.0.1:11434',
        };
    }

    private function estimateCostUsd(string $provider, ?int $promptTokens, ?int $completionTokens): float
    {
        if (in_array($provider, ['ollama', 'openai_compatible'], true)) {
            return 0.0;
        }
        $in = ($promptTokens ?? 0) / 1000000.0;
        $out = ($completionTokens ?? 0) / 1000000.0;

        return round(($in * 2.5) + ($out * 10.0), 6);
    }
}
