<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Journals\Settings;

use App\Enums\LlmAccessAction;
use App\Enums\LlmAccessMode;
use App\Jobs\LogUserAction;
use App\Jobs\UpdateUserLastActivityDate;
use App\Models\Journal;
use App\Models\JournalLlmAccessLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalLLMSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_shows_the_journal_llm_settings_page(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'name' => 'Dunder Mifflin',
        ]);

        $response = $this->actingAs($user)->get('/journals/' . $journal->slug . '/settings/llm');

        $response->assertOk();
        $response->assertSeeText('LLM access');
        $response->assertSeeText('Dunder Mifflin');
        $response->assertViewHas('journal', fn($viewJournal): bool => $viewJournal->id === $journal->id);
    }

    #[Test]
    public function it_shows_access_key_and_mcp_endpoint_when_llm_read_access_is_enabled(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'llm-test-key',
        ]);

        $response = $this->actingAs($user)->get('/journals/' . $journal->slug . '/settings/llm');

        $response->assertOk();
        $response->assertSeeText('llm-test-key');
        $response->assertSeeText('/llm/llm-test-key/mcp');
        $response->assertSeeText('read-only mode');
        $response->assertDontSeeText('PUT ' . config('app.url') . '/llm/{accessKey}/{year}/{month}/{day}');
    }

    #[Test]
    public function it_shows_write_endpoints_when_read_write_mode_is_enabled(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'llm-write-key',
        ]);

        $response = $this->actingAs($user)->get('/journals/' . $journal->slug . '/settings/llm');

        $response->assertOk();
        $response->assertSeeText('llm-write-key');
        $response->assertSeeText('read and modify your journal entries');
        $response->assertSeeText('PUT ' . config('app.url') . '/llm/{accessKey}/{year}/{month}/{day}');
    }

    #[Test]
    public function it_generates_llm_urls_using_current_request_host_and_port(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'port-test-key',
        ]);

        $response = $this->actingAs($user)->get('http://192.168.33.168:8000/journals/' . $journal->slug . '/settings/llm');

        $response->assertOk();
        $response->assertSeeText('http://192.168.33.168:8000/llm/port-test-key');
        $response->assertSeeText('http://192.168.33.168:8000/llm/port-test-key/mcp');
        $response->assertSeeText('PUT http://192.168.33.168:8000/llm/{accessKey}/{year}/{month}/{day}');
    }

    #[Test]
    public function it_shows_recent_llm_access_logs_with_read_and_write_badges(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'llm-test-key',
        ]);

        JournalLlmAccessLog::factory()->create([
            'journal_id' => $journal->id,
            'action' => LlmAccessAction::READ,
            'requested_year' => 2026,
            'requested_month' => 1,
            'requested_day' => 27,
            'request_url' => 'https://journalos.test/llm/llm-test-key/2026/1/27',
        ]);

        JournalLlmAccessLog::factory()->create([
            'journal_id' => $journal->id,
            'action' => LlmAccessAction::WRITE,
            'requested_year' => 2026,
            'requested_month' => 1,
            'requested_day' => 28,
            'request_url' => 'https://journalos.test/llm/llm-test-key/2026/1/28',
        ]);

        $response = $this->actingAs($user)->get('/journals/' . $journal->slug . '/settings/llm');

        $response->assertOk();
        $response->assertSeeText('2026-01-27');
        $response->assertSeeText('2026-01-28');
        $response->assertSeeText('Read');
        $response->assertSeeText('Write');
        $response->assertSeeText('https://journalos.test/llm/llm-test-key/2026/1/27');
    }

    #[Test]
    public function it_shows_view_more_link_when_access_logs_exceed_limit(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'llm-test-key',
        ]);

        JournalLlmAccessLog::factory()
            ->count(11)
            ->create([
                'journal_id' => $journal->id,
            ]);

        $response = $this->actingAs($user)->get('/journals/' . $journal->slug . '/settings/llm');

        $response->assertOk();
        $response->assertSeeText('View more');
    }

    #[Test]
    public function it_hides_access_key_when_llm_access_is_disabled(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => false,
            'llm_access_mode' => LlmAccessMode::NONE,
            'llm_access_key' => 'llm-test-key',
        ]);

        $response = $this->actingAs($user)->get('/journals/' . $journal->slug . '/settings/llm');

        $response->assertOk();
        $response->assertDontSeeText('llm-test-key');
    }

    #[Test]
    public function it_returns_not_found_if_user_does_not_own_the_journal(): void
    {
        $user = User::factory()->create();
        $otherJournal = Journal::factory()->create();

        $response = $this->actingAs($user)->get('/journals/' . $otherJournal->slug . '/settings/llm');

        $response->assertNotFound();
    }

    #[Test]
    public function it_updates_llm_access_from_none_to_read(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => false,
            'llm_access_mode' => LlmAccessMode::NONE,
        ]);

        $response = $this->actingAs($user)->put('/journals/' . $journal->slug . '/settings/llm', [
            'llm_access_mode' => LlmAccessMode::READ->value,
        ]);

        $response->assertRedirect('/journals/' . $journal->slug . '/settings/llm');
        $response->assertSessionHas('status', __('Changes saved'));

        $this->assertDatabaseHas('journals', [
            'id' => $journal->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ->value,
        ]);
    }

    #[Test]
    public function it_updates_llm_access_from_read_to_read_write_keeping_same_key(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'stable-key-123',
        ]);

        $response = $this->actingAs($user)->put('/journals/' . $journal->slug . '/settings/llm', [
            'llm_access_mode' => LlmAccessMode::READ_WRITE->value,
        ]);

        $response->assertRedirect('/journals/' . $journal->slug . '/settings/llm');
        $response->assertSessionHas('status', __('Changes saved'));

        $this->assertDatabaseHas('journals', [
            'id' => $journal->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE->value,
            'llm_access_key' => 'stable-key-123',
        ]);
    }

    #[Test]
    public function it_disables_llm_access_and_clears_key(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'stable-key-123',
        ]);

        $response = $this->actingAs($user)->put('/journals/' . $journal->slug . '/settings/llm', [
            'llm_access_mode' => LlmAccessMode::NONE->value,
        ]);

        $response->assertRedirect('/journals/' . $journal->slug . '/settings/llm');
        $response->assertSessionHas('status', __('Changes saved'));

        $this->assertDatabaseHas('journals', [
            'id' => $journal->id,
            'has_llm_access' => false,
            'llm_access_mode' => LlmAccessMode::NONE->value,
            'llm_access_key' => null,
        ]);
    }

    #[Test]
    public function it_does_not_dispatch_jobs_if_mode_is_unchanged(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'stable-key-123',
        ]);

        $response = $this->actingAs($user)->put('/journals/' . $journal->slug . '/settings/llm', [
            'llm_access_mode' => LlmAccessMode::READ_WRITE->value,
        ]);

        $response->assertRedirect('/journals/' . $journal->slug . '/settings/llm');
        $response->assertSessionHas('status', __('Changes saved'));

        Queue::assertNothingPushed();
    }

    #[Test]
    public function it_requires_llm_access_mode_field(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->put('/journals/' . $journal->slug . '/settings/llm', []);

        $response->assertSessionHasErrors('llm_access_mode');
    }

    #[Test]
    public function it_rejects_invalid_llm_access_mode_values(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->put('/journals/' . $journal->slug . '/settings/llm', [
            'llm_access_mode' => 'admin',
        ]);

        $response->assertSessionHasErrors('llm_access_mode');
    }

    #[Test]
    public function it_returns_not_found_if_user_does_not_own_the_journal_on_update(): void
    {
        $user = User::factory()->create();
        $otherJournal = Journal::factory()->create();

        $response = $this->actingAs($user)->put('/journals/' . $otherJournal->slug . '/settings/llm', [
            'llm_access_mode' => LlmAccessMode::READ->value,
        ]);

        $response->assertNotFound();
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $journal = Journal::factory()->create();

        $response = $this->put('/journals/' . $journal->slug . '/settings/llm', [
            'llm_access_mode' => LlmAccessMode::READ->value,
        ]);

        $response->assertRedirect('/login');
    }

    #[Test]
    public function it_requires_verified_email(): void
    {
        $user = User::factory()->unverified()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->put('/journals/' . $journal->slug . '/settings/llm', [
            'llm_access_mode' => LlmAccessMode::READ->value,
        ]);

        $response->assertRedirect('/verify-email');
    }

    #[Test]
    public function it_dispatches_log_user_action_job_when_updating(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => false,
            'llm_access_mode' => LlmAccessMode::NONE,
        ]);

        $this->actingAs($user)->put('/journals/' . $journal->slug . '/settings/llm', [
            'llm_access_mode' => LlmAccessMode::READ_WRITE->value,
        ]);

        Queue::assertPushed(LogUserAction::class);
    }

    #[Test]
    public function it_dispatches_update_user_last_activity_date_job_when_updating(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => false,
            'llm_access_mode' => LlmAccessMode::NONE,
        ]);

        $this->actingAs($user)->put('/journals/' . $journal->slug . '/settings/llm', [
            'llm_access_mode' => LlmAccessMode::READ_WRITE->value,
        ]);

        Queue::assertPushed(UpdateUserLastActivityDate::class);
    }
}
