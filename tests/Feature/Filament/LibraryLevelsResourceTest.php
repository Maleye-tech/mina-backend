<?php

namespace Tests\Feature\Filament;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Auth\Enums\UserRole;
use Modules\Library\Models\Level;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class LibraryLevelsResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_library_levels_page(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'two_factor_secret' => (new Google2FA)->generateSecretKey(),
            'two_factor_enabled_at' => now(),
        ]);

        Level::query()->create([
            'name' => 'Niveau 1',
            'slug' => 'niveau-1',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->withSession(['password_hash_web' => $admin->getAuthPassword()])
            ->get('/admin/library/levels')
            ->assertOk();
    }
}
