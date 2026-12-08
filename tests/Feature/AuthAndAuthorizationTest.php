<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Database\Seeders\LolSimulatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LolSimulatorSeeder::class);
    }

    public function test_guest_is_redirected_to_login_on_admin_routes(): void
    {
        $team = Team::firstOrFail();

        $this->post(route('simulations.store'), ['mode' => 'full'])
            ->assertRedirect(route('login'));

        $this->patch(route('teams.update-rating', $team->id), ['rating' => 1500])
            ->assertRedirect(route('login'));

        $this->post(route('statistics.monte-carlo'), ['runs' => 5])
            ->assertRedirect(route('login'));
    }

    public function test_regular_user_receives_403_on_admin_routes(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $team = Team::firstOrFail();

        $this->actingAs($user)
            ->post(route('simulations.store'), ['mode' => 'full'])
            ->assertForbidden();

        $this->actingAs($user)
            ->patch(route('teams.update-rating', $team->id), ['rating' => 1500])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('statistics.monte-carlo'), ['runs' => 5])
            ->assertForbidden();
    }

    public function test_admin_can_access_admin_routes_and_auth_flow_works(): void
    {
        $team = Team::firstOrFail();

        // Register creates a regular user (cannot escalate role)
        $this->post(route('register.post'), [
            'name' => 'Viewer',
            'email' => 'viewer@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertRedirect(route('home'));

        $registered = User::where('email', 'viewer@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_USER, $registered->role);
        $this->assertFalse($registered->isAdmin());

        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();

        // Admin login works and allows rating update
        $this->post(route('login.post'), [
            'email' => 'admin@lol-simulator.local',
            'password' => 'password',
        ])->assertRedirect(route('home'));

        $this->patch(route('teams.update-rating', $team->id), ['rating' => 1555])
            ->assertRedirect(route('teams.index'));

        $this->assertSame(1555, $team->fresh()->rating);
    }
}
