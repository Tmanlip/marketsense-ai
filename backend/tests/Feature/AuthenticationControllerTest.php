<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'developer@example.test',
            'password' => 'Strong-Test-Password-123!',
        ]);

        $response = $this->withHeader('Origin', 'http://localhost:5173')
            ->postJson('/api/v1/login', [
                'email' => $user->email,
                'password' => 'Strong-Test-Password-123!',
            ]);

        $response->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.password');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'developer@example.test',
            'password' => 'Strong-Test-Password-123!',
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => 'developer@example.test',
            'password' => 'Wrong-Password',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest('web');
    }

    public function test_login_requires_email_and_password(): void
    {
        $response = $this->postJson('/api/v1/login', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeader('Origin', 'http://localhost:5173')
            ->actingAs($user, 'web')
            ->postJson('/api/v1/logout');

        $response->assertOk();
        $this->assertGuest('web');
    }

    public function test_user_endpoint_returns_authenticated_user(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeader('Origin', 'http://localhost:5173')
            ->actingAs($user, 'web')
            ->getJson('/api/v1/user');

        $response->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonMissingPath('password');
    }

    public function test_user_endpoint_rejects_guests(): void
    {
        $response = $this->getJson('/api/v1/user');

        $response->assertUnauthorized();
    }
}
