<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Marketing\Docs\Modules;

use App\Helpers\ModuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ModulesControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_renders_all_23_modules_plis_domains_and_features(): void
    {
        $response = $this->get(route('marketing.docs.concepts.modules', absolute: false));

        $response->assertOk();
        $response->assertViewIs('marketing.docs.modules.index');

        foreach (ModuleCatalog::moduleKeys() as $moduleKey) {
            $response->assertSeeText($moduleKey);
        }

        $response->assertSeeText('Complete Module Reference (23 Modules)');
        $response->assertSeeText('Digital Activity');
        $response->assertSeeText('Health Biometrics');
        $response->assertSeeText('Granular Nutrition');
        $response->assertSeeText('Social Interactions');
        $response->assertSeeText('Personal Finance');
        $response->assertSeeText('Goals & Milestones');

        $response->assertSeeText('Owner Intelligence');
        $response->assertSeeText('People Intelligence');
        $response->assertSeeText('Personal Knowledge Graph');
        $response->assertSeeText('Unified Life Timeline');
        $response->assertSeeText('Full-Text Search');
        $response->assertSeeText('Android Mobile Agent');
        $response->assertSeeText('MCP');
    }

    #[Test]
    public function it_renders_modules_docs_in_italian(): void
    {
        app()->setLocale('it');

        $response = $this->withSession(['locale' => 'it'])
            ->get(route('marketing.docs.concepts.modules', absolute: false));

        $response->assertOk();
        $response->assertSeeText('Moduli e Funzionalità');
        $response->assertSeeText('5 Categorie Principali');
        $response->assertSeeText('Funzionalità Dettagliate della Piattaforma');
    }
}
