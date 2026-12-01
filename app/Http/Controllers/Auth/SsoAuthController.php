<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Sso\PolteraSsoClient;
use App\Services\Sso\SsoUserProvisioner;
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
        $request->session()->put('sso.oauth_state', $state);

        return redirect()->away($sso->authorizationUrl($state));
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

            $request->session()->forget('sso.oauth_state');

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

        $request->session()->forget('sso.oauth_state');

        $authorizationCode = trim((string) $request->query('code', ''));
        if ($authorizationCode === '') {
            return redirect()
                ->route('login')
                ->with('error', 'Missing authorization code from SSO server.');
        }

        // 3. Exchange authorization code & retrieve userinfo from backend
        try {
            $tokenPayload = $sso->exchangeCode($authorizationCode);
            $accessToken = (string) ($tokenPayload['access_token'] ?? '');

            if ($accessToken === '') {
                throw new \RuntimeException('SSO token response did not include an access_token.');
            }

            $profile = $sso->fetchUserInfo($accessToken);
            $user = $provisioner->provision($profile);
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
     * Endpoint registered in SSO Admin Panel as `logout_uri`: https://amoj.poltera.ac.id/auth/sso/logout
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

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid JSON payload.'], 400);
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
