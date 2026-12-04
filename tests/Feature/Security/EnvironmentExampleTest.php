<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class EnvironmentExampleTest extends TestCase
{
    public function test_environment_example_does_not_contain_real_credentials(): void
    {
        $content = File::get(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^APP_KEY=$/m', $content);
        $this->assertMatchesRegularExpression('/^DB_PASSWORD=$/m', $content);
        $this->assertStringNotContainsString('neon.tech', $content);
        $this->assertStringNotContainsString('npg_', $content);
    }
}
