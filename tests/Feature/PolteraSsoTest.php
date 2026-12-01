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
            'sso.trigger_backchannel_logout' => true,
        ]);
        $this->app->singleton(PolteraSsoClient::class, fn () => PolteraSsoClient::fromConfig());
    }

    public function test_redirect_stores_state_and_redirects_to_poltera_sso_authorize(): void
    {
        $response = $this->get(route('sso.redirect'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $state = session('sso.oauth_state');

        $this->assertNotEmpty($state);
        $this->assertStringStartsWith('https://sso.poltera.ac.id/oauth/authorize?', $location);
        $this->assertStringContainsString('response_type=code', $location);
        $this->assertStringContainsString('client_id=amoj-client-id', $location);
        $this->assertStringContainsString('scope=openid%20profile%20email', $location);
        $this->assertStringContainsString("state={$state}", $location);
    }

    public function test_callback_handles_oauth_error_and_invalid_state(): void
    {
        // OAuth error from SSO (e.g. access_denied)
        $this->withSession(['sso.oauth_state' => 'valid-state'])
            ->get(route('sso.callback', [
                'error' => 'access_denied',
                'error_description' => 'User type is not allowed for this application.',
                'state' => 'valid-state',
            ]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();

        // Mismatched state
        $this->withSession(['sso.oauth_state' => 'expected-state'])
            ->get(route('sso.callback', [
                'code' => 'auth-code-123',
                'state' => 'tampered-state',
            ]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_callback_exchanges_code_and_provisions_lecturer_and_student_accounts(): void
    {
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

        $this->withSession(['sso.oauth_state' => 'state-abc'])
            ->get(route('sso.callback', ['code' => 'code-xyz', 'state' => 'state-abc']))
            ->assertRedirect(route('dashboard'));

        $lecturer = User::where('sso_sub', '123')->firstOrFail();
        $this->assertAuthenticatedAs($lecturer);
        $this->assertSame(UserRole::Lecturer, $lecturer->role);
        $this->assertSame('19870001', $lecturer->sso_nip);
        $this->assertSame('Teknik Informatika', $lecturer->sso_department);
        $this->assertNull(session('sso.oauth_state'));

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://sso.poltera.ac.id/oauth/token') {
                return false;
            }

            return $request['grant_type'] === 'authorization_code'
                && $request['code'] === 'code-xyz'
                && $request['client_id'] === 'amoj-client-id'
                && $request['client_secret'] === 'super-secret-key';
        });
    }

    public function test_student_sso_links_by_nrp_and_syncs_mutable_email_via_sub(): void
    {
        // Pre-enrolled CSV student without sso_sub yet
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

    public function test_inbound_and_outbound_backchannel_single_logout(): void
    {
        $user = User::factory()->student()->create([
            'sso_sub' => '777',
            'email' => 'sso.user@poltera.ac.id',
        ]);

        // 1. Outbound backchannel logout triggered when SSO user logs out of AMOJ
        Http::fake([
            'https://sso.poltera.ac.id/sso/backchannel/logout' => Http::response([
                'message' => 'Single logout completed.',
            ], 200),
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
            'application_slug' => 'amoj',
            'occurred_at' => now()->toIso8601String(),
            'source' => 'https://sso.poltera.ac.id',
            'method' => 'backchannel',
        ]);

        $this->call('POST', route('sso.backchannel.logout'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SSO_SIGNATURE' => 'invalid-signature',
            'HTTP_X_SSO_EVENT' => 'single_logout',
        ], $rawBody)->assertStatus(401);

        // 3. Valid HMAC signature revokes session immediately via EnsureSsoSessionValid middleware
        $validSig = hash_hmac('sha256', $rawBody, 'super-secret-key');

        $this->call('POST', route('sso.backchannel.logout'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SSO_SIGNATURE' => $validSig,
            'HTTP_X_SSO_EVENT' => 'single_logout',
        ], $rawBody)->assertOk();

        $user->refresh();
        $this->assertNotNull($user->sso_session_invalidated_at);

        // Next request by that user with an older SSO session is immediately logged out!
        $this->actingAs($user)
            ->withSession(['sso.authenticated_at' => now()->subMinute()->getTimestamp()])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
