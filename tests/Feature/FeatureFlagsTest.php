<?php

namespace Tests\Feature;

use Tests\TestCase;

class FeatureFlagsTest extends TestCase
{
    public function test_features_endpoint_is_public_and_exposes_enabled_flags(): void
    {
        $this->getJson('/api/config/features')
            ->assertOk()
            ->assertJson([
                'library' => true,
                'anatomy3d' => true,
                'mental_tests' => true,
            ]);
    }

    public function test_features_endpoint_reflects_disabled_flags(): void
    {
        config([
            'library.enabled' => false,
            'features.anatomy_3d' => false,
            'features.mental_tests' => false,
        ]);

        $this->getJson('/api/config/features')
            ->assertOk()
            ->assertJson([
                'library' => false,
                'anatomy3d' => false,
                'mental_tests' => false,
            ]);
    }
}
