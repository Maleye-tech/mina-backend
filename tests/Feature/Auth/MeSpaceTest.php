<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Auth\Enums\UserRole;
use Tests\TestCase;

class MeSpaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_space_requires_authentication(): void
    {
        $this->getJson('/api/v1/me/space')->assertUnauthorized();
    }

    public function test_space_returns_the_student_profile(): void
    {
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'pseudonym' => 'ColombeSereine',
            'preferred_language' => 'fr',
            'education_level' => 'Licence 3',
            'study_field' => 'Psychologie',
            'university' => 'Université de Yaoundé I',
        ]);

        $response = $this->withToken($this->tokenFor($student))
            ->getJson('/api/v1/me/space')
            ->assertOk()
            ->assertJsonPath('user.role', 'student')
            ->assertJsonPath('user.role_label', 'Étudiant')
            ->assertJsonPath('user.pseudonym', 'ColombeSereine')
            ->assertJsonPath('user.preferences.language', 'fr')
            ->assertJsonPath('user.role_profile.type', 'student')
            ->assertJsonPath('user.role_profile.university', 'Université de Yaoundé I');

        $this->assertArrayHasKey('personal_data', $response->json('user.consents'));
        $this->assertArrayHasKey('mental_health_data', $response->json('user.consents'));
        $this->assertNoCareData($response->getContent());
    }

    public function test_space_returns_the_ambassador_profile(): void
    {
        $ambassador = User::factory()->create([
            'role' => UserRole::Ambassador,
            'is_ambassador_verified' => true,
            'ambassador_training_date' => '2026-10-01',
        ]);

        $this->withToken($this->tokenFor($ambassador))
            ->getJson('/api/v1/me/space')
            ->assertOk()
            ->assertJsonPath('user.role', 'ambassador')
            ->assertJsonPath('user.role_profile.type', 'ambassador')
            ->assertJsonPath('user.role_profile.is_verified', true);
    }

    public function test_space_returns_the_professional_profile(): void
    {
        $professional = User::factory()->create(['role' => UserRole::Professional]);

        $this->withToken($this->tokenFor($professional))
            ->getJson('/api/v1/me/space')
            ->assertOk()
            ->assertJsonPath('user.role', 'professional')
            ->assertJsonPath('user.role_profile.type', 'professional')
            ->assertJsonPath('user.role_profile.is_verified', false);
    }

    public function test_space_is_an_alias_of_auth_me(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);

        $this->withToken($this->tokenFor($student));

        $space = $this->getJson('/api/v1/me/space')->assertOk()->json('user');
        $me = $this->getJson('/api/auth/me')->assertOk()->json('user');

        $this->assertSame($space, $me);
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('me-space-test', ['full-access'])->plainTextToken;
    }

    private function assertNoCareData(string $content): void
    {
        foreach (['appointments', 'urgent_alerts', 'alerts', 'conversations', 'wellbeing', 'mental_health_score'] as $careKey) {
            $this->assertStringNotContainsString($careKey, $content);
        }
    }
}
