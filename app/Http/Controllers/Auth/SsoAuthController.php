<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Sso\PolteraSsoClient;
use App\Services\Sso\SsoUserProvisioner;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SsoAuthController extends Controller
{
    public function redirect(Request $request, PolteraSsoClient $sso): RedirectResponse
    {
        if (! $sso->isConfigured()) {
            return redirect()
                ->route('login')
                ->with('error', 'Poltera SSO is not configured on this server.');
        }

        $state = Str::random(40);
        $pkce = PolteraSsoClient::generatePkcePair();

        $request->session()->put('sso.oauth_state', $state);
        $request->session()->put('sso.pkce_verifier', $pkce['verifier']);

        return redirect()->away(
            $sso->authorizationUrl($state, $pkce['challenge'], $pkce['method'])
        );
    }

    public function callback(
        Request $request,
        PolteraSsoClient $sso,
        SsoUserProvisioner $provisioner,
    ): RedirectResponse {
        if (! $sso->isConfigured()) {
            return redirect()
                ->route('login')
                ->with('error', 'Poltera SSO is not configured.');
        }

        // 1. Handle OAuth error responses before attempting token exchange
        if ($request->query('error')) {
            $errorCode = (string) $request->query('error');
            $errorDesc = (string) $request->query('error_description', 'SSO authorization was denied.');

            Log::warning('Poltera SSO callback returned OAuth error.', [
                'error' => $errorCode,
                'error_description' => $errorDesc,
            ]);

            $request->session()->forget(['sso.oauth_state', 'sso.pkce_verifier']);

            return redirect()
                ->route('login')
                ->with('error', "SSO Login Failed ({$errorCode}): {$errorDesc}");
        }

        // 2. Validate CSRF state
        $expectedState = (string) $request->session()->get('sso.oauth_state', '');
        $actualState = (string) $request->query('state', '');

        if ($expectedState === '' || $actualState === '' || ! hash_equals($expectedState, $actualState)) {
            Log::warning('Poltera SSO callback failed state verification.');

            return redirect()
                ->route('login')
                ->with('error', 'Invalid or expired SSO login session. Please try signing in again.');
        }

        $pkceVerifier = (string) $request->session()->get('sso.pkce_verifier', '');
        $request->session()->forget(['sso.oauth_state', 'sso.pkce_verifier']);

        $authorizationCode = trim((string) $request->query('code', ''));
        if ($authorizationCode === '') {
            return redirect()
                ->route('login')
                ->with('error', 'Missing authorization code from SSO server.');
        }

        // 3. Exchange authorization code (with PKCE verifier) & retrieve userinfo from backend
        try {
            $tokenPayload = $sso->exchangeCode(
                $authorizationCode,
                $pkceVerifier !== '' ? $pkceVerifier : null,
            );
            $accessToken = (string) ($tokenPayload['access_token'] ?? '');

            if ($accessToken === '') {
                throw new \RuntimeException('SSO token response did not include an access_token.');
            }

            $profile = $sso->fetchUserInfo($accessToken);
            $user = $provisioner->provision($profile);
        } catch (RequestException $e) {
            $status = $e->response->status();
            $body = $e->response->json();

            Log::error('Poltera SSO HTTP error during token exchange or userinfo.', [
                'status' => $status,
                'error' => $body['error'] ?? null,
                'description' => $body['error_description'] ?? $e->getMessage(),
            ]);

            if ($status === 429) {
                return redirect()
                    ->route('login')
                    ->with('error', 'Poltera SSO is busy (rate limit reached). Please wait a moment and try again.');
            }

            if ($status === 403) {
                $desc = is_array($body) && ! empty($body['error_description'])
                    ? (string) $body['error_description']
                    : 'You do not have active access to AMOJ in Poltera SSO.';

                return redirect()
                    ->route('login')
                    ->with('error', $desc);
            }

            return redirect()
                ->route('login')
                ->with('error', 'Unable to complete Poltera SSO sign-in. Please try again or contact your lecturer.');
        } catch (Throwable $e) {
            Log::error('Poltera SSO token exchange or userinfo failed.', [
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->route('login')
                ->with('error', 'Unable to complete Poltera SSO sign-in. Please try again or contact your lecturer.');
        }

        if (! $user->is_active) {
            return redirect()
                ->route('login')
                ->with('error', 'Your AMOJ account has been deactivated. Contact your lecturer.');
        }

        Auth::login($user, remember: false);
        $request->session()->regenerate();
        $request->session()->put('sso.authenticated_at', time());
        $request->session()->put('sso.access_token', $accessToken);

        if (! empty($tokenPayload['refresh_token'])) {
            $request->session()->put('sso.refresh_token', (string) $tokenPayload['refresh_token']);
        }

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Inbound Backchannel Single Logout webhook called by Poltera SSO.
     * Endpoint registered in SSO Admin Panel as `backchannel_logout_uri`: https://amoj.poltera.ac.id/auth/sso/logout
     * Must remain fast (< 5s) and idempotent across SSO's automatic delivery retries.
     */
    public function backchannelLogout(Request $request, PolteraSsoClient $sso): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-SSO-Signature');

        if (! $sso->verifySignature($rawBody, $signature)) {
            Log::warning('Poltera SSO backchannel logout rejected: invalid HMAC signature.', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $eventHeader = $request->header('X-SSO-Event');
        if ($eventHeader !== null && $eventHeader !== '' && $eventHeader !== 'single_logout') {
            return response()->json(['status' => 'ignored']);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid JSON payload.'], 400);
        }

        $maxSkew = (int) config('sso.backchannel_max_skew_seconds', 300);
        if ($maxSkew > 0 && array_key_exists('timestamp', $payload) && $payload['timestamp'] !== null) {
            if (! is_numeric($payload['timestamp']) || abs(time() - (int) $payload['timestamp']) > $maxSkew) {
                Log::warning('Poltera SSO backchannel logout rejected: timestamp out of allowed window.', [
                    'ip' => $request->ip(),
                    'timestamp' => $payload['timestamp'],
                ]);

                return response()->json(['message' => 'Request timestamp is out of allowed window.'], 422);
            }
        }

        $ssoUserId = isset($payload['user_id']) ? trim((string) $payload['user_id']) : '';
        $userEmail = isset($payload['user_email']) ? strtolower(trim((string) $payload['user_email'])) : '';

        if ($ssoUserId === '' && $userEmail === '') {
            return response()->json(['message' => 'Missing user identifier.'], 422);
        }

        $user = User::query()
            ->when($ssoUserId !== '', fn ($q) => $q->where('sso_sub', $ssoUserId))
            ->when($userEmail !== '', fn ($q) => $ssoUserId !== '' ? $q->orWhere('email', $userEmail) : $q->where('email', $userEmail))
            ->first();

        if ($user) {
            $user->forceFill([
                'sso_session_invalidated_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
