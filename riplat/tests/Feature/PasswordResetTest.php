<?php

namespace Tests\Feature;

use App\Mail\PasswordChangedMail;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_page_loads(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('¿Olvidaste tu contraseña?');
    }

    public function test_reset_link_sends_spanish_notification_for_registered_user(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'recuperar@example.test',
        ]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'recuperar@example.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_reset_link_returns_generic_status_for_unknown_email(): void
    {
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'noexiste@example.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');

        Notification::assertNothingSent();
    }

    public function test_user_can_reset_password_with_valid_token(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'reset@example.test',
            'password' => 'vieja-clave-123',
        ]);

        $token = Password::createToken($user);

        $this->get(route('password.reset', ['token' => $token, 'email' => 'reset@example.test']))
            ->assertOk()
            ->assertSee('Restablecé tu contraseña');

        $response = $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'reset@example.test',
            'password' => 'nueva-clave-456',
            'password_confirmation' => 'nueva-clave-456',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status');

        $user->refresh();
        $this->assertTrue(Hash::check('nueva-clave-456', $user->password));
        Mail::assertSent(PasswordChangedMail::class, function (PasswordChangedMail $mail): bool {
            return $mail->hasTo('reset@example.test');
        });
    }

    public function test_password_reset_rejects_invalid_token(): void
    {
        User::factory()->create([
            'email' => 'invalido@example.test',
            'password' => 'vieja-clave-123',
        ]);

        $this->from(route('password.reset', ['token' => 'token-falso']))
            ->post(route('password.update'), [
                'token' => 'token-falso',
                'email' => 'invalido@example.test',
                'password' => 'nueva-clave-456',
                'password_confirmation' => 'nueva-clave-456',
            ])
            ->assertSessionHasErrors(['email']);
    }
}
