<?php

namespace Modules\Chat\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class AmbassadorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pseudonym' => $this->pseudonym ?: 'Ambassadeur '.$this->id,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'is_verified' => (bool) $this->is_ambassador_verified,
            'is_available' => (bool) $this->is_available_for_chat,
            'training_date' => $this->ambassador_training_date?->toDateString(),
            'university' => $this->university,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
