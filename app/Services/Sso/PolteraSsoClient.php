<?php

namespace App\Services\Sso;

use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PolteraSsoClient
{
    public function __construct(
        private readonly bool $enabled,
        private readonly string $baseUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $redirectUri,
        private readonly string $scopes,
        private readonly int $timeoutSeconds = 15,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            enabled: (bool) config('sso.enabled', false),
            baseUrl: rtrim((string) config('sso.base_url', 'https://sso.poltera.ac.id'), '/'),
            clientId: (string) config('sso.client_id', ''),
            clientSecret: (string) config('sso.client_secret', ''),
            redirectUri: (string) config('sso.redirect_uri', ''),
            scopes: (string) config('sso.scopes', 'openid profile email'),
            timeoutSeconds: (int) config('sso.timeout_seconds', 15),
        );
    }

    public function isConfigured(): bool
    {
        return $this->enabled
            && $this->baseUrl !== ''
            && $this->clientId !== ''
            && $this->clientSecret !== ''
            && $this->redirectUri !== '';
    }

    public function authorizationUrl(string $state): string
    {
        $query = http_build_query(
            array_filter([
                'response_type' => 'code',
                'client_id' => $this->clientId,
                'redirect_uri' => $this->redirectUri,
                'scope' => $this->scopes,
                'state' => $state,
            ], static fn ($v) => $v !== ''),
            '',
            '&',
            PHP_QUERY_RFC3986
        );

        return "{$this->baseUrl}/oauth/authorize?{$query}";
    }

    /**
     * Exchange authorization code for opaque access_token + refresh_token.
     *
     * @return array{access_token: string, token_type?: string, expires_in?: int, refresh_token?: string, scope?: string}
     *
     * @throws RequestException
     */
    public function exchangeCode(string $code): array
    {
        return Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->asForm()
            ->timeout($this->timeoutSeconds)
            ->post('/oauth/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'redirect_uri' => $this->redirectUri,
            ])
            ->throw()
            ->json();
    }

    /**
     * Refresh an access token (SSO rotates refresh_token on each call).
     *
     * @return array{access_token: string, token_type?: string, expires_in?: int, refresh_token?: string, scope?: string}
     *
     * @throws RequestException
     */
    public function refreshToken(string $refreshToken): array
    {
        return Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->asForm()
            ->timeout($this->timeoutSeconds)
            ->post('/oauth/token', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ])
            ->throw()
            ->json();
    }

    /**
     * Fetch authenticated user profile from GET /oauth/userinfo.
     *
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function fetchUserInfo(string $accessToken): array
    {
        return Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->withToken($accessToken)
            ->timeout($this->timeoutSeconds)
            ->get('/oauth/userinfo')
            ->throw()
            ->json();
    }

    public function signPayload(string $rawJson): string
    {
        return hash_hmac('sha256', $rawJson, $this->clientSecret);
    }

    public function verifySignature(string $rawBody, ?string $signature): bool
    {
        if ($this->clientSecret === '' || $signature === null || $signature === '') {
            return false;
        }

        $expected = $this->signPayload($rawBody);

        return hash_equals($expected, strtolower(trim($signature)));
    }

    /**
     * Notify Poltera SSO to perform single logout across connected apps.
     */
    public function triggerBackchannelLogout(User $user): void
    {
        if (! $this->isConfigured() || ! config('sso.trigger_backchannel_logout', true)) {
            return;
        }

        $payload = [
            'client_id' => $this->clientId,
            'timestamp' => time(),
        ];

        if ($user->sso_sub !== null && is_numeric($user->sso_sub)) {
            $payload['user_id'] = (int) $user->sso_sub;
        } else {
            $payload['user_email'] = $user->email;
        }

        $rawJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $signature = $this->signPayload($rawJson);

        try {
            Http::baseUrl($this->baseUrl)
                ->acceptJson()
                ->withHeaders([
                    'X-SSO-Signature' => $signature,
                ])
                ->timeout(min(10, $this->timeoutSeconds))
                ->withBody($rawJson, 'application/json')
                ->post('/sso/backchannel/logout')
                ->throw();
        } catch (Throwable $e) {
            Log::warning('Poltera SSO backchannel logout trigger failed.', [
                'user_id' => $user->id,
                'sso_sub' => $user->sso_sub,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
