<?php

namespace Tests\Feature\Mail;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MailBrandingTest extends TestCase
{
    private string $logoPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logoPath = public_path('images/logo-mina.svg');
    }

    protected function tearDown(): void
    {
        if (File::exists($this->logoPath)) {
            File::delete($this->logoPath);
        }

        if (File::isDirectory(dirname($this->logoPath)) && count(File::files(dirname($this->logoPath))) === 0) {
            File::deleteDirectory(dirname($this->logoPath));
        }

        parent::tearDown();
    }

    public function test_mail_header_uses_the_logo_when_available(): void
    {
        File::ensureDirectoryExists(dirname($this->logoPath));
        File::put($this->logoPath, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $html = (new MailMessage)->line('Bonjour')->render();

        $this->assertStringContainsString('images/logo-mina.svg', $html);
    }

    public function test_mail_header_falls_back_to_the_brand_name_without_logo(): void
    {
        $html = (new MailMessage)->line('Bonjour')->render();

        $this->assertStringNotContainsString('images/logo-mina.svg', $html);
        $this->assertStringContainsString(config('app.name'), $html);
    }
}
