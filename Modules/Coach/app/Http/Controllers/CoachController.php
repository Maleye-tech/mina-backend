<?php

namespace Modules\Coach\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Coach\Models\CoachSession;
use Modules\Coach\Models\CoachMessage;
use Modules\Coach\Services\BakeliAiService;
use Modules\Progress\Services\ProgressService;
use RuntimeException;

class CoachController extends Controller
{
    public function __construct(
        private readonly BakeliAiService $bakeliAi,
        private readonly ProgressService $progressService
    ) {}

    /**
     * Liste des profils Coach IA disponibles.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => [$this->defaultCoach()],
        ]);
    }

    /**
     * Détail d'un profil Coach IA.
     */
    public function show(string $id): JsonResponse
    {
        if ((int) $id !== 1) {
            abort(404, 'Coach introuvable.');
        }

        return response()->json([
            'data' => $this->defaultCoach(),
        ]);
    }

    /**
     * Statut de disponibilité du service Bakeli AI (sans exposer de secret).
     */
    public function status(): JsonResponse
    {
        return response()->json([
            'configured' => $this->bakeliAi->isConfigured(),
            'provider' => 'bakeli_ai',
            'model' => $this->bakeliAi->model(),
        ]);
    }

    /**
     * Liste les sessions de coach de l'étudiant connecté.
     */
    public function listSessions(Request $request): JsonResponse
    {
        $sessions = CoachSession::query()
            ->where('user_id', $request->user()->id)
            ->with('messages')
            ->latest('last_message_at')
            ->get();

        return response()->json([
            'data' => $sessions,
        ]);
    }

    /**
     * Crée une nouvelle session de coach.
     */
    public function storeSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
        ]);

        $session = CoachSession::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'] ?? 'Session avec Mina AI Coach',
            'last_message_at' => now(),
        ]);

        return response()->json([
            'data' => $session->load('messages'),
        ], 201);
    }

    /**
     * Liste les messages d'une session de coach.
     */
    public function listMessages(Request $request, CoachSession $session): JsonResponse
    {
        if ($session->user_id !== $request->user()->id) {
            abort(403, 'Accès non autorisé à cette session.');
        }

        return response()->json([
            'data' => $session->messages()->oldest()->get(),
        ]);
    }

    /**
     * Envoie un message dans une session de coach (avec persistance DB et contexte pédagogique dynamique).
     */
    public function storeMessage(Request $request, CoachSession $session): JsonResponse
    {
        if ($session->user_id !== $request->user()->id) {
            abort(403, 'Accès non autorisé à cette session.');
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
        ]);

        if (! $this->bakeliAi->isConfigured()) {
            return response()->json([
                'code' => 'ai_not_configured',
                'message' => 'Le Coach IA n’est pas encore activé sur ce serveur (clé Bakeli AI manquante).',
            ], 503);
        }

        // 1. Enregistrer le message de l'utilisateur
        $userMsg = CoachMessage::create([
            'coach_session_id' => $session->id,
            'role' => 'user',
            'body' => $validated['message'],
        ]);

        $session->update(['last_message_at' => now()]);

        // Si le titre de la session est par défaut, le renommer avec le premier message
        if ($session->title === 'Session avec Mina AI Coach' || empty($session->title)) {
            $session->update(['title' => mb_strimwidth($validated['message'], 0, 45, '...')]);
        }

        // 2. Construire l'historique des messages précédents pour le contexte IA
        $history = $session->messages()
            ->where('id', '!=', $userMsg->id)
            ->oldest()
            ->take(15)
            ->get()
            ->map(fn ($m) => ['role' => $m->role, 'content' => $m->body])
            ->toArray();

        // 3. Générer le contexte pédagogique dynamique de l'étudiant
        $user = $request->user();
        $progressData = $this->progressService->dashboard($user);
        
        $contextPrompt = sprintf(
            "Tu es Mina AI Coach, tuteur pédagogique pour étudiants en médecine et sciences de la santé d'Afrique francophone.\n" .
            "Profil de l'étudiant : Nom: %s, Niveau: %s, Filière: %s.\n" .
            "Statistiques d'apprentissage : %d sessions QCM, taux de réussite moyen : %s%%.\n" .
            "Points faibles identifiés (à retravailler en priorité) : %s.\n" .
            "Aide l'étudiant à comprendre ses cours, structurer ses révisions et progresser sans jamais donner de diagnostic médical.",
            $user->name,
            $user->level_name ?? $user->level_id ?? 'Non spécifié',
            $user->specialty ?? 'Médecine générale',
            $progressData['sessions_count'] ?? 0,
            $progressData['success_rate'] !== null ? $progressData['success_rate'] : 'N/A',
            collect($progressData['weak_points'] ?? [])->map(fn($wp) => ($wp['question']['text'] ?? $wp['topic'] ?? 'Sujet sensible'))->implode('; ') ?: 'Aucun point faible majeur détecté pour l\'instant.'
        );

        try {
            $result = $this->bakeliAi->chat(
                $validated['message'],
                $history,
                $contextPrompt
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'ai_provider_error',
                'message' => $e->getMessage(),
            ], 502);
        }

        // 4. Enregistrer la réponse de l'assistant
        $assistantMsg = CoachMessage::create([
            'coach_session_id' => $session->id,
            'role' => 'assistant',
            'body' => $result['reply'],
        ]);

        return response()->json([
            'data' => [
                'user_message' => $userMsg,
                'assistant_message' => $assistantMsg,
                'reply' => $result['reply'],
                'model' => $result['model'],
                'latency_ms' => $result['latency_ms'],
            ],
        ], 201);
    }

    /**
     * Envoi direct d'un message au Coach IA (compatibilité).
     */
    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'history' => ['sometimes', 'array', 'max:20'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
        ]);

        if (! $this->bakeliAi->isConfigured()) {
            return response()->json([
                'code' => 'ai_not_configured',
                'message' => 'Le Coach IA n’est pas encore activé sur ce serveur (clé Bakeli AI manquante).',
            ], 503);
        }

        $user = $request->user();
        $progressData = $this->progressService->dashboard($user);
        
        $contextPrompt = sprintf(
            "Tu es Mina AI Coach, tuteur pédagogique pour étudiants en médecine et sciences de la santé d'Afrique francophone.\n" .
            "Profil de l'étudiant : Nom: %s, Niveau: %s.\n" .
            "Taux de réussite global : %s%%.\n" .
            "Aide l'étudiant à comprendre ses cours et réviser sans jamais donner de diagnostic médical.",
            $user->name,
            $user->level_name ?? 'Non spécifié',
            $progressData['success_rate'] !== null ? $progressData['success_rate'] : 'N/A'
        );

        try {
            $result = $this->bakeliAi->chat(
                $validated['message'],
                $validated['history'] ?? [],
                $contextPrompt
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'ai_provider_error',
                'message' => $e->getMessage(),
            ], 502);
        }

        return response()->json([
            'data' => [
                'reply' => $result['reply'],
                'model' => $result['model'],
                'latency_ms' => $result['latency_ms'],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultCoach(): array
    {
        return [
            'id' => 1,
            'name' => 'Mina AI Coach',
            'role' => 'Tuteur pédagogique IA',
            'specialty' => 'Médecine & Sciences de la santé',
            'bio' => 'Accompagnement méthodologique, explications de cours et préparation aux QCM.',
            'is_ai' => true,
            'topics' => ['Méthodologie', 'Physiopathologie', 'Pharmacologie', 'Cas cliniques'],
        ];
    }
}
