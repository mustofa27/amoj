<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Sso\PolteraSsoClient;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PolteraSsoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LanguageSeeder::class);

        config([
            'sso.enabled' => true,
            'sso.allow_local_login' => true,
            'sso.base_url' => 'https://sso.poltera.ac.id',
            'sso.client_id' => 'amoj-client-id',
            'sso.client_secret' => 'super-secret-key',
            'sso.redirect_uri' => 'https://amoj.poltera.ac.id/auth/sso/callback',
            'sso.scopes' => 'openid profile email',
            'sso.frontchannel_logout' => true,
            'sso.post_logout_redirect_uri' => 'https://amoj.poltera.ac.id/login',
            'sso.trigger_backchannel_logout' => true,
            'sso.backchannel_max_skew_seconds' => 300,
        ]);
        $this->app->singleton(PolteraSsoClient::class, fn () => PolteraSsoClient::fromConfig());
    }

    public function test_redirect_stores_state_and_pkce_s256_challenge(): void
    {
        $response = $this->get(route('sso.redirect'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $state = session('sso.oauth_state');
        $verifier = (string) session('sso.pkce_verifier');

        $this->assertNotEmpty($state);
        $this->assertGreaterThanOrEqual(43, strlen($verifier));
        $this->assertLessThanOrEqual(128, strlen($verifier));

        $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $this->assertStringStartsWith('https://sso.poltera.ac.id/oauth/authorize?', $location);
        $this->assertStringContainsString('response_type=code', $location);
        $this->assertStringContainsString('client_id=amoj-client-id', $location);
        $this->assertStringContainsString('scope=openid%20profile%20email', $location);
        $this->assertStringContainsString("state={$state}", $location);
        $this->assertStringContainsString('code_challenge_method=S256', $location);
        $this->assertStringContainsString("code_challenge={$expectedChallenge}", $location);
    }

    public function test_callback_handles_oauth_error_and_invalid_state(): void
    {
        // OAuth error from SSO (e.g. access_denied)
        $this->withSession(['sso.oauth_state' => 'valid-state', 'sso.pkce_verifier' => 'v'])
            ->get(route('sso.callback', [
                'error' => 'access_denied',
                'error_description' => 'User type is not allowed for this application.',
                'state' => 'valid-state',
            ]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();

        // Mismatched state
        $this->withSession(['sso.oauth_state' => 'expected-state', 'sso.pkce_verifier' => 'v'])
            ->get(route('sso.callback', [
                'code' => 'auth-code-123',
                'state' => 'tampered-state',
            ]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_callback_exchanges_code_with_pkce_verifier_and_provisions_lecturer(): void
    {
        $pkce = PolteraSsoClient::generatePkcePair();

        Http::fake([
            'https://sso.poltera.ac.id/oauth/token' => Http::response([
                'access_token' => 'opaque-access-token',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'refresh_token' => 'opaque-refresh-token',
                'scope' => 'openid profile email',
            ], 200),
            'https://sso.poltera.ac.id/oauth/userinfo' => Http::response([
                'sub' => '123',
                'name' => 'Dr. Ahmad Mustofa',
                'email' => 'mustofaahmad@poltera.ac.id',
                'avatar' => null,
                'department' => 'Teknik Informatika',
                'job_title' => 'Lecturer',
                'user_type' => 'employee',
                'employee_type' => 'lecturer',
                'nip' => '19870001',
                'nrp' => null,
                'roles' => [['name' => 'Lecturer', 'slug' => 'lecturer']],
            ], 200),
        ]);

        $this->withSession([
            'sso.oauth_state' => 'state-abc',
            'sso.pkce_verifier' => $pkce['verifier'],
        ])
            ->get(route('sso.callback', ['code' => 'code-xyz', 'state' => 'state-abc']))
            ->assertRedirect(route('dashboard'));

        $lecturer = User::where('sso_sub', '123')->firstOrFail();
        $this->assertAuthenticatedAs($lecturer);
        $this->assertSame(UserRole::Lecturer, $lecturer->role);
        $this->assertSame('19870001', $lecturer->sso_nip);
        $this->assertSame('Teknik Informatika', $lecturer->sso_department);
        $this->assertNull(session('sso.oauth_state'));
        $this->assertNull(session('sso.pkce_verifier'));

        Http::assertSent(function ($request) use ($pkce) {
            if ($request->url() !== 'https://sso.poltera.ac.id/oauth/token') {
                return false;
            }

            return $request['grant_type'] === 'authorization_code'
                && $request['code'] === 'code-xyz'
                && $request['client_id'] === 'amoj-client-id'
                && $request['client_secret'] === 'super-secret-key'
                && $request['code_verifier'] === $pkce['verifier'];
        });
    }

    public function test_student_sso_links_by_nrp_and_syncs_mutable_email_via_sub(): void
    {
        $existing = User::factory()->student()->create([
            'nim' => '25010155',
            'name' => 'Old Name',
            'email' => 'old.student@poltera.ac.id',
            'sso_sub' => null,
        ]);

        Http::fake([
            'https://sso.poltera.ac.id/oauth/token' => Http::response([
                'access_token' => 'stu-token',
                'refresh_token' => 'stu-refresh',
            ], 200),
            'https://sso.poltera.ac.id/oauth/userinfo' => Http::response([
                'sub' => '9001',
                'name' => 'Budi Microsoft Synced',
                'email' => 'budi.new@poltera.ac.id',
                'user_type' => 'student',
                'employee_type' => null,
                'nip' => null,
                'nrp' => '25010155',
                'roles' => [['name' => 'Student', 'slug' => 'student']],
            ], 200),
        ]);

        $this->withSession(['sso.oauth_state' => 'stu-state'])
            ->get(route('sso.callback', ['code' => 'stu-code', 'state' => 'stu-state']))
            ->assertRedirect(route('dashboard'));

        $existing->refresh();
        $this->assertAuthenticatedAs($existing);
        $this->assertSame('9001', $existing->sso_sub);
        $this->assertSame('Budi Microsoft Synced', $existing->name);
        $this->assertSame('budi.new@poltera.ac.id', $existing->email);
        $this->assertSame('25010155', $existing->nim);
    }

    public function test_frontchannel_rp_initiated_single_logout_for_standard_and_inertia_requests(): void
    {
        Http::fake();

        $ssoUser = User::factory()->student()->create([
            'sso_sub' => '888',
            'email' => 'slo.student@poltera.ac.id',
        ]);

        $expectedLogoutUrl = 'https://sso.poltera.ac.id/oauth/logout'
            .'?client_id=amoj-client-id'
            .'&post_logout_redirect_uri=https%3A%2F%2Famoj.poltera.ac.id%2Flogin';

        // 1. Standard browser POST /logout -> 302 external redirect to SSO /oauth/logout
        $this->actingAs($ssoUser)
            ->withSession(['sso.authenticated_at' => time() - 30])
            ->post(route('logout'))
            ->assertRedirect($expectedLogoutUrl);

        $this->assertGuest();

        // 2. Inertia XHR POST /logout -> 409 Conflict with X-Inertia-Location header
        $this->actingAs($ssoUser)
            ->withSession(['sso.authenticated_at' => time() - 30])
            ->withHeaders(['X-Inertia' => 'true'])
            ->post(route('logout'))
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', $expectedLogoutUrl);

        $this->assertGuest();

        // Front-channel SLO must not fire a redundant server-to-server backchannel POST
        Http::assertNothingSent();

        // 3. Non-SSO local user logs out locally without redirecting to SSO
        $localUser = User::factory()->lecturer()->create();

        $this->actingAs($localUser)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_inbound_and_fallback_backchannel_single_logout_are_idempotent(): void
    {
        config(['sso.frontchannel_logout' => false]);
        $this->app->singleton(PolteraSsoClient::class, fn () => PolteraSsoClient::fromConfig());

        $user = User::factory()->student()->create([
            'sso_sub' => '777',
            'email' => 'sso.user@poltera.ac.id',
        ]);

        // 1. Fallback outbound backchannel logout when frontchannel_logout=false (409 handled cleanly)
        Http::fake([
            'https://sso.poltera.ac.id/sso/backchannel/logout' => Http::response([
                'message' => 'Duplicate backchannel logout request detected.',
            ], 409),
        ]);

        $this->actingAs($user)
            ->withSession(['sso.authenticated_at' => time() - 60])
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://sso.poltera.ac.id/sso/backchannel/logout') {
                return false;
            }
            $expectedSig = hash_hmac('sha256', $request->body(), 'super-secret-key');

            return $request->hasHeader('X-SSO-Signature', $expectedSig)
                && $request['client_id'] === 'amoj-client-id'
                && $request['user_id'] === 777;
        });

        // 2. Inbound backchannel logout rejects invalid signature (401)
        $rawBody = json_encode([
            'event' => 'sso.single_logout',
            'user_id' => 777,
            'user_email' => 'sso.user@poltera.ac.id',
            'timestamp' => time(),
            'application_slug' => 'amoj',
            'occurred_at' => now()->toIso8601String(),
            'source' => 'https://sso.poltera.ac.id',
            'method' => 'rp_initiated',
        ]);

        $this->call('POST', route('sso.backchannel.logout'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SSO_SIGNATURE' => 'invalid-signature',
            'HTTP_X_SSO_EVENT' => 'single_logout',
        ], $rawBody)->assertStatus(401);

        // 3. Inbound backchannel logout rejects stale timestamp outside skew window (422)
        $staleBody = json_encode([
            'event' => 'sso.single_logout',
            'user_id' => 777,
            'user_email' => 'sso.user@poltera.ac.id',
            'timestamp' => time() - 600,
            'application_slug' => 'amoj',
            'occurred_at' => now()->subMinutes(10)->toIso8601String(),
            'source' => 'https://sso.poltera.ac.id',
            'method' => 'rp_initiated',
        ]);
        $staleSig = hash_hmac('sha256', $staleBody, 'super-secret-key');

        $this->call('POST', route('sso.backchannel.logout'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SSO_SIGNATURE' => $staleSig,
            'HTTP_X_SSO_EVENT' => 'single_logout',
        ], $staleBody)->assertStatus(422);

        // 4. Valid HMAC signature + fresh timestamp revokes session & remains idempotent across retries (200 twice)
        $validSig = hash_hmac('sha256', $rawBody, 'super-secret-key');

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $this->call('POST', route('sso.backchannel.logout'), [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SSO_SIGNATURE' => $validSig,
                'HTTP_X_SSO_EVENT' => 'single_logout',
            ], $rawBody)->assertOk();
        }

        $user->refresh();
        $this->assertNotNull($user->sso_session_invalidated_at);

        // Next request by that user with an older SSO session is immediately logged out
        $this->actingAs($user)
            ->withSession(['sso.authenticated_at' => now()->subMinute()->getTimestamp()])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_application_data_apis_and_lecturer_sync_command(): void
    {
        Http::fake([
            'https://sso.poltera.ac.id/api/lecturers*' => Http::response([
                'data' => [
                    [
                        'id' => 501,
                        'nip' => '19880101',
                        'name' => 'Dr. Siti Rahmawati',
                        'email' => 'siti.dosen@poltera.ac.id',
                        'job_title' => 'Lecturer',
                        'is_active' => true,
                        'department' => 'Teknik Informatika',
                        'program_study' => 'D3 Teknik Informatika',
                        'support_unit' => null,
                        'affiliations' => [],
                    ],
                ],
                'meta' => [
                    'current_page' => 1,
                    'per_page' => 50,
                    'total' => 1,
                    'last_page' => 1,
                ],
            ], 200),
            'https://sso.poltera.ac.id/api/departments*' => Http::response([
                'data' => [['id' => 1, 'code' => 'TI', 'name' => 'Teknik Informatika', 'is_active' => true, 'head' => null]],
                'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1],
            ], 200),
            'https://sso.poltera.ac.id/api/program-studies*' => Http::response([
                'data' => [['id' => 10, 'department_id' => 1, 'code' => 'D3-TI', 'name' => 'Teknik Informatika', 'academic_degree' => 'D3', 'is_active' => true, 'department' => ['id' => 1, 'code' => 'TI', 'name' => 'Teknik Informatika'], 'head' => null]],
                'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1],
            ], 200),
        ]);

        $client = app(PolteraSsoClient::class);

        $depts = $client->listDepartments('TI', 25, 1);
        $this->assertCount(1, $depts['data']);
        $this->assertSame('TI', $depts['data'][0]['code']);

        $progs = $client->listProgramStudies('D3', 25, 1);
        $this->assertCount(1, $progs['data']);
        $this->assertSame('D3-TI', $progs['data'][0]['code']);

        $this->artisan('sso:sync-lecturers')->assertExitCode(0);

        $synced = User::where('sso_sub', '501')->firstOrFail();
        $this->assertSame('Dr. Siti Rahmawati', $synced->name);
        $this->assertSame('19880101', $synced->sso_nip);
        $this->assertSame(UserRole::Lecturer, $synced->role);

        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://sso.poltera.ac.id/api/lecturers')
                && $request->hasHeader('X-Client-Id', 'amoj-client-id')
                && $request->hasHeader('X-Client-Secret', 'super-secret-key');
        });
    }
}
