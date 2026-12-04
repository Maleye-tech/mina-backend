<?php

namespace Tests\Feature\Chat;

use App\Models\MentalHealthAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Appointments\Enums\AlertStatus;
use Modules\Appointments\Models\UrgentAlert;
use Modules\Auth\Enums\UserRole;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Notifications\EscalationAcceptedNotification;
use Modules\Chat\Notifications\EscalationProposedNotification;
use Tests\Feature\Chat\Concerns\InteractsWithChat;
use Tests\TestCase;

class EscalationFlowTest extends TestCase
{
    use InteractsWithChat;
    use RefreshDatabase;

    public function test_ambassador_proposes_a_professional_relay_without_opening_access(): void
    {
        Notification::fake();

        $student = $this->userWithRole(UserRole::Student, ['pseudonym' => 'ColombeSereine']);
        $ambassador = $this->userWithRole(UserRole::Ambassador, [
            'is_ambassador_verified' => true,
            'is_available_for_chat' => true,
        ]);
        $professional = $this->verifiedProfessional();

        $conversation = Conversation::factory()
            ->between([$student->id, $ambassador->id])
            ->create(['is_with_ambassador' => true, 'status' => 'active']);

        $this->withToken($this->tokenFor($ambassador))
            ->postJson("/api/v1/conversations/{$conversation->id}/escalation", [
                'professional_id' => $professional->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'escalation_proposed')
            ->assertJsonPath('data.escalation.professional_id', $professional->id)
            ->assertJsonPath('data.escalation.requires_student_consent', true);

        $this->assertDatabaseHas('chat_conversations', [
            'id' => $conversation->id,
            'status' => 'escalation_proposed',
            'escalation_professional_id' => $professional->id,
        ]);

        $this->assertDatabaseCount('chat_conversations', 1);
        Notification::assertSentTo($professional, EscalationProposedNotification::class);
    }

    public function test_student_acceptance_opens_a_new_conversation_and_closes_the_ambassador_one(): void
    {
        Notification::fake();

        $student = $this->userWithRole(UserRole::Student);
        $ambassador = $this->userWithRole(UserRole::Ambassador, [
            'is_ambassador_verified' => true,
        ]);
        $professional = $this->verifiedProfessional();

        $original = Conversation::factory()
            ->between([$student->id, $ambassador->id])
            ->create([
                'is_with_ambassador' => true,
                'status' => 'escalation_proposed',
                'escalation_professional_id' => $professional->id,
                'escalation_proposed_at' => now(),
            ]);

        $response = $this->withToken($this->tokenFor($student))
            ->postJson("/api/v1/conversations/{$original->id}/escalation/accept")
            ->assertCreated()
            ->assertJsonPath('data.original.status', 'escaladee')
            ->assertJsonPath('data.conversation.status', 'active')
            ->assertJsonPath('data.conversation.escalation.from_conversation_id', $original->id);

        $newConversationId = $response->json('data.conversation.id');

        $this->assertDatabaseHas('chat_conversations', [
            'id' => $newConversationId,
            'participant_one_id' => min($student->id, $professional->id),
            'participant_two_id' => max($student->id, $professional->id),
            'escalated_from_conversation_id' => $original->id,
            'status' => 'active',
        ]);

        $this->assertNotNull($original->fresh()->escalated_at);
        $this->assertDatabaseHas('mental_health_audit_logs', [
            'accessor_id' => $professional->id,
            'student_id' => $student->id,
            'resource_type' => 'chat_conversation',
            'resource_id' => $newConversationId,
            'action' => 'escalation_consent',
        ]);

        Notification::assertSentTo($professional, EscalationAcceptedNotification::class);
    }

    public function test_professional_can_access_the_conversation_after_student_consent(): void
    {
        $student = $this->userWithRole(UserRole::Student);
        $ambassador = $this->userWithRole(UserRole::Ambassador, [
            'is_ambassador_verified' => true,
        ]);
        $professional = $this->verifiedProfessional();

        $original = Conversation::factory()
            ->between([$student->id, $ambassador->id])
            ->create([
                'is_with_ambassador' => true,
                'status' => 'escalation_proposed',
                'escalation_professional_id' => $professional->id,
                'escalation_proposed_at' => now(),
            ]);

        $escalated = Conversation::factory()
            ->between([$student->id, $professional->id])
            ->create([
                'status' => 'active',
                'escalated_from_conversation_id' => $original->id,
                'escalated_at' => now(),
            ]);

        $this->withToken($this->tokenFor($professional))
            ->getJson("/api/v1/conversations/{$escalated->id}")
            ->assertOk()
            ->assertJsonPath('data.participant.role', UserRole::Student->value);

        $this->withToken($this->tokenFor($professional))
            ->postJson("/api/v1/conversations/{$escalated->id}/messages", [
                'body' => 'Bonjour, je prends le relais.',
            ])
            ->assertCreated();
    }

    public function test_student_cannot_accept_without_a_pending_proposal(): void
    {
        $student = $this->userWithRole(UserRole::Student);
        $ambassador = $this->userWithRole(UserRole::Ambassador, [
            'is_ambassador_verified' => true,
        ]);

        $conversation = Conversation::factory()
            ->between([$student->id, $ambassador->id])
            ->create(['is_with_ambassador' => true, 'status' => 'active']);

        $this->withToken($this->tokenFor($student))
            ->postJson("/api/v1/conversations/{$conversation->id}/escalation/accept")
            ->assertForbidden();
    }

    public function test_only_ambassadors_can_propose_an_escalation(): void
    {
        $student = $this->userWithRole(UserRole::Student);
        $professional = $this->verifiedProfessional();

        $conversation = Conversation::factory()
            ->between([$student->id, $professional->id])
            ->create(['status' => 'active']);

        $this->withToken($this->tokenFor($professional))
            ->postJson("/api/v1/conversations/{$conversation->id}/escalation", [
                'professional_id' => $professional->id,
            ])
            ->assertForbidden();
    }

    public function test_unavailable_ambassadors_are_not_suggested_or_contacted(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $unavailable = User::factory()->create([
            'role' => UserRole::Ambassador,
            'is_ambassador_verified' => true,
            'is_available_for_chat' => false,
        ]);

        $this->withToken($this->tokenFor($student))
            ->getJson('/api/v1/care/ambassadors')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($this->tokenFor($student))
            ->postJson('/api/v1/care/ambassadors/request')
            ->assertNotFound();
    }

    public function test_crisis_message_creates_an_urgent_alert_without_content(): void
    {
        Notification::fake();

        $student = $this->userWithRole(UserRole::Student);
        $ambassador = $this->userWithRole(UserRole::Ambassador, [
            'is_ambassador_verified' => true,
        ]);

        $conversation = Conversation::factory()
            ->between([$student->id, $ambassador->id])
            ->create(['is_with_ambassador' => true, 'status' => 'active']);

        $this->withToken($this->tokenFor($student))
            ->postJson("/api/v1/conversations/{$conversation->id}/messages", [
                'body' => 'Je pense au suicide et je n’en peux plus.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_crisis', true);

        $alert = UrgentAlert::query()->firstOrFail();

        $this->assertSame($student->id, $alert->student_id);
        $this->assertSame(AlertStatus::Open, $alert->status);
        $this->assertStringNotContainsString('suicide', (string) $alert->message);

        $this->app['auth']->forgetGuards();

        $this->withToken($this->tokenFor($ambassador))
            ->getJson("/api/v1/conversations/{$conversation->id}/messages")
            ->assertOk();

        $this->assertSame(1, MentalHealthAuditLog::query()->where('accessor_id', $ambassador->id)->count());
    }
}
