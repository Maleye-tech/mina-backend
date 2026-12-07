<?php

namespace Tests\Feature\Coach;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Auth\Enums\UserRole;
use Tests\TestCase;

class CoachApiTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsStudent(): User
    {
        $this->app['auth']->forgetGuards();

        $user = User::factory()->create(['role' => UserRole::Student]);
        $token = $user->createToken('coach-test', ['full-access']);
        $this->withToken($token->plainTextToken);

        return $user;
    }

    public function test_coaches_index_returns_json_list(): void
    {
        $this->actingAsStudent();

        $this->getJson('/api/v1/coaches')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Mina AI Coach')
            ->assertJsonPath('data.0.is_ai', true);
    }

    public function test_coach_status_reports_unconfigured_without_api_key(): void
    {
        $this->actingAsStudent();
        config(['coach.bakeli.api_key' => null]);

        $this->getJson('/api/v1/coach/status')
            ->assertOk()
            ->assertJsonPath('configured', false)
            ->assertJsonPath('provider', 'bakeli_ai');
    }

    public function test_coach_chat_returns_503_when_bakeli_ai_is_unconfigured(): void
    {
        $this->actingAsStudent();
        config(['coach.bakeli.api_key' => '']);

        $this->postJson('/api/v1/coach/chat', [
            'message' => 'Bonjour',
        ])
            ->assertStatus(503)
            ->assertJsonPath('code', 'ai_not_configured');
    }

    public function test_coach_chat_calls_bakeli_ai_and_returns_reply(): void
    {
        $this->actingAsStudent();
        config([
            'coach.bakeli.url' => 'https://ai.bakeli.tech',
            'coach.bakeli.api_key' => 'test-secret-key',
            'coach.bakeli.model' => 'openai/gpt-oss-20b',
        ]);

        Http::fake([
            'https://ai.bakeli.tech/v1/chat' => Http::response([
                'model' => 'openai/gpt-oss-20b',
                'choices' => [
                    ['message' => ['content' => 'Bonjour, je suis votre assistant pédagogique médical.']],
                ],
            ], 200),
        ]);

        $this->postJson('/api/v1/coach/chat', [
            'message' => 'Bonjour, présente-toi comme un assistant pédagogique destiné aux étudiants en médecine.',
        ])
            ->assertOk()
            ->assertJsonPath('data.reply', 'Bonjour, je suis votre assistant pédagogique médical.')
            ->assertJsonPath('data.model', 'openai/gpt-oss-20b');

        Http::assertSent(fn ($request) => $request->url() === 'https://ai.bakeli.tech/v1/chat'
            && $request->hasHeader('Authorization', 'Bearer test-secret-key'));
    }
}
