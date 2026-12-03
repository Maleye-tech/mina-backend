<?php

namespace Tests\Feature\Filament;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Auth\Enums\UserRole;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class LibraryResourcesFlagTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'two_factor_secret' => (new Google2FA)->generateSecretKey(),
            'two_factor_enabled_at' => now(),
        ]);
    }

    public function test_library_resource_pages_are_forbidden_when_library_is_disabled(): void
    {
        config(['library.enabled' => false]);

        $admin = $this->admin();

        $urls = [
            '/admin/library/library-contents',
            '/admin/library/levels',
            '/admin/library/podcasts',
            '/admin/library/subjects',
        ];

        foreach ($urls as $url) {
            $this->actingAs($admin)
                ->withSession(['password_hash_web' => $admin->getAuthPassword()])
                ->get($url)
                ->assertForbidden();
        }
    }
}
