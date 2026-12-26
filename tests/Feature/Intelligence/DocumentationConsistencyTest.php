<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Helpers\LlmModuleSchema;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DocumentationConsistencyTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function localization_files_are_valid_json(): void
    {
        foreach (['en.json', 'it.json', 'fr.json'] as $file) {
            $path = lang_path($file);
            if (!File::exists($path)) {
                continue;
            }
            $decoded = json_decode((string) File::get($path), true);
            $this->assertSame(JSON_ERROR_NONE, json_last_error(), "Invalid JSON in lang/{$file}");
            $this->assertIsArray($decoded);
        }
    }

    #[Test]
    public function user_facing_views_use_self_analysis_instead_of_legacy_mirror_name(): void
    {
        $dirs = [
            resource_path('views/app/journal/owner-intelligence'),
            resource_path('views/marketing/docs'),
        ];

        foreach ($dirs as $dir) {
            foreach (File::allFiles($dir) as $file) {
                $contents = (string) File::get($file->getPathname());
                $this->assertStringNotContainsString(
                    'The Mirror',
                    $contents,
                    "Obsolete label 'The Mirror' found in {$file->getRelativePathname()}",
                );
            }
        }
    }

    #[Test]
    public function all_mcp_tools_are_documented_in_live_schema_and_mcp_reference(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => 'read_write',
            'llm_access_key' => str_repeat('h', 64),
        ]);

        $response = $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
            'params' => [],
        ])->assertOk();

        /** @var array<int, array{name: string}> $tools */
        $tools = $response->json('result.tools');
        $this->assertGreaterThanOrEqual(67, count($tools));

        $liveMarkdown = LlmModuleSchema::toMarkdown($journal, 'http://localhost');
        $mcpDoc = (string) File::get(base_path('docs/MCP.md'));

        foreach ($tools as $tool) {
            $name = $tool['name'];
            $this->assertStringContainsString("`{$name}`", $liveMarkdown, "Tool {$name} missing from LlmModuleSchema::toMarkdown()");
            $this->assertStringContainsString("`{$name}`", $mcpDoc, "Tool {$name} missing from docs/MCP.md");
        }
    }

    #[Test]
    public function marketing_docs_and_scheduled_command_work_end_to_end(): void
    {
        $this->get('/docs/modules')
            ->assertOk()
            ->assertSeeText('Self-Analysis')
            ->assertSeeText('Predictive Intelligence');

        $this->get('/docs/llm')
            ->assertOk()
            ->assertSeeText('Self-Analysis');

        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $this->artisan('journalos:run-predictive-intelligence', ['--journal-id' => $journal->id])
            ->assertExitCode(0);
    }
}
