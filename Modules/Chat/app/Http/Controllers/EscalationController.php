<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MentalHealthAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Auth\Enums\UserRole;
use Modules\Chat\Http\Resources\ConversationResource;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Notifications\EscalationAcceptedNotification;
use Modules\Chat\Notifications\EscalationProposedNotification;

class EscalationController extends Controller
{
    public function propose(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('proposeEscalation', $conversation);

        $data = $request->validate([
            'professional_id' => ['required', 'integer', Rule::exists('users', 'id')],
        ], [
            'professional_id.required' => 'Veuillez choisir un professionnel à qui confier ce relais.',
            'professional_id.integer' => 'Le professionnel choisi n’est pas valide.',
            'professional_id.exists' => 'Le professionnel choisi est introuvable.',
        ]);

        $professional = User::query()
            ->whereKey($data['professional_id'])
            ->where('role', UserRole::Professional->value)
            ->where('is_active', true)
            ->whereHas('professionalCareProfile', fn ($profile) => $profile->verified())
            ->first();

        if (! $professional) {
            return response()->json([
                'message' => 'Ce professionnel n’est pas disponible pour un relais pour le moment.',
            ], 422);
        }

        if ($professional->id === $request->user()->id || $professional->id === $conversation->otherParticipant($request->user())->id) {
            return response()->json([
                'message' => 'Veuillez choisir un professionnel différent des participants de la conversation.',
            ], 422);
        }

        $conversation = DB::transaction(function () use ($conversation, $professional): Conversation {
            $locked = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            Gate::authorize('proposeEscalation', $locked);

            $locked->update([
                'status' => 'escalation_proposed',
                'escalation_professional_id' => $professional->id,
                'escalation_proposed_at' => now(),
            ]);

            return $locked;
        });

        $professional->notify(new EscalationProposedNotification($conversation));

        return response()->json([
            'message' => 'Proposition de relais professionnel envoyée à l’étudiant. Aucun accès aux échanges n’est ouvert avant son accord.',
            'data' => ConversationResource::make($conversation->fresh(['participantOne', 'participantTwo', 'escalationProfessional'])),
        ]);
    }

    public function accept(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('acceptEscalation', $conversation);

        $viewer = $request->user();
        $auditLogger = app(MentalHealthAuditLogger::class);

        $result = DB::transaction(function () use ($conversation, $viewer): array {
            $original = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            Gate::authorize('acceptEscalation', $original);

            $professional = User::query()->whereKey($original->escalation_professional_id)->firstOrFail();

            $original->update(['status' => 'escaladee', 'escalated_at' => now()]);

            $newConversation = Conversation::query()->create([
                'participant_one_id' => min($viewer->id, $professional->id),
                'participant_two_id' => max($viewer->id, $professional->id),
                'appointment_id' => null,
                'is_with_ambassador' => false,
                'escalated_from_conversation_id' => $original->id,
                'escalated_at' => now(),
                'status' => 'active',
            ]);

            return [$original, $newConversation, $professional];
        });

        [$original, $newConversation, $professional] = $result;

        $auditLogger->logAccess($professional, $viewer, 'chat_conversation', $newConversation->id, 'escalation_consent', $request);

        $professional->notify(new EscalationAcceptedNotification($original, $newConversation));

        return response()->json([
            'message' => 'Vous avez accepté le relais professionnel. Une nouvelle discussion sécurisée avec le professionnel est ouverte.',
            'data' => [
                'original' => ConversationResource::make($original->fresh()),
                'conversation' => ConversationResource::make($newConversation->fresh(['participantOne', 'participantTwo'])),
            ],
        ], 201);
    }
}
