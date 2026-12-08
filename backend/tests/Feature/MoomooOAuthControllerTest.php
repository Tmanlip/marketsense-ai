<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MarketData\Providers\Moomoo\MoomooTokenStore;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class MoomooOAuthControllerTest extends TestCase
{
    public function test_registration_endpoint_requires_authentication(): void
    {
        Authenticate::redirectUsing(fn () => '/login');

        $this->postJson('/api/v1/providers/moomoo/oauth/register')
            ->assertUnauthorized();
    }

    public function test_authorize_requires_an_authenticated_user(): void
    {
        Authenticate::redirectUsing(fn () => '/login');

        $this->get('/api/v1/providers/moomoo/oauth/authorize')
            ->assertRedirect();
    }

    public function test_authorization_redirect_contains_local_callback_and_pkce(): void
    {
        Config::set([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.redirect_uri' => 'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
            'services.moomoo.authorization_url' => 'https://webapi.moomoo.com/oauth2/authorize/confirm',
        ]);

        $user = new User();
        $user->setAttribute('id', 42);

        $response = $this->actingAs($user, 'sanctum')
            ->get('/api/v1/providers/moomoo/oauth/authorize');

        $response->assertRedirectContains(
            'https://webapi.moomoo.com/oauth2/authorize/confirm'
        );
        $location = $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('http://localhost:8000/api/v1/providers/moomoo/oauth/callback', $query['redirect_uri']);
        $this->assertArrayNotHasKey('scope', $query);
        $this->assertSame('S256', $query['code_challenge_method']);
    }

    public function test_callback_rejects_missing_state_or_code(): void
    {
        $this->get('/api/v1/providers/moomoo/oauth/callback')
            ->assertRedirect('/?moomoo_oauth=missing_parameters');
    }

    public function test_status_does_not_return_tokens(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);
        $store = app(MoomooTokenStore::class);
        $store->storeTokens((string) $user->getAuthIdentifier(), [
            'access_token' => 'secret-access-token',
            'refresh_token' => 'secret-refresh-token',
            'expires_at' => time() + 3600,
            'scope' => 'quote:read',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers/moomoo/oauth/status');

        $response->assertOk()
            ->assertJson([
                'provider' => 'moomoo',
                'oauth' => [
                    'authorized' => true,
                    'access_token_valid' => true,
                    'refresh_available' => true,
                    'scope' => 'quote:read',
                ],
            ])
            ->assertJsonMissing([
                'secret-access-token',
                'secret-refresh-token',
            ]);
    }
}
