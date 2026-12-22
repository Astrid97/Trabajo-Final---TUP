<?php

namespace Tests\Feature;

use App\Mail\WelcomeMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class BrevoTransportTest extends TestCase
{
    public function test_brevo_mailer_sends_email_over_https_api(): void
    {
        config([
            'app.url' => 'https://riplat.up.railway.app',
            'mail.from.address' => 'riplat.soporte@gmail.com',
            'mail.from.name' => 'Riplat',
            'services.brevo.key' => 'xkeysib-test-secret',
        ]);

        Http::fake([
            'api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<msg-1@brevo>'], 201),
        ]);

        Mail::mailer('brevo')
            ->to('usuario@example.test')
            ->send(new WelcomeMail('astrid'));

        Http::assertSent(function ($request): bool {
            $body = $request->data();

            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->hasHeader('api-key', 'xkeysib-test-secret')
                && ($body['sender']['email'] ?? null) === 'riplat.soporte@gmail.com'
                && ($body['to'][0]['email'] ?? null) === 'usuario@example.test'
                && ($body['subject'] ?? null) === '¡Bienvenido a Riplat!'
                && str_contains((string) ($body['htmlContent'] ?? ''), 'https://riplat.up.railway.app/images/riplat-logo-light.jpg');
        });
    }

    public function test_brevo_mailer_fails_clearly_when_api_key_is_missing(): void
    {
        config(['services.brevo.key' => '']);
        Http::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('BREVO_API_KEY');

        Mail::mailer('brevo')
            ->to('usuario@example.test')
            ->send(new WelcomeMail('astrid'));
    }

    public function test_brevo_mailer_throws_exception_on_provider_error(): void
    {
        config(['services.brevo.key' => 'xkeysib-invalid']);

        Http::fake([
            'api.brevo.com/v3/smtp/email' => Http::response(['message' => 'Key not found'], 401),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Brevo API error (401)');

        Mail::mailer('brevo')
            ->to('usuario@example.test')
            ->send(new WelcomeMail('astrid'));
    }
}
