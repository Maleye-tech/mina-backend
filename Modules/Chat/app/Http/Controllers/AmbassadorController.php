<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Auth\Enums\UserRole;
use Modules\Chat\Http\Resources\AmbassadorResource;

class AmbassadorController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ], [
            'per_page.integer' => 'Le nombre d’éléments par page doit être un entier.',
            'per_page.min' => 'Le nombre d’éléments par page doit être au moins 1.',
            'per_page.max' => 'Le nombre d’éléments par page ne peut pas dépasser 50.',
        ]);

        $ambassadors = User::query()
            ->where('role', UserRole::Ambassador->value)
            ->where('is_active', true)
            ->where('is_ambassador_verified', true)
            ->where('is_available_for_chat', true)
            ->orderBy('pseudonym')
            ->paginate(min($request->integer('per_page', 20), 50));

        return AmbassadorResource::collection($ambassadors);
    }
}
