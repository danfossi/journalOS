<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Marketing\Docs;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LlmControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_renders_the_llm_and_mcp_documentation_page(): void
    {
        $response = $this->get(route('marketing.docs.concepts.llm', absolute: false));

        $response->assertOk();
        $response->assertViewIs('marketing.docs.llm');
        $response->assertSeeText('LLM access & MCP');
        $response->assertSeeText('MCP (Streamable HTTP)');
        $response->assertSeeText('update_entry');
        $response->assertSeeText('sleep');
        $response->assertSeeText('social_events');
    }
}
