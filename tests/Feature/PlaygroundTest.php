<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\User;
use App\Services\Judge0\Judge0Client;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlaygroundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LanguageSeeder::class);
    }

    public function test_guests_are_redirected_from_playground(): void
    {
        $this->get(route('playground.index'))->assertRedirect(route('login'));
        $this->postJson(route('playground.run'), [])->assertUnauthorized();
    }

    public function test_all_authenticated_roles_can_open_playground_outside_problems(): void
    {
        $student = User::factory()->student()->create();
        $ta = User::factory()->ta()->create();
        $lecturer = User::factory()->lecturer()->create();

        $this->actingAs($student)->get(route('playground.index'))->assertOk();
        $this->actingAs($ta)->get(route('playground.index'))->assertOk();
        $this->actingAs($lecturer)->get(route('playground.index'))->assertOk();
    }

    public function test_user_can_compile_and_run_code_and_receive_compiler_diagnostics(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        $lecturer = User::factory()->lecturer()->create();
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();

        Http::fake([
            'http://judge0-test:2358/submissions?base64_encoded=true&wait=true' => Http::sequence()
                ->push([
                    'status' => ['id' => 3, 'description' => 'Accepted'],
                    'stdout' => base64_encode("Hello, Poltera!\n"),
                    'stderr' => null,
                    'compile_output' => null,
                    'time' => '0.015',
                    'memory' => 2048,
                ], 200)
                ->push([
                    'status' => ['id' => 6, 'description' => 'Compilation Error'],
                    'stdout' => null,
                    'stderr' => null,
                    'compile_output' => base64_encode("main.cpp:4:5: error: expected ';'\n"),
                    'time' => null,
                    'memory' => null,
                ], 200),
        ]);

        // 1. Successful compile & execution
        $this->actingAs($lecturer)
            ->postJson(route('playground.run'), [
                'language_id' => $cpp->id,
                'source_code' => "#include <iostream>\nint main(){ std::string s; std::cin >> s; std::cout << \"Hello, \" << s << \"!\\n\"; }",
                'stdin' => "Poltera\n",
            ])
            ->assertOk()
            ->assertJson([
                'verdict' => 'AC',
                'status_description' => 'Accepted',
                'stdout' => "Hello, Poltera!\n",
                'stderr' => '',
                'compile_output' => '',
                'time_ms' => 15,
                'memory_kb' => 2048,
            ]);

        // 2. Compilation error returns compiler diagnostics cleanly
        $this->actingAs($lecturer)
            ->postJson(route('playground.run'), [
                'language_id' => $cpp->id,
                'source_code' => 'int main() { return 0 }',
                'stdin' => '',
            ])
            ->assertOk()
            ->assertJson([
                'verdict' => 'CE',
                'status_description' => 'Compilation Error',
                'compile_output' => "main.cpp:4:5: error: expected ';'\n",
            ]);
    }

    public function test_playground_rejects_inactive_language_and_invalid_input_and_handles_runner_outage(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        $student = User::factory()->student()->create();
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();
        $python = Language::where('slug', 'python-3')->firstOrFail();
        $this->assertFalse($python->is_active);

        // Inactive language -> 404
        $this->actingAs($student)
            ->postJson(route('playground.run'), [
                'language_id' => $python->id,
                'source_code' => 'print(1)',
            ])
            ->assertNotFound();

        // Empty code -> 422
        $this->actingAs($student)
            ->postJson(route('playground.run'), [
                'language_id' => $cpp->id,
                'source_code' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['source_code']);

        // Runner unavailable -> 503
        Http::fake([
            'http://judge0-test:2358/submissions?base64_encoded=true&wait=true' => Http::response(['error' => 'down'], 500),
        ]);

        $this->actingAs($student)
            ->postJson(route('playground.run'), [
                'language_id' => $cpp->id,
                'source_code' => 'int main(){return 0;}',
            ])
            ->assertStatus(503);
    }
}
