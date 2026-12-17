<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use App\Models\ModuleMood;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LocalLlmIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_saves_local_llm_settings_and_lists_models_via_test_endpoint(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        Http::fake([
            'http://127.0.0.1:11434/api/tags' => Http::response([
                'models' => [
                    ['name' => 'llama3.1:8b'],
                    ['name' => 'qwen2.5:14b'],
                ],
            ], 200),
        ]);

        $testResponse = $this->actingAs($user)->postJson(
            route('journal.settings.llm.local.test', ['slug' => $journal->slug]),
            [
                'local_llm_provider' => 'ollama',
                'local_llm_endpoint' => 'http://127.0.0.1:11434',
            ],
        );

        $testResponse->assertOk();
        $testResponse->assertJson([
            'ok' => true,
            'models' => ['llama3.1:8b', 'qwen2.5:14b'],
        ]);

        $saveResponse = $this->actingAs($user)->put(
            route('journal.settings.llm.local.update', ['slug' => $journal->slug]),
            [
                'local_llm_enabled' => '1',
                'local_llm_provider' => 'ollama',
                'local_llm_endpoint' => 'http://127.0.0.1:11434/',
                'local_llm_model' => 'llama3.1:8b',
                'local_llm_timeout' => 90,
            ],
        );

        $saveResponse->assertRedirect(route('journal.settings.llm.index', ['slug' => $journal->slug]));

        $journal->refresh();
        $this->assertTrue($journal->hasLocalLlmConfigured());
        $this->assertSame('ollama', $journal->local_llm_provider);
        $this->assertSame('http://127.0.0.1:11434', $journal->local_llm_endpoint);
        $this->assertSame('llama3.1:8b', $journal->local_llm_model);
        $this->assertSame(90, $journal->local_llm_timeout);
    }

    #[Test]
    public function it_synthesizes_answers_with_ollama_and_openai_compatible_servers(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'local_llm_enabled' => true,
            'local_llm_provider' => 'ollama',
            'local_llm_endpoint' => 'http://127.0.0.1:11434',
            'local_llm_model' => 'llama3.1:8b',
        ]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 5,
            'day' => 12,
        ]);
        ModuleMood::factory()->create(['journal_entry_id' => $entry->id, 'mood' => 'great']);
        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'event_type' => 'workout',
            'name' => 'Morning trail run',
            'event_date' => '2026-05-12',
            'started_at' => '2026-05-12 07:30:00',
            'temporal_precision' => 'minute',
            'status' => 'actual',
            'inference_level' => 'observed',
            'verification_status' => 'verified',
        ]);

        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response([
                'message' => [
                    'role' => 'assistant',
                    'content' => 'Based on [2026-05-12], your Morning trail run coincided with great mood.',
                ],
            ], 200),
            'http://127.0.0.1:1234/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'OpenAI-compatible synthesis citing [2026-05-12].',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $ollamaResponse = $this->actingAs($user)->get(route('journal.intelligence.index', [
            'slug' => $journal->slug,
            'q' => 'What happened on my best days?',
            'mode' => 'local_llm',
        ]));

        $ollamaResponse->assertOk();
        $ollamaResponse->assertSee('Local LLM Synthesis');
        $ollamaResponse->assertSee('Morning trail run coincided with great mood');

        // Switch to OpenAI-compatible provider with encrypted API key
        $journal->update([
            'local_llm_provider' => 'openai_compatible',
            'local_llm_endpoint' => 'http://127.0.0.1:1234',
            'local_llm_model' => 'qwen2.5-14b-instruct',
            'local_llm_api_key' => 'local-secret-token',
        ]);

        $openAiResponse = $this->actingAs($user)->get(route('journal.intelligence.index', [
            'slug' => $journal->slug,
            'q' => 'Summarize my recent mood',
            'mode' => 'local_llm',
        ]));

        $openAiResponse->assertOk();
        $openAiResponse->assertSee('OpenAI-compatible synthesis citing [2026-05-12].');

        Http::assertSent(static fn(\Illuminate\Http\Client\Request $req): bool => $req->url() === 'http://127.0.0.1:1234/v1/chat/completions'
            && $req->hasHeader('Authorization', 'Bearer local-secret-token'));
    }

    #[Test]
    public function it_falls_back_gracefully_to_deterministic_answer_when_local_llm_is_unreachable(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'local_llm_enabled' => true,
            'local_llm_provider' => 'ollama',
            'local_llm_endpoint' => 'http://127.0.0.1:11434',
            'local_llm_model' => 'llama3.1:8b',
        ]);

        Http::fake(static function (): never {
            throw new ConnectionException('Connection refused');
        });

        $response = $this->actingAs($user)->get(route('journal.intelligence.index', [
            'slug' => $journal->slug,
            'q' => 'What patterns precede my best days?',
            'mode' => 'local_llm',
        ]));

        $response->assertOk();
        $response->assertSee('Local LLM unavailable');
        $response->assertSee('What patterns precede my best days?');
    }

    #[Test]
    public function it_enforces_journal_isolation_for_local_llm_settings(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $owner->id,
        ]);

        $this->actingAs($otherUser)
            ->put(route('journal.settings.llm.local.update', ['slug' => $journal->slug]), [
                'local_llm_enabled' => '1',
                'local_llm_provider' => 'ollama',
                'local_llm_endpoint' => 'http://127.0.0.1:11434',
                'local_llm_model' => 'llama3.1:8b',
            ])
            ->assertNotFound();
    }
}
