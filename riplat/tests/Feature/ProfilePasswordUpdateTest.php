<?php

namespace Tests\Feature;

use App\Mail\PasswordChangedMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProfilePasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_password_from_profile_and_receives_confirmation_email(): void
    {
        Mail::fake();

        /** @var User $user */
        $user = User::factory()->create([
            'username' => 'astrid_test',
            'email' => 'astrid@example.test',
            'password' => 'clave-actual-123',
        ]);
        $cuenta = $user->cuenta()->create([
            'nombre' => 'Cuenta principal',
            'moneda' => 'ARS',
        ]);

        $response = $this->actingAs($user)
            ->from(route('profile', $cuenta->id))
            ->put(route('profile.password.update', $cuenta->id), [
                'current_password' => 'clave-actual-123',
                'password' => 'nueva-clave-456',
                'password_confirmation' => 'nueva-clave-456',
            ]);

        $response->assertRedirect(route('profile', $cuenta->id));
        $response->assertSessionHas('password_status');

        $user->refresh();
        $this->assertTrue(Hash::check('nueva-clave-456', $user->password));

        Mail::assertSent(PasswordChangedMail::class, function (PasswordChangedMail $mail): bool {
            return $mail->hasTo('astrid@example.test') && $mail->username === 'astrid_test';
        });
    }

    public function test_profile_password_update_rejects_wrong_current_password(): void
    {
        Mail::fake();

        /** @var User $user */
        $user = User::factory()->create(['password' => 'clave-actual-123']);
        $cuenta = $user->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);

        $this->actingAs($user)
            ->from(route('profile', $cuenta->id))
            ->put(route('profile.password.update', $cuenta->id), [
                'current_password' => 'clave-equivocada',
                'password' => 'nueva-clave-456',
                'password_confirmation' => 'nueva-clave-456',
            ])
            ->assertRedirect(route('profile', $cuenta->id))
            ->assertSessionHasErrorsIn('passwordUpdate', ['current_password']);

        $user->refresh();
        $this->assertTrue(Hash::check('clave-actual-123', $user->password));
        Mail::assertNothingSent();
    }

    public function test_profile_password_update_rejects_same_password(): void
    {
        Mail::fake();

        /** @var User $user */
        $user = User::factory()->create(['password' => 'clave-actual-123']);
        $cuenta = $user->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);

        $this->actingAs($user)
            ->from(route('profile', $cuenta->id))
            ->put(route('profile.password.update', $cuenta->id), [
                'current_password' => 'clave-actual-123',
                'password' => 'clave-actual-123',
                'password_confirmation' => 'clave-actual-123',
            ])
            ->assertRedirect(route('profile', $cuenta->id))
            ->assertSessionHasErrorsIn('passwordUpdate', ['password']);

        Mail::assertNothingSent();
    }

    public function test_user_cannot_update_another_users_password(): void
    {
        Mail::fake();

        /** @var User $owner */
        $owner = User::factory()->create(['password' => 'clave-owner-123']);
        $owner->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);

        /** @var User $other */
        $other = User::factory()->create(['password' => 'clave-other-123']);
        $otherCuenta = $other->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);

        $this->actingAs($owner)
            ->put(route('profile.password.update', $otherCuenta->id), [
                'current_password' => 'clave-owner-123',
                'password' => 'nueva-clave-456',
                'password_confirmation' => 'nueva-clave-456',
            ])
            ->assertNotFound();

        Mail::assertNothingSent();
    }
}
