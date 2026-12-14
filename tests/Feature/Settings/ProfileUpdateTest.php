<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\EducationUnit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->withRole(UserRole::SISWA)->create();

        $response = $this
            ->actingAs($user)
            ->get('/settings/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->withRole(UserRole::SISWA)->create();

        $response = $this
            ->actingAs($user)
            ->patch('/settings/profile', [
                'name' => 'Test User',
                'username' => 'test.user.baru',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test.user.baru', $user->username);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->withRole(UserRole::SISWA)->create();

        $response = $this
            ->actingAs($user)
            ->patch('/settings/profile', [
                'name' => 'Test User',
                'username' => $user->username,
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_users_cannot_escalate_their_own_role_or_education_unit(): void
    {
        $smpUnit = EducationUnit::create([
            'code' => 'SMP',
            'name' => 'SMP Putra Harapan',
            'level' => 'smp',
            'has_risk_analysis' => true,
        ]);

        $sdUnit = EducationUnit::create([
            'code' => 'SD',
            'name' => 'SD Putra Harapan',
            'level' => 'sd',
            'has_risk_analysis' => true,
        ]);

        $adminRole = Role::create([
            'name' => UserRole::ADMIN_YAYASAN->value,
            'display_name' => UserRole::ADMIN_YAYASAN->label(),
        ]);

        $user = User::factory()->withRole(UserRole::SISWA, $smpUnit)->create();
        $originalRoleId = $user->role_id;

        $this->actingAs($user)
            ->patch('/settings/profile', [
                'name' => 'Siswa Tetap',
                'username' => $user->username,
                'email' => $user->email,
                'role_id' => $adminRole->id,
                'education_unit_id' => $sdUnit->id,
                'is_active' => false,
            ])
            ->assertRedirect('/settings/profile');

        $user->refresh();

        $this->assertSame($originalRoleId, $user->role_id);
        $this->assertSame($smpUnit->id, $user->education_unit_id);
        $this->assertTrue($user->is_active);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/settings/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/settings/profile')
            ->delete('/settings/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/settings/profile');

        $this->assertNotNull($user->fresh());
    }
}
