<?php

namespace Modules\Coach\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BakeliAiService
{
    private const DEFAULT_SYSTEM_PROMPT = "Tu es Mina AI Coach, un assistant pédagogique bienveillant destiné aux étudiants en médecine et sciences de la santé d'Afrique francophone. Tu aides à comprendre les cours, structurer les révisions et analyser les méthodes d'apprentissage sans jamais poser de diagnostic médical.";

    public function isConfigured(): bool
    {
        return trim((string) config('coach.bakeli.url', '')) !== ''
            && trim((string) config('coach.bakeli.api_key', '')) !== '';
    }

    public function model(): string
    {
        return (string) config('coach.bakeli.model', 'openai/gpt-oss-20b');
    }

    /**
     * Envoie un message de conversation vers Bakeli AI (POST /v1/chat).
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{reply: string, model: string, latency_ms: int}
     */
    public function chat(string $message, array $history = [], ?string $systemPrompt = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Le fournisseur Bakeli AI n’est pas encore configuré (BAKELI_AI_API_KEY manquante).');
        }

        $baseUrl = (string) config('coach.bakeli.url');
        $apiKey = (string) config('coach.bakeli.api_key');
        $model = $this->model();
        $timeout = max(5, (int) config('coach.bakeli.timeout', 30));

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt ?: self::DEFAULT_SYSTEM_PROMPT],
        ];

        foreach ($history as $item) {
            if (isset($item['role'], $item['content']) && in_array($item['role'], ['user', 'assistant'], true)) {
                $messages[] = [
                    'role' => $item['role'],
                    'content' => (string) $item['content'],
                ];
            }
        }

        $messages[] = ['role' => 'user', 'content' => $message];

        $startedAt = hrtime(true);

        try {
            $response = Http::baseUrl($baseUrl)
                ->withToken($apiKey)
                ->withOptions(['verify' => false])
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->post('/v1/chat', [
                    'model' => $model,
                    'messages' => $messages,
                ])
                ->throw();
        } catch (ConnectionException $e) {
            throw new RuntimeException('Impossible de joindre Bakeli AI dans le délai imparti.', previous: $e);
        } catch (RequestException $e) {
            $status = $e->response?->status();
            throw new RuntimeException(
                "Erreur Bakeli AI (HTTP {$status}). Vérifiez la configuration et le format de l'endpoint /v1/chat.",
                previous: $e
            );
        }

        $latencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
        $data = $response->json();

        $reply = $this->extractReply($data);

        if ($reply === null) {
            throw new RuntimeException('Réponse Bakeli AI reçue dans un format inattendu.');
        }

        return [
            'reply' => $reply,
            'model' => (string) ($data['model'] ?? $model),
            'latency_ms' => $latencyMs,
        ];
    }

    private function extractReply(mixed $data): ?string
    {
        if (! is_array($data)) {
            return null;
        }

        $candidates = [
            $data['choices'][0]['message']['content'] ?? null,
            $data['message']['content'] ?? null,
            $data['reply'] ?? null,
            $data['response'] ?? null,
            $data['content'] ?? null,
            $data['text'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }
}
