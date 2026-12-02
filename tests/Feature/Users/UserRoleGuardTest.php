<?php

namespace Tests\Feature\Users;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Enums\UserRole;
use Tests\TestCase;

class UserRoleGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_student_cannot_be_updated_to_a_professional_role(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);

        try {
            $student->update(['role' => UserRole::Professional]);
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['Un compte étudiant ne peut pas être converti en compte professionnel.'],
                $exception->errors()['role'],
            );
            $this->assertSame(UserRole::Student, $student->fresh()->role);

            return;
        }

        $this->fail('Une ValidationException aurait dû être levée lors du passage de student à professional.');
    }
}
