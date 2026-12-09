<?php

namespace App\Services\Sso;

use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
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
        private readonly bool $frontChannelLogout = true,
        private readonly string $postLogoutRedirectUri = '',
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
            frontChannelLogout: (bool) config('sso.frontchannel_logout', true),
            postLogoutRedirectUri: trim((string) config('sso.post_logout_redirect_uri', '')),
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

    public function isFrontChannelLogoutEnabled(): bool
    {
        return $this->isConfigured() && $this->frontChannelLogout;
    }

    public function hasApplicationCredentials(): bool
    {
        return $this->baseUrl !== ''
            && $this->clientId !== ''
            && $this->clientSecret !== '';
    }

    /**
     * Generate a PKCE S256 verifier (64 URL-safe chars) and corresponding challenge.
     *
     * @return array{verifier: string, challenge: string, method: string}
     */
    public static function generatePkcePair(): array
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return [
            'verifier' => $verifier,
            'challenge' => $challenge,
            'method' => 'S256',
        ];
    }

    public function authorizationUrl(string $state, ?string $codeChallenge = null, string $codeChallengeMethod = 'S256'): string
    {
        $params = [
            'response_type' => 'code',
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'scope' => $this->scopes,
            'state' => $state,
        ];

        if ($codeChallenge !== null && $codeChallenge !== '') {
            $params['code_challenge'] = $codeChallenge;
            $params['code_challenge_method'] = $codeChallengeMethod;
        }

        $query = http_build_query(
            array_filter($params, static fn ($v) => $v !== ''),
            '',
            '&',
            PHP_QUERY_RFC3986
        );

        return "{$this->baseUrl}/oauth/authorize?{$query}";
    }

    /**
     * Build the Front-Channel RP-Initiated Single Logout URL (GET /oauth/logout).
     */
    public function logoutUrl(?string $postLogoutRedirectUri = null): string
    {
        $redirectTarget = $postLogoutRedirectUri !== null
            ? trim($postLogoutRedirectUri)
            : $this->postLogoutRedirectUri;

        $params = [
            'client_id' => $this->clientId,
        ];

        if ($redirectTarget !== '') {
            $params['post_logout_redirect_uri'] = $redirectTarget;
        }

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return "{$this->baseUrl}/oauth/logout?{$query}";
    }

    /**
     * Exchange authorization code (with optional PKCE code_verifier) for opaque access_token + refresh_token.
     *
     * @return array{access_token: string, token_type?: string, expires_in?: int, refresh_token?: string, scope?: string}
     *
     * @throws RequestException
     */
    public function exchangeCode(string $code, ?string $codeVerifier = null): array
    {
        $payload = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
        ];

        if ($codeVerifier !== null && $codeVerifier !== '') {
            $payload['code_verifier'] = $codeVerifier;
        }

        return Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->asForm()
            ->timeout($this->timeoutSeconds)
            ->post('/oauth/token', $payload)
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

    /**
     * Retrieve paginated lecturer directory via Application Data API (GET /api/lecturers).
     *
     * @return array{data: array<int, array<string, mixed>>, meta: array{current_page: int, per_page: int, total: int, last_page: int}}
     *
     * @throws RequestException
     */
    public function listLecturers(?string $q = null, int $perPage = 25, int $page = 1): array
    {
        return $this->fetchApplicationList('/api/lecturers', $q, $perPage, $page);
    }

    /**
     * Retrieve paginated department directory via Application Data API (GET /api/departments).
     *
     * @return array{data: array<int, array<string, mixed>>, meta: array{current_page: int, per_page: int, total: int, last_page: int}}
     *
     * @throws RequestException
     */
    public function listDepartments(?string $q = null, int $perPage = 25, int $page = 1): array
    {
        return $this->fetchApplicationList('/api/departments', $q, $perPage, $page);
    }

    /**
     * Retrieve paginated study program directory via Application Data API (GET /api/program-studies).
     *
     * @return array{data: array<int, array<string, mixed>>, meta: array{current_page: int, per_page: int, total: int, last_page: int}}
     *
     * @throws RequestException
     */
    public function listProgramStudies(?string $q = null, int $perPage = 25, int $page = 1): array
    {
        return $this->fetchApplicationList('/api/program-studies', $q, $perPage, $page);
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
     * Treats 409 (duplicate replay within skew window) as idempotent success.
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
            $response = Http::baseUrl($this->baseUrl)
                ->acceptJson()
                ->withHeaders([
                    'X-SSO-Signature' => $signature,
                ])
                ->timeout(min(10, $this->timeoutSeconds))
                ->withBody($rawJson, 'application/json')
                ->post('/sso/backchannel/logout');

            // 200 OK or 409 Duplicate (already revoked within skew window) are both terminal/idempotent
            if ($response->successful() || $response->status() === 409) {
                return;
            }

            Log::warning('Poltera SSO backchannel logout trigger returned unexpected status.', [
                'user_id' => $user->id,
                'sso_sub' => $user->sso_sub,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Poltera SSO backchannel logout trigger failed.', [
                'user_id' => $user->id,
                'sso_sub' => $user->sso_sub,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, meta: array{current_page: int, per_page: int, total: int, last_page: int}}
     *
     * @throws RequestException
     */
    private function fetchApplicationList(string $endpoint, ?string $q, int $perPage, int $page): array
    {
        $query = array_filter([
            'q' => $q !== null && trim($q) !== '' ? trim($q) : null,
            'per_page' => max(1, min(100, $perPage)),
            'page' => max(1, $page),
        ], static fn ($v) => $v !== null);

        $json = $this->applicationApiHttp()
            ->get($endpoint, $query)
            ->throw()
            ->json();

        return [
            'data' => is_array($json['data'] ?? null) ? $json['data'] : [],
            'meta' => [
                'current_page' => (int) ($json['meta']['current_page'] ?? $page),
                'per_page' => (int) ($json['meta']['per_page'] ?? $perPage),
                'total' => (int) ($json['meta']['total'] ?? 0),
                'last_page' => (int) ($json['meta']['last_page'] ?? 1),
            ],
        ];
    }

    private function applicationApiHttp(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->withHeaders([
                'X-Client-Id' => $this->clientId,
                'X-Client-Secret' => $this->clientSecret,
            ])
            ->timeout($this->timeoutSeconds);
    }
}
