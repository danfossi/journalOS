<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Actions\GetJournalAnalytics;
use App\Actions\SearchJournalEntries;
use App\Models\AiUsageLog;
use App\Models\Journal;
use App\Models\LifeEvent;
use App\Models\OwnerIntelligenceDomain;
use App\Models\RawEvidence;
use App\Services\Intelligence\AiProviderManager;
use App\Services\Intelligence\AutobiographicalAnalyzer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Evidence-grounded Local LLM synthesis for Life Intelligence.
 *
 * Connects to a user-configured local inference server (Ollama or OpenAI-compatible
 * such as LM Studio, llama.cpp, vLLM, or Open WebUI) while keeping deterministic
 * database queries and analytics strictly authoritative.
 */
final readonly class SynthesizeWithLocalLlm
{
    public const string PROVIDER_OLLAMA = 'ollama';

    public const string PROVIDER_OPENAI_COMPATIBLE = 'openai_compatible';

    public const string PROVIDER_OPENAI = 'openai';

    public const string PROVIDER_ANTHROPIC = 'anthropic';

    public const string PROVIDER_GEMINI = 'gemini';

    /** @var array<int, string> */
    public const array PROVIDERS = [
        self::PROVIDER_OLLAMA,
        self::PROVIDER_OPENAI_COMPATIBLE,
        self::PROVIDER_OPENAI,
        self::PROVIDER_ANTHROPIC,
        self::PROVIDER_GEMINI,
    ];

    /** @var array<int, string> */
    private const array STOPWORDS = [
        'the', 'and', 'for', 'with', 'that', 'this', 'from', 'have', 'has', 'had', 'what', 'when', 'where',
        'which', 'about', 'into', 'over', 'your', 'mine', 'how', 'are', 'was', 'were', 'been', 'does', 'did',
        'della', 'delle', 'dello', 'degli', 'nella', 'nelle', 'nello', 'negli', 'sono', 'stato', 'stata',
        'come', 'cosa', 'quali', 'quale', 'quando', 'dove', 'perche', 'perché', 'miei', 'mie', 'mio', 'mia',
        'tutto', 'tutti', 'tutte', 'molto', 'poco', 'piu', 'più', 'meno', 'giorni', 'giorno', 'periodo',
        'stati', 'fare', 'fatto', 'avere', 'essere', 'questo', 'questa', 'questi', 'queste', 'anche', 'solo',
    ];

    /**
     * @param  array<string, mixed>  $deterministicAnswer
     */
    public function __construct(
        private Journal $journal,
        private string $question,
        private array $deterministicAnswer,
        private ?string $from = null,
        private ?string $to = null,
        private ?string $modelOverride = null,
    ) {}

    /**
     * @return array{
     *   ok: bool,
     *   provider: string,
     *   model: string,
     *   endpoint: string,
     *   content: string|null,
     *   duration_ms: int,
     *   evidence_counts: array{entries: int, events: int},
     *   error: string|null
     * }
     */
    public function execute(): array
    {
        $startedAt = microtime(true);
        $provider = in_array($this->journal->local_llm_provider, self::PROVIDERS, true)
            ? $this->journal->local_llm_provider
            : self::PROVIDER_OLLAMA;
        $endpoint = self::normalizeEndpoint((string) ($this->journal->local_llm_endpoint ?? ''));
        $model = mb_trim((string) ($this->modelOverride !== null && mb_trim($this->modelOverride) !== ''
            ? $this->modelOverride
            : ($this->journal->local_llm_model ?? '')));

        if (!$this->journal->local_llm_enabled || $endpoint === null || $model === '') {
            return $this->failure(
                provider: $provider,
                model: $model,
                endpoint: $endpoint ?? '',
                startedAt: $startedAt,
                error: __('Local LLM is not configured or enabled for this journal.'),
            );
        }

        $evidencePack = $this->buildEvidencePack();
        $timeout = max(5, min(300, (int) ($this->journal->local_llm_timeout ?: 60)));

        $langRule = app()->getLocale() === 'it'
            ? '1. ALWAYS respond in natural Italian (Italiano), regardless of any English labels or headings in the Evidence Pack.'
            : '1. Respond in the SAME language as the user question (e.g. Italian if asked in Italian, English if asked in English).';

        $systemPrompt = implode("\n", [
            'You are JournalOS Life Intelligence, an evidence-based personal biographer and behavioral analyst.',
            'STRICT RULES:',
            $langRule,
            '2. Base your answer EXCLUSIVELY on the deterministic analytics, autobiographical multi-year dossier, dated journal notes, and structured events in the provided Evidence Pack.',
            '3. NEVER invent statistics, totals, dates, people, psychological diagnoses, or events not present in the Evidence Pack.',
            '4. Cite exact dates in [YYYY-MM-DD] format whenever referencing observations, quotes, turning points, or relationships.',
            '5. For reflective and autobiographical questions (identity, emotional cycles, relationships, turning points, decisions, abandoned dreams, values, life story), weave a thoughtful, nuanced, deeply human synthesis comparing eras over time while explicitly distinguishing Observed Evidence from Interpretive Hypotheses.',
            '6. Highlight concrete tensions where visible (e.g. declared mood vs narrative tone, stated ambitions vs actual time allocation, recurring loops).',
            '7. Explicitly mention sample size limitations or missing periods when evidence is sparse.',
            '8. Keep the response clearly structured with short headings and concrete dated references.',
        ]);

        $userPrompt = "USER QUESTION:\n" . $this->question . "\n\n"
            . "=== EVIDENCE PACK (AUTHORITATIVE DETERMINISTIC DATA) ===\n"
            . $evidencePack['text'];

        if (in_array($provider, [self::PROVIDER_OPENAI, self::PROVIDER_ANTHROPIC, self::PROVIDER_GEMINI], true)) {
            $containsFinance = preg_match('/(finanz|spes|expense|budget|income|net worth|patrimoni|soldi|money)/iu', $this->question) === 1;
            $res = new AiProviderManager()->generate(
                journal: $this->journal,
                systemPrompt: $systemPrompt,
                userPrompt: $userPrompt,
                taskType: 'analytical_reasoning',
                containsFinancialData: $containsFinance,
            );

            if (!$res['ok'] || $res['text'] === null || $res['text'] === '') {
                return $this->failure(
                    provider: $res['provider'],
                    model: $res['model'],
                    endpoint: $endpoint,
                    startedAt: $startedAt,
                    error: $res['error'] ?? __('AI provider returned an empty response.'),
                    evidenceCounts: $evidencePack['counts'],
                );
            }

            return [
                'ok' => true,
                'provider' => $res['provider'],
                'model' => $res['model'],
                'endpoint' => $endpoint,
                'content' => $res['text'],
                'duration_ms' => $res['duration_ms'],
                'evidence_counts' => $evidencePack['counts'],
                'error' => null,
            ];
        }

        try {
            $request = Http::acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->connectTimeout(min(10, $timeout));

            $apiKey = $this->journal->local_llm_api_key;
            if (is_string($apiKey) && mb_trim($apiKey) !== '') {
                $request = $request->withToken(mb_trim($apiKey));
            }

            if ($provider === self::PROVIDER_OPENAI_COMPATIBLE) {
                $url = self::openAiUrl($endpoint, '/chat/completions');
                $response = $request->post($url, [
                    'model' => $model,
                    'temperature' => 0.2,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                ]);
            } else {
                $url = $endpoint . '/api/chat';
                $response = $request->post($url, [
                    'model' => $model,
                    'stream' => false,
                    'options' => [
                        'temperature' => 0.2,
                    ],
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                ]);
            }

            if (!$response->successful()) {
                $bodySnippet = Str::limit(mb_trim($response->body()), 180);

                return $this->failure(
                    provider: $provider,
                    model: $model,
                    endpoint: $endpoint,
                    startedAt: $startedAt,
                    error: sprintf('Local LLM returned HTTP %d%s', $response->status(), $bodySnippet !== '' ? ': ' . $bodySnippet : '.'),
                    evidenceCounts: $evidencePack['counts'],
                );
            }

            /** @var array<string, mixed> $json */
            $json = is_array($response->json()) ? $response->json() : [];
            $content = $provider === self::PROVIDER_OPENAI_COMPATIBLE
                ? data_get($json, 'choices.0.message.content')
                : data_get($json, 'message.content');

            if (!is_string($content) || mb_trim($content) === '') {
                return $this->failure(
                    provider: $provider,
                    model: $model,
                    endpoint: $endpoint,
                    startedAt: $startedAt,
                    error: __('Local LLM returned an empty response.'),
                    evidenceCounts: $evidencePack['counts'],
                );
            }

            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            AiUsageLog::query()->create([
                'journal_id' => $this->journal->id,
                'user_id' => $this->journal->user_id,
                'provider' => $provider,
                'model' => $model,
                'task_type' => 'analytical_reasoning',
                'status' => 'ok',
                'duration_ms' => $durationMs,
                'estimated_cost_usd' => 0.0,
            ]);

            return [
                'ok' => true,
                'provider' => $provider,
                'model' => $model,
                'endpoint' => $endpoint,
                'content' => mb_trim($content),
                'duration_ms' => $durationMs,
                'evidence_counts' => $evidencePack['counts'],
                'error' => null,
            ];
        } catch (ConnectionException $e) {
            return $this->failure(
                provider: $provider,
                model: $model,
                endpoint: $endpoint,
                startedAt: $startedAt,
                error: __('Unable to reach local LLM server at :endpoint (:detail). Deterministic results remain shown below.', [
                    'endpoint' => $endpoint,
                    'detail' => Str::limit($e->getMessage(), 140),
                ]),
                evidenceCounts: $evidencePack['counts'],
            );
        } catch (Throwable $e) {
            return $this->failure(
                provider: $provider,
                model: $model,
                endpoint: $endpoint,
                startedAt: $startedAt,
                error: __('Local LLM error: :detail', ['detail' => Str::limit($e->getMessage(), 160)]),
                evidenceCounts: $evidencePack['counts'],
            );
        }
    }

    /**
     * Probe a local LLM endpoint and discover installed models.
     *
     * @return array{ok: bool, models: array<int, string>, message: string}
     */
    public static function testConnection(
        string $provider,
        string $rawEndpoint,
        ?string $apiKey = null,
        int $timeout = 10,
    ): array {
        $endpoint = self::normalizeEndpoint($rawEndpoint);
        if ($endpoint === null) {
            return [
                'ok' => false,
                'models' => [],
                'message' => __('Endpoint must be a valid http:// or https:// URL.'),
            ];
        }

        $safeProvider = in_array($provider, self::PROVIDERS, true) ? $provider : self::PROVIDER_OLLAMA;

        try {
            $request = Http::acceptJson()
                ->timeout(max(3, min(30, $timeout)))
                ->connectTimeout(min(5, $timeout));

            if (is_string($apiKey) && mb_trim($apiKey) !== '') {
                $request = $request->withToken(mb_trim($apiKey));
            }

            $url = $safeProvider === self::PROVIDER_OPENAI_COMPATIBLE
                ? self::openAiUrl($endpoint, '/models')
                : ($endpoint . '/api/tags');

            $response = $request->get($url);
            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'models' => [],
                    'message' => sprintf('HTTP %d from %s', $response->status(), $url),
                ];
            }

            /** @var array<string, mixed> $json */
            $json = is_array($response->json()) ? $response->json() : [];
            $models = [];

            if ($safeProvider === self::PROVIDER_OPENAI_COMPATIBLE) {
                $rawList = is_array($json['data'] ?? null) ? $json['data'] : [];
                foreach ($rawList as $item) {
                    if (is_array($item) && is_string($item['id'] ?? null) && $item['id'] !== '') {
                        $models[] = $item['id'];
                    }
                }
            } else {
                $rawList = is_array($json['models'] ?? null) ? $json['models'] : [];
                foreach ($rawList as $item) {
                    if (is_array($item) && is_string($item['name'] ?? null) && $item['name'] !== '') {
                        $models[] = $item['name'];
                    }
                }
            }

            sort($models);
            $models = array_values(array_unique($models));

            return [
                'ok' => true,
                'models' => $models,
                'message' => $models !== []
                    ? __('Connected! Found :count model(s).', ['count' => count($models)])
                    : __('Connected, but no models were listed by the server.'),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'models' => [],
                'message' => __('Connection failed: :detail', ['detail' => Str::limit($e->getMessage(), 160)]),
            ];
        }
    }

    public static function normalizeEndpoint(string $raw): ?string
    {
        $trimmed = mb_rtrim(mb_trim($raw), '/');
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = mb_strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $trimmed;
    }

    private static function openAiUrl(string $baseEndpoint, string $suffix): string
    {
        if (str_ends_with($baseEndpoint, '/v1')) {
            return $baseEndpoint . $suffix;
        }

        return $baseEndpoint . '/v1' . $suffix;
    }

    /**
     * @return array{text: string, counts: array{entries: int, events: int}}
     */
    private function buildEvidencePack(): array
    {
        $sections = [];

        // 1. Authoritative deterministic Life Intelligence report
        $sections[] = AnswerLifeIntelligenceQuery::toMarkdown($this->journal, $this->deterministicAnswer);

        // 2. Qualitative & Autobiographical Multi-Year Dossier (chapters, emotions, relationships, turning points, decisions, dreams, regrets)
        $autoProfile = new AutobiographicalAnalyzer()->analyze($this->journal, $this->from, $this->to);
        $sections[] = AutobiographicalAnalyzer::toLlmDossier($autoProfile);

        // 3. Period Analytics digest (KPIs, streaks, correlations, multi-year)
        $stats = new GetJournalAnalytics(
            journal: $this->journal,
            range: ($this->from !== null || $this->to !== null) ? 'custom' : 'all',
            from: $this->from,
            to: $this->to,
        )->execute();
        $sections[] = GetJournalAnalytics::toMarkdown($this->journal, $stats);

        // 3. Keyword-matched & recent journal entries with notes
        $keywords = $this->extractKeywords($this->question);
        $matchedEntries = [];

        foreach (array_slice($keywords, 0, 3) as $kw) {
            try {
                $search = new SearchJournalEntries(
                    journal: $this->journal,
                    query: $kw,
                    from: $this->from,
                    to: $this->to,
                    perPage: 5,
                )->execute();
                foreach ($search['results'] as $row) {
                    $matchedEntries[$row['date']] = $row;
                }
            } catch (Throwable) {
                // Keep evidence gathering resilient if FTS encounters unusual characters
            }
        }

        if ($matchedEntries === []) {
            $recent = new SearchJournalEntries(
                journal: $this->journal,
                from: $this->from,
                to: $this->to,
                perPage: 10,
            )->execute();
            foreach ($recent['results'] as $row) {
                $matchedEntries[$row['date']] = $row;
            }
        }

        krsort($matchedEntries);
        $matchedEntries = array_slice($matchedEntries, 0, 12, true);

        if ($matchedEntries !== []) {
            $entryLines = ['## Matching Dated Journal Entries'];
            foreach ($matchedEntries as $row) {
                $bits = [];
                if (!empty($row['mood'])) {
                    $bits[] = 'mood=' . $row['mood'];
                }
                if (!empty($row['energy'])) {
                    $bits[] = 'energy=' . $row['energy'];
                }
                if (!empty($row['work_load'])) {
                    $bits[] = 'workload=' . $row['work_load'];
                }
                if (!empty($row['people'])) {
                    $bits[] = 'people=' . implode(',', (array) $row['people']);
                }
                if (!empty($row['tags'])) {
                    $bits[] = 'tags=' . implode(',', (array) $row['tags']);
                }
                $snippet = is_string($row['snippet'] ?? null)
                    ? Str::limit(mb_trim(strip_tags($row['snippet'])), 220)
                    : '';
                $entryLines[] = sprintf(
                    '- [%s] (%s) %s',
                    $row['date'],
                    implode('; ', $bits) ?: 'logged',
                    $snippet,
                );
            }
            $sections[] = implode("\n", $entryLines);
        }

        // 4. Structured Life Events in range
        $eventQuery = LifeEvent::query()
            ->where('journal_id', $this->journal->id)
            ->whereNull('merged_into_event_id')
            ->orderByDesc('event_date')
            ->orderByDesc('started_at');

        if ($this->from !== null) {
            $eventQuery->where('event_date', '>=', $this->from);
        }
        if ($this->to !== null) {
            $eventQuery->where('event_date', '<=', $this->to);
        }

        $events = $eventQuery->limit(15)->get();
        if ($events->isNotEmpty()) {
            $evLines = ['## Structured Life Events'];
            foreach ($events as $ev) {
                $evDate = $ev->event_date?->format('Y-m-d')
                    ?? $ev->started_at?->format('Y-m-d')
                    ?? 'unknown-date';
                $evLines[] = sprintf(
                    '- [%s] (%s, %s/%s) %s%s',
                    $evDate,
                    $ev->event_type,
                    $ev->status->value,
                    $ev->inference_level->value,
                    $ev->name,
                    $ev->description ? ' — ' . Str::limit($ev->description, 120) : '',
                );
            }
            $sections[] = implode("\n", $evLines);
        }

        // 5. Compact Owner Intelligence Domain Summaries (12 domains)
        $oiDomains = OwnerIntelligenceDomain::query()
            ->where('journal_id', $this->journal->id)
            ->get();
        if ($oiDomains->isNotEmpty()) {
            $oiLines = ['## Owner Intelligence Domain Summaries'];
            foreach ($oiDomains as $dom) {
                if ($dom->summary_text !== null && mb_trim($dom->summary_text) !== '') {
                    $oiLines[] = sprintf('- **%s** (coverage %.0f%%): %s', $dom->label, $dom->data_coverage_pct, Str::limit($dom->summary_text, 220));
                }
            }
            $sections[] = implode("\n", $oiLines);
        }

        // 6. Primary Verbatim Raw Evidence excerpts (WhatsApp, SMS, audio transcripts, etc.)
        $rawEvQuery = RawEvidence::query()
            ->where('journal_id', $this->journal->id)
            ->orderByDesc('entry_date');
        if ($this->from !== null) {
            $rawEvQuery->where('entry_date', '>=', $this->from);
        }
        if ($this->to !== null) {
            $rawEvQuery->where('entry_date', '<=', $this->to);
        }
        if ($keywords !== []) {
            $firstKw = $keywords[0];
            $rawEvQuery->where('raw_excerpt_or_transcript', 'like', '%' . $firstKw . '%');
        }
        $rawEvRows = $rawEvQuery->limit(6)->get();
        if ($rawEvRows->isNotEmpty()) {
            $reLines = ['## Primary Raw Evidence Excerpts'];
            foreach ($rawEvRows as $re) {
                $reLines[] = sprintf(
                    '- [%s] (%s) %s',
                    $re->entry_date->format('Y-m-d'),
                    $re->source_type,
                    Str::limit(preg_replace('/\s+/', ' ', mb_trim($re->raw_excerpt_or_transcript)) ?? '', 260),
                );
            }
            $sections[] = implode("\n", $reLines);
        }

        return [
            'text' => Str::limit(implode("\n\n", $sections), 18000),
            'counts' => [
                'entries' => max(count($matchedEntries), (int) ($autoProfile['meta']['notes_analyzed'] ?? 0)),
                'events' => $events->count(),
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function extractKeywords(string $question): array
    {
        $clean = preg_replace('/[^\p{L}\p{N}\s-]/u', ' ', mb_strtolower($question)) ?? '';
        $parts = preg_split('/\s+/u', mb_trim($clean)) ?: [];

        $keywords = [];
        foreach ($parts as $word) {
            if (mb_strlen($word) < 4 || in_array($word, self::STOPWORDS, true)) {
                continue;
            }
            $keywords[] = $word;
        }

        return array_values(array_unique($keywords));
    }

    /**
     * @param  array{entries: int, events: int}  $evidenceCounts
     * @return array{
     *   ok: false,
     *   provider: string,
     *   model: string,
     *   endpoint: string,
     *   content: null,
     *   duration_ms: int,
     *   evidence_counts: array{entries: int, events: int},
     *   error: string
     * }
     */
    private function failure(
        string $provider,
        string $model,
        string $endpoint,
        float $startedAt,
        string $error,
        array $evidenceCounts = ['entries' => 0, 'events' => 0],
    ): array {
        return [
            'ok' => false,
            'provider' => $provider,
            'model' => $model,
            'endpoint' => $endpoint,
            'content' => null,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'evidence_counts' => $evidenceCounts,
            'error' => $error,
        ];
    }
}
