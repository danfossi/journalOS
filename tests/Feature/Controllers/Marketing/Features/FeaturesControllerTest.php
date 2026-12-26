<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Marketing\Features;

use App\Helpers\ModuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class FeaturesControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_renders_the_modules_catalog_with_all_23_modules(): void
    {
        $response = $this->get(route('marketing.features.modules', absolute: false));

        $response->assertOk();
        $response->assertViewIs('marketing.features.modules');
        $response->assertSeeText('23 daily modules');
        $response->assertSeeText('Hobbies & Leisure');
        $response->assertSeeText('Substances & Habits');
        $response->assertSeeText('People & Tags');

        foreach (ModuleCatalog::moduleTitles() as $title) {
            $response->assertSeeText($title);
        }
    }
}
