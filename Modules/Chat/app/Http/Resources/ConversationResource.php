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
            'unread_count' => (int) ($this->unread_count ?? $this->unreadCountFor($request->user())),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
