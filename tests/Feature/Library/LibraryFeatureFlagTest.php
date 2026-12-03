<?php

namespace Tests\Feature\Library;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibraryFeatureFlagTest extends TestCase
{
    use RefreshDatabase;

    public function test_library_routes_return_not_found_when_disabled(): void
    {
        config(['library.enabled' => false]);

        $this->getJson('/api/v1/library/subjects')->assertNotFound();

        $user = User::factory()->create();
        $token = $user->createToken('library-flag', ['full-access'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/library/subjects')
            ->assertNotFound();
    }

    public function test_library_routes_are_accessible_when_enabled(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('library-flag', ['full-access'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/library/subjects')
            ->assertOk();
    }
}
