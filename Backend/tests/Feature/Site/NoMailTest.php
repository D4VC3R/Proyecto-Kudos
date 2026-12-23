<?php

namespace Tests\Feature\Site;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Kudos no envía correos: lo dice su política de privacidad.
 */
class NoMailTest extends TestCase
{
    public function test_ningun_codigo_envia_correos(): void
    {
        $sources = collect([app_path(), base_path('routes'), database_path()])
            ->flatMap(fn (string $path) => File::allFiles($path));

        // El correo de Laravel (Mail, Mailable, canal 'mail'), sus avisos ya hechos y las funciones de PHP.
        $mail = '/\bMail\b|Mailable|MailMessage|Mailer\b|\btoMail\b|[\'"]mail[\'"]|\bmail\(|MustVerifyEmail|EmailVerificationNotification|\bPassword::(broker|sendResetLink)|PasswordResetNotification/';

        $senders = $sources->filter(fn ($file) => preg_match($mail, $file->getContents()) === 1)
            ->map(fn ($file) => $file->getPathname())
            ->values()->all();

        $this->assertNotEmpty($sources);
        $this->assertSame([], $senders);
    }
}
