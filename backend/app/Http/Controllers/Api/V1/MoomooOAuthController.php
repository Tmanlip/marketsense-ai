<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use App\Services\MarketData\Providers\Moomoo\MoomooAuthService;
use App\Services\MarketData\Providers\Moomoo\MoomooRegistrationService;
use App\Services\MarketData\Providers\Moomoo\MoomooTokenStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MoomooOAuthController extends Controller
{
    public function register(Request $request, MoomooRegistrationService $registration): JsonResponse
    {
        try {
            $result = $registration->register();
        } catch (\App\Services\MarketData\Exceptions\ProviderAuthenticationException
            | \App\Services\MarketData\Exceptions\ProviderRateLimitException
            | \App\Services\MarketData\Exceptions\ProviderUnavailableException $exception
        ) {
            return response()->json([
                'status' => 'registration_failed',
                'message' => $exception instanceof \App\Services\MarketData\Exceptions\ProviderAuthenticationException
                    ? 'Moomoo OAuth client registration is not available.'
                    : 'Moomoo OAuth client registration could not be completed.',
            ], $exception instanceof \App\Services\MarketData\Exceptions\ProviderRateLimitException ? 429 : 502);
        }

        return response()->json($result);
    }
    public function authorize(Request $request, MoomooAuthService $auth): RedirectResponse
    {
        $redirect = $auth->createAuthorizationRedirect(
            (string) $request->user()->getAuthIdentifier(),
        );

        return redirect()->away($redirect);
    }

    public function callback(
        Request $request,
        MoomooAuthService $auth,
        MoomooTokenStore $tokenStore,
    ): RedirectResponse
    {
        $state = $request->query('state');
        $code = $request->query('code');

        if (!is_string($state) || $state === ''
            || !is_string($code) || $code === ''
        ) {
            $tokenStore->storeCallbackStatus('missing_parameters');
            return redirect()->to('/?moomoo_oauth=missing_parameters');
        }

        try {
            $auth->exchangeAuthorizationCode($state, $code);
        } catch (ProviderAuthenticationException $exception) {
            $status = match ($exception->getCode()) {
                400, 401 => 'token_rejected',
                409 => 'state_invalid',
                403 => 'scope_unavailable',
                default => 'exchange_failed',
            };
            $tokenStore->storeCallbackStatus($status);
            return redirect()->to('/?moomoo_oauth=' . $status);
        } catch (ProviderRateLimitException) {
            $tokenStore->storeCallbackStatus('rate_limited');
            return redirect()->to('/?moomoo_oauth=rate_limited');
        } catch (ProviderUnavailableException) {
            $tokenStore->storeCallbackStatus('token_endpoint_unavailable');
            return redirect()->to('/?moomoo_oauth=token_endpoint_unavailable');
        }

        $tokenStore->storeCallbackStatus('success');
        return redirect()->to('/?moomoo_oauth=success');
    }

    public function refresh(Request $request, MoomooAuthService $auth): JsonResponse
    {
        try {
            $auth->refreshAccessToken(
                (string) $request->user()->getAuthIdentifier(),
            );
        } catch (ProviderAuthenticationException $exception) {
            return response()->json([
                'status' => 'reauthorization_required',
            ], 401);
        }

        return response()->json([
            'status' => 'refreshed',
        ]);
    }

    public function status(Request $request, MoomooAuthService $auth): JsonResponse
    {
        return response()->json([
            'provider' => 'moomoo',
            'oauth' => $auth->getStatus(
                (string) $request->user()->getAuthIdentifier(),
            ),
        ]);
    }
}
