<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthResetPasswordPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_page_renders_logo_readonly_email_and_password_toggles(): void
    {
        $user = User::factory()->create([
            'email' => 'resetui@example.com',
        ]);

        $token = Password::createToken($user);

        $response = $this->get(route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ]));

        $response->assertOk();
        $response->assertSee('Create new password', false);
        $response->assertSee('auth-brand', false);
        $response->assertSee('readonly', false);
        $response->assertSee('resetui@example.com', false);
        $response->assertSee('data-pw-toggle="password"', false);
        $response->assertSee('data-pw-toggle="password_confirmation"', false);
        $response->assertSee('At least 8 characters', false);
        $response->assertSee('Back to sign in', false);
    }

    public function test_reset_password_page_shows_expired_state_for_invalid_token(): void
    {
        $user = User::factory()->create([
            'email' => 'expired@example.com',
        ]);

        $response = $this->get(route('password.reset', [
            'token' => 'not-a-valid-token',
            'email' => $user->email,
        ]));

        $response->assertOk();
        $response->assertSee('This reset link is invalid or has expired', false);
        $response->assertSee('Request a new link', false);
        $response->assertDontSee('name="password_confirmation"', false);
    }
}
