<?php

namespace Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Auth\Enums\UserRole;
use Modules\Chat\Models\Conversation;
use Tests\TestCase;

class AmbassadorOrientationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_list_active_verified_ambassadors(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $ambassador = User::factory()->create([
            'role' => UserRole::Ambassador,
            'pseudonym' => 'Amba-Fatou',
            'is_ambassador_verified' => true,
            'ambassador_training_date' => '2026-10-01',
            'university' => 'Université de Yaoundé I',
        ]);
        User::factory()->create([
            'role' => UserRole::Ambassador,
            'is_ambassador_verified' => false,
        ]);
        User::factory()->create(['role' => UserRole::Professional]);

        $this->withToken($this->tokenFor($student))
            ->getJson('/api/v1/care/ambassadors')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ambassador->id)
            ->assertJsonPath('data.0.pseudonym', 'Amba-Fatou')
            ->assertJsonPath('data.0.role', UserRole::Ambassador->value)
            ->assertJsonPath('data.0.is_verified', true)
            ->assertJsonPath('data.0.university', 'Université de Yaoundé I');
    }

    public function test_only_students_can_list_ambassadors(): void
    {
        $professional = User::factory()->create(['role' => UserRole::Professional]);

        $this->withToken($this->tokenFor($professional))
            ->getJson('/api/v1/care/ambassadors')
            ->assertForbidden();
    }

    public function test_student_can_request_an_ambassador_through_the_care_alias(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $ambassador = User::factory()->create([
            'role' => UserRole::Ambassador,
            'pseudonym' => 'Amba-Fatou',
            'is_ambassador_verified' => true,
        ]);

        $this->withToken($this->tokenFor($student))
            ->postJson('/api/v1/care/ambassadors/request')
            ->assertOk()
            ->assertJsonPath('data.is_with_ambassador', true)
            ->assertJsonPath('data.participant.pseudonym', $ambassador->pseudonym);
    }

    public function test_orientation_ignores_unverified_ambassadors(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        User::factory()->create([
            'role' => UserRole::Ambassador,
            'is_ambassador_verified' => false,
            'is_active' => true,
        ]);

        $this->withToken($this->tokenFor($student))
            ->postJson('/api/v1/care/ambassadors/request')
            ->assertNotFound();
    }

    public function test_ambassador_only_sees_the_student_pseudonym(): void
    {
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'name' => 'Aminata Jeanne Diop',
            'email' => 'aminata.secret@universite.sn',
            'pseudonym' => 'ColombeSereine',
            'university' => 'Université secrète de Dakar',
        ]);
        $ambassador = User::factory()->create([
            'role' => UserRole::Ambassador,
            'pseudonym' => 'Amba-Fatou',
            'is_ambassador_verified' => true,
        ]);

        Conversation::factory()->between([$student->id, $ambassador->id])->create();

        $response = $this->withToken($this->tokenFor($ambassador))
            ->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.participant.pseudonym', 'ColombeSereine')
            ->assertJsonPath('data.0.participant.name', 'ColombeSereine');

        $content = $response->getContent();
        $this->assertStringStartsWith('anon_', $response->json('data.0.participant.id'));
        foreach (['Aminata', 'Jeanne', 'Diop', 'aminata.secret@universite.sn', 'universite.sn', 'Université secrète de Dakar'] as $secret) {
            $this->assertStringNotContainsString($secret, $content);
        }
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('ambassador-test', ['full-access'])->plainTextToken;
    }
}
