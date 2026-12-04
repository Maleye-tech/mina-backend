<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MentalHealthAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Appointments\Models\UrgentAlert;
use Modules\Appointments\Notifications\UrgentAlertCreatedNotification;
use Modules\Auth\Enums\UserRole;
use Modules\Chat\Events\MessageSent;
use Modules\Chat\Http\Requests\StoreMessageRequest;
use Modules\Chat\Http\Resources\MessageResource;
use Modules\Chat\Models\ChatReport;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Models\Message;
use Modules\Chat\Services\CrisisDetectorService;

class MessageController extends Controller
{
    private const DEFAULT_PER_PAGE = 20;

    private const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly CrisisDetectorService $crisisDetector,
        private readonly MentalHealthAuditLogger $auditLogger,
    ) {}

    /**
     * Messages paginés (plus récents en premier).
     *
     * La consultation marque les messages reçus comme lus afin de mettre à
     * jour le compteur de non-lus de la conversation.
     */
    public function index(Request $request, Conversation $conversation): AnonymousResourceCollection
    {
        Gate::authorize('view', $conversation);

        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ], [
            'per_page.integer' => 'Le nombre d’éléments par page doit être un entier.',
            'per_page.min' => 'Le nombre d’éléments par page doit être au moins 1.',
            'per_page.max' => 'Le nombre d’éléments par page ne peut pas dépasser '.self::MAX_PER_PAGE.'.',
        ]);

        $user = $request->user();

        $conversation->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $this->auditMessageAccess($request, $conversation, 'view_messages');

        $messages = $conversation->messages()
            ->with('sender')
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', self::DEFAULT_PER_PAGE), self::MAX_PER_PAGE));

        return MessageResource::collection($messages);
    }

    /**
     * Envoi d'un message dans la conversation.
     */
    public function store(StoreMessageRequest $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('send', $conversation);

        $body = $request->string('body')->toString();
        $crisisAnalysis = $this->crisisDetector->analyze($body);

        $alert = null;
        $message = DB::transaction(function () use ($request, $conversation, $body, $crisisAnalysis, &$alert) {
            $lockedConversation = Conversation::query()
                ->with(['participantOne', 'participantTwo'])
                ->whereKey($conversation->id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::authorize('send', $lockedConversation);

            $message = $lockedConversation->messages()->create([
                'sender_id' => $request->user()->id,
                'body' => $body,
                'is_crisis' => $crisisAnalysis['is_crisis'],
                'crisis_keywords' => $crisisAnalysis['keywords'],
            ]);

            $conversationData = ['last_message_at' => $message->created_at];

            if ($crisisAnalysis['is_crisis']) {
                $conversationData['crisis_flagged_at'] = now();

                $student = $lockedConversation->participant_one_id === $request->user()->id
                    ? $lockedConversation->participantOne
                    : $lockedConversation->participantTwo;

                if ($request->user()->hasRole(UserRole::Student) && $student?->hasRole(UserRole::Student)) {
                    $alert = UrgentAlert::query()->create([
                        'student_id' => $student->id,
                        'appointment_id' => $lockedConversation->appointment_id,
                        'message' => 'Alerte automatique : message potentiellement en crise détecté dans une conversation.',
                        'status' => 'open',
                    ]);
                }
            }

            $lockedConversation->update($conversationData);

            return $message;
        });

        // Broadcast to Reverb
        event(new MessageSent($message->load('sender')));

        if ($alert) {
            User::query()
                ->where('role', UserRole::Professional->value)
                ->where('is_active', true)
                ->whereHas('professionalCareProfile', fn ($profile) => $profile->verified())
                ->each(fn (User $professional) => $professional->notify(new UrgentAlertCreatedNotification($alert)));
        }

        $response = [
            'message' => 'Message envoyé.',
            'data' => MessageResource::make($message->load('sender')),
        ];

        if ($crisisAnalysis['is_crisis']) {
            $response['crisis_alert'] = [
                'message' => 'Si vous traversez un moment difficile, vous n\'êtes pas seul. Des professionnels et des numéros d\'urgence gratuits sont à votre disposition 24h/24.',
                'contacts' => $crisisAnalysis['emergency_contacts'],
            ];
        }

        return response()->json($response, 201);
    }

    /**
     * Suppression d'un message (Droit à l'effacement).
     */
    public function destroy(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        Gate::authorize('view', $conversation);

        if ($message->conversation_id !== $conversation->id) {
            abort(404, 'Ce message est introuvable.');
        }

        if ($message->sender_id !== $request->user()->id && ! $request->user()->hasRole(UserRole::Admin)) {
            abort(403, 'Vous ne pouvez supprimer que vos propres messages.');
        }

        $message->delete();

        return response()->json([
            'message' => 'Message supprimé.',
        ]);
    }

    /**
     * Signalement d'un message pour modération.
     */
    public function report(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        Gate::authorize('view', $conversation);

        if ($message->conversation_id !== $conversation->id) {
            abort(404, 'Ce message est introuvable.');
        }

        $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $report = ChatReport::create([
            'reporter_id' => $request->user()->id,
            'message_id' => $message->id,
            'conversation_id' => $conversation->id,
            'reason' => $request->string('reason')->toString(),
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Signalement enregistré. Notre équipe de modération va examiner ce message.',
            'report_id' => $report->id,
        ], 201);
    }

    private function auditMessageAccess(Request $request, Conversation $conversation, string $action): void
    {
        $viewer = $request->user();
        $other = $conversation->otherParticipant($viewer);

        if (! $other->hasRole(UserRole::Student)) {
            return;
        }

        $this->auditLogger->logAccess($viewer, $other, 'chat_conversation', $conversation->id, $action, $request);
    }
}
