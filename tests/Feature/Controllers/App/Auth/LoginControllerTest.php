<?php

declare(strict_types = 1);

namespace Tests\Feature\Controllers\App\Auth;

use App\Enums\EmailType;
use App\Jobs\SendEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LoginControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_renders_the_login_screen(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    #[Test]
    public function it_authenticates_a_user(): void
    {
        config(['app.show_marketing_site' => false]);
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('journal.index', absolute: false));
    }

    #[Test]
    public function it_does_not_authenticate_a_user_with_invalid_password(): void
    {
        config(['app.show_marketing_site' => false]);
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    #[Test]
    public function it_rejects_overlong_login_email(): void
    {
        config(['app.show_marketing_site' => false]);
        $response = $this->from('/login')->post('/login', [
            'email' => str_repeat('a', 250) . '@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors(['email']);
    }

    #[Test]
    public function it_sends_an_email_on_failed_login(): void
    {
        Queue::fake();
        config(['app.show_marketing_site' => false]);

        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        Queue::assertPushed(
            SendEmail::class,
            fn (SendEmail $job) => $job->emailType === EmailType::LOGIN_FAILED && $job->user->id === $user->id,
        );
    }

    #[Test]
    public function it_logs_out_a_user(): void
    {
        config(['app.show_marketing_site' => false]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    #[Test]
    public function it_authenticates_when_marketing_site_is_enabled_but_turnstile_is_disabled_or_unconfigured(): void
    {
        $user = User::factory()->create();

        config([
            'app.show_marketing_site' => true,
            'turnstile.enabled' => false,
            'turnstile.sitekey' => 'site-key',
            'turnstile.secretkey' => 'secret-key',
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('journal.index', absolute: false));

        $this->post('/logout');

        config([
            'app.show_marketing_site' => true,
            'turnstile.enabled' => true,
            'turnstile.sitekey' => null,
            'turnstile.secretkey' => null,
        ]);

        $responseWithoutKeys = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $responseWithoutKeys->assertRedirect(route('journal.index', absolute: false));
    }

    #[Test]
    public function it_requires_turnstile_response_when_turnstile_is_enabled_and_configured(): void
    {
        config([
            'app.show_marketing_site' => true,
            'turnstile.enabled' => true,
            'turnstile.sitekey' => 'site-key',
            'turnstile.secretkey' => 'secret-key',
        ]);

        $user = User::factory()->create();

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect('/login');
        $response->assertSessionHasErrors(['cf-turnstile-response']);
    }
}
