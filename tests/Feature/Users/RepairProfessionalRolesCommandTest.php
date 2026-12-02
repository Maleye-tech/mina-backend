<?php

namespace Tests\Feature\Users;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Appointments\Enums\ProfessionalSpecialty;
use Modules\Appointments\Models\ProfessionalProfile;
use Modules\Auth\Enums\UserRole;
use Tests\TestCase;

class RepairProfessionalRolesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_reports_orphan_professionals_without_changing_roles(): void
    {
        $orphan = User::factory()->create(['role' => UserRole::Professional]);

        $this->artisan('mina:repair-professional-roles')
            ->expectsOutputToContain('1 compte(s) seraient repassés en étudiant')
            ->assertSuccessful();

        $this->assertSame(UserRole::Professional, $orphan->fresh()->role);
    }

    public function test_apply_reverts_only_professionals_without_any_profile(): void
    {
        $orphan = User::factory()->create(['role' => UserRole::Professional]);

        $legitimate = User::factory()->create(['role' => UserRole::Professional]);
        ProfessionalProfile::create([
            'user_id' => $legitimate->id,
            'display_name' => 'Dr. Légitime',
            'specialty' => ProfessionalSpecialty::Psychologue,
            'languages' => ['Français'],
        ]);

        $this->artisan('mina:repair-professional-roles', ['--apply' => true])
            ->expectsOutput('1 compte(s) ont été repassés en étudiant.')
            ->assertSuccessful();

        $this->assertSame(UserRole::Student, $orphan->fresh()->role);
        $this->assertSame(UserRole::Professional, $legitimate->fresh()->role);
    }
}
