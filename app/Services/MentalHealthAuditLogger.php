<?php

namespace App\Services;

use App\Models\MentalHealthAuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Auth\Enums\UserRole;

class MentalHealthAuditLogger
{
    public function logAccess(?User $accessor, ?User $student, string $resourceType, int|string|null $resourceId, string $action, ?Request $request = null): void
    {
        if (! $accessor || ! $student || $resourceId === null) {
            return;
        }

        if ($accessor->id === $student->id) {
            return;
        }

        if (! $accessor->hasRole(UserRole::Ambassador, UserRole::Professional, UserRole::Admin)) {
            return;
        }

        MentalHealthAuditLog::log(
            $accessor,
            $student,
            $resourceType,
            (int) $resourceId,
            $action,
            $request?->ip(),
            $request?->userAgent(),
        );
    }
}
