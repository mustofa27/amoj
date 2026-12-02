<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\User;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_landing_and_is_redirected_from_dashboard_to_login(): void
    {
        $this->get('/')->assertOk();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_student_can_login_using_nim_and_cannot_access_lecturer_routes(): void
    {
        $this->seed(LanguageSeeder::class);

        $student = User::factory()->student()->create([
            'nim' => '25019999',
            'email' => 'student99@amoj.local',
            'password' => 'secret123',
        ]);

        $this->post(route('login.store'), [
            'identifier' => '25019999',
            'password' => 'secret123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($student);

        $this->get(route('dashboard'))->assertOk();
        $this->get(route('admin.languages.index'))->assertForbidden();
    }

    public function test_ta_can_access_dashboard_but_not_lecturer_only_language_admin(): void
    {
        $this->seed(LanguageSeeder::class);

        $ta = User::factory()->ta()->create();

        $this->actingAs($ta)->get(route('dashboard'))->assertOk();
        $this->actingAs($ta)->get(route('admin.languages.index'))->assertForbidden();
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->student()->inactive()->create([
            'email' => 'inactive@amoj.local',
            'password' => 'secret123',
        ]);

        $this->post(route('login.store'), [
            'identifier' => 'inactive@amoj.local',
            'password' => 'secret123',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_lecturer_can_manage_language_registry(): void
    {
        $this->seed(LanguageSeeder::class);

        $lecturer = User::factory()->lecturer()->create();
        $python = Language::where('slug', 'python-3')->firstOrFail();

        $this->assertFalse($python->is_active);

        $this->actingAs($lecturer)
            ->get(route('admin.languages.index'))
            ->assertOk();

        $this->actingAs($lecturer)
            ->patch(route('admin.languages.update', $python), [
                'is_active' => true,
                'compiler_flags' => null,
            ])
            ->assertRedirect();

        $this->assertTrue($python->fresh()->is_active);
    }
}
