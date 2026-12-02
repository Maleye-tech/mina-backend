<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Auth\Enums\UserRole;
use Tests\TestCase;

class LoginRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_login_and_me_return_the_student_role(): void
    {
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'password' => 'Password123',
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => $student->email,
            'password' => 'Password123',
        ]);

        $login->assertOk()
            ->assertJsonPath('user.role', UserRole::Student->value)
            ->assertJsonPath('user.role_label', UserRole::Student->label());

        $this->withToken($login->json('token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', UserRole::Student->value);
    }

    public function test_professional_login_and_me_return_the_professional_role(): void
    {
        $professional = User::factory()->create([
            'role' => UserRole::Professional,
            'password' => 'Password123',
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => $professional->email,
            'password' => 'Password123',
        ]);

        $login->assertOk()
            ->assertJsonPath('user.role', UserRole::Professional->value)
            ->assertJsonPath('user.role_label', UserRole::Professional->label());

        $this->withToken($login->json('token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', UserRole::Professional->value);
    }
}
