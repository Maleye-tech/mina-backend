<?php

namespace Modules\Chat\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Appointments\Http\Resources\AnonymousStudentResource;
use Modules\Auth\Enums\UserRole;
use Modules\Chat\Models\Conversation;

/**
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $participant = $this->participant_one_id === $user?->id
            ? $this->participantTwo
            : $this->participantOne;
        $viewerIsCaregiver = $user?->hasRole(UserRole::Professional, UserRole::Ambassador) ?? false;
        $anonymousStudent = $viewerIsCaregiver
            && $participant->hasRole(UserRole::Student)
            ? AnonymousStudentResource::make($participant)->resolve()
            : null;

        return [
            'id' => $this->id,
            'participant' => [
                'id' => $anonymousStudent['id'] ?? $participant->id,
                'name' => $anonymousStudent['pseudonym'] ?? $participant->name,
                'pseudonym' => $anonymousStudent['pseudonym'] ?? $participant->pseudonym,
                'role' => $participant->role->value,
                'role_label' => $participant->role->getLabel(),
            ],
            'last_message' => MessageResource::make($this->whenLoaded('lastMessage')),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'is_with_ambassador' => (bool) $this->is_with_ambassador,
            'crisis_flagged_at' => $this->crisis_flagged_at?->toIso8601String(),
            'status' => $this->status,
            'escalation' => [
                'from_conversation_id' => $this->escalated_from_conversation_id,
                'to_conversation_id' => $this->relationLoaded('escalatedTo') ? $this->escalatedTo->first()?->id : null,
                'professional_id' => $this->escalation_professional_id,
                'professional_name' => $this->escalationProfessional?->name,
                'proposed_at' => $this->escalation_proposed_at?->toIso8601String(),
                'escalated_at' => $this->escalated_at?->toIso8601String(),
                'requires_student_consent' => $this->status === 'escalation_proposed',
            ],
            'unread_count' => (int) ($this->unread_count ?? $this->unreadCountFor($request->user())),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
