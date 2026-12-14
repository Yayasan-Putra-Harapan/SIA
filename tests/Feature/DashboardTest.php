<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_url_redirects_guests_to_login_page(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_root_url_redirects_authenticated_users_to_their_role_dashboard(): void
    {
        $roles = [
            [UserRole::ADMIN_YAYASAN, 'admin-yayasan.dashboard'],
            [UserRole::GURU, 'guru.dashboard'],
            [UserRole::SISWA, 'siswa.dashboard'],
            [UserRole::ALUMNI, 'alumni.dashboard'],
        ];

        foreach ($roles as [$roleSlug, $routeName]) {
            $user = User::factory()->withRole($roleSlug)->create();

            $this->actingAs($user)
                ->get('/')
                ->assertRedirect(route($routeName));
        }
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_are_redirected_to_their_role_dashboard(): void
    {
        $user = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('admin-yayasan.dashboard'));
    }
}
