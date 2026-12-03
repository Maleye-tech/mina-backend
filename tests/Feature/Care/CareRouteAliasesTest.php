<?php

namespace Tests\Feature\Care;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Appointments\Enums\ProfessionalSpecialty;
use Modules\Appointments\Enums\SlotMode;
use Modules\Appointments\Models\AvailabilitySlot;
use Modules\Appointments\Models\ProfessionalProfile;
use Modules\Auth\Enums\UserRole;
use Tests\TestCase;

class CareRouteAliasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_care_alias_lists_verified_professionals(): void
    {
        $student = $this->student();
        $professional = $this->verifiedProfessional();

        $this->withToken($this->tokenFor($student))
            ->getJson('/api/v1/care/professionals')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $professional->id);
    }

    public function test_care_alias_lists_available_slots(): void
    {
        $student = $this->student();
        $professional = $this->verifiedProfessional();
        $slot = $this->slot($professional);

        $this->withToken($this->tokenFor($student))
            ->getJson("/api/v1/care/professionals/{$professional->id}/slots")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $slot->id);
    }

    public function test_care_alias_books_and_cancels_an_appointment(): void
    {
        $student = $this->student();
        $professional = $this->verifiedProfessional();
        $slot = $this->slot($professional);

        $this->withToken($this->tokenFor($student));

        $response = $this->postJson('/api/v1/care/appointments', [
            'availability_slot_id' => $slot->id,
            'reason' => 'Stress avant les examens',
        ])->assertCreated()
            ->assertJsonPath('appointment.status', 'requested')
            ->assertJsonPath('appointment.professional.id', $professional->id);

        $appointmentId = $response->json('appointment.id');

        $this->getJson('/api/v1/care/appointments')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/care/appointments/{$appointmentId}/cancel")
            ->assertOk()
            ->assertJsonPath('appointment.status', 'cancelled');
    }

    public function test_care_alias_creates_an_urgent_alert(): void
    {
        $student = $this->student();

        $this->withToken($this->tokenFor($student))
            ->postJson('/api/v1/care/alerts', ['message' => 'Je me sens en danger.'])
            ->assertCreated()
            ->assertJsonPath('alert.status', 'open');
    }

    private function student(): User
    {
        return User::factory()->create([
            'role' => UserRole::Student,
            'pseudonym' => 'EtudiantTest',
        ]);
    }

    private function verifiedProfessional(): User
    {
        $user = User::factory()->create(['role' => UserRole::Professional]);

        ProfessionalProfile::create([
            'user_id' => $user->id,
            'display_name' => 'Dr. Test',
            'specialty' => ProfessionalSpecialty::Psychologue,
            'languages' => ['Français'],
            'is_verified' => true,
            'charter_accepted_at' => now(),
        ]);

        return $user;
    }

    private function slot(User $professional): AvailabilitySlot
    {
        $startsAt = now()->addDays(2)->setTime(10, 0);

        return AvailabilitySlot::create([
            'professional_id' => $professional->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(45),
            'mode' => SlotMode::Visio,
            'is_booked' => false,
        ]);
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('care-alias-test', ['full-access'])->plainTextToken;
    }
}
