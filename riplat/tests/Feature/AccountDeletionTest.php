<?php

namespace Tests\Feature;

use App\Mail\AccountDeletedMail;
use App\Models\Categoria;
use App\Models\Movimiento;
use App\Models\ReglaFinanciera;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_delete_account_with_current_password_and_cascades_related_data(): void
    {
        Mail::fake();

        /** @var User $user */
        $user = User::factory()->create([
            'username' => 'usuario_baja',
            'email' => 'baja@example.test',
            'password' => 'mi-clave-segura',
        ]);
        $cuenta = $user->cuenta()->create([
            'nombre' => 'Cuenta principal',
            'moneda' => 'ARS',
        ]);
        $categoria = Categoria::create([
            'nombre' => 'Alimentación',
            'tipo' => 'GASTO',
        ]);
        $movimiento = Movimiento::create([
            'cuenta_id' => $cuenta->id,
            'categoria_id' => $categoria->id,
            'tipo' => 'GASTO',
            'monto' => 1500,
            'fecha' => now(),
            'descripcion' => 'Almuerzo',
            'estado' => 'CONFIRMADO',
        ]);
        $regla = ReglaFinanciera::create([
            'user_id' => $user->id,
            'tipo' => 'SALDO_MINIMO',
            'valor' => 100000,
            'activa' => true,
        ]);

        $response = $this->actingAs($user)
            ->delete(route('profile.destroy', $cuenta->id), [
                'password' => 'mi-clave-segura',
            ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status');
        $this->assertGuest();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('cuentas', ['id' => $cuenta->id]);
        $this->assertDatabaseMissing('movimientos', ['id' => $movimiento->id]);
        $this->assertDatabaseMissing('reglas_financieras', ['id' => $regla->id]);
        $this->assertDatabaseHas('categorias', ['id' => $categoria->id]);
        Mail::assertSent(AccountDeletedMail::class, function (AccountDeletedMail $mail): bool {
            return $mail->hasTo('baja@example.test') && $mail->username === 'usuario_baja';
        });
    }

    public function test_account_deletion_fails_with_incorrect_password(): void
    {
        /** @var User $user */
        $user = User::factory()->create([
            'password' => 'mi-clave-segura',
        ]);
        $cuenta = $user->cuenta()->create([
            'nombre' => 'Cuenta principal',
            'moneda' => 'ARS',
        ]);

        $response = $this->actingAs($user)
            ->from(route('profile', $cuenta->id))
            ->delete(route('profile.destroy', $cuenta->id), [
                'password' => 'clave-incorrecta',
            ]);

        $response->assertRedirect(route('profile', $cuenta->id));
        $response->assertSessionHasErrorsIn('accountDeletion', ['password']);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('cuentas', ['id' => $cuenta->id]);
    }

    public function test_user_cannot_delete_another_users_account(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create(['password' => 'clave-owner']);
        $owner->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);

        /** @var User $other */
        $other = User::factory()->create(['password' => 'clave-other']);
        $otherCuenta = $other->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);

        $this->actingAs($owner)
            ->delete(route('profile.destroy', $otherCuenta->id), [
                'password' => 'clave-owner',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }
}
