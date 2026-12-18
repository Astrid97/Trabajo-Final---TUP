<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cuenta;
use App\Models\Movimiento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MovementDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Cuenta $cuenta;

    private Categoria $categoria;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->cuenta = $this->user->cuenta()->create([
            'nombre' => 'Cuenta principal',
            'moneda' => 'ARS',
        ]);
        $this->categoria = Categoria::create(['nombre' => 'Supermercado', 'tipo' => 'GASTO']);
    }

    public function test_user_can_delete_a_movement_and_it_stays_as_cancelled(): void
    {
        $movimiento = $this->movimiento(2500, 'Compra semanal');

        $this->actingAs($this->user)
            ->delete(route('movimientos.destroy', $movimiento->id))
            ->assertRedirect(route('movimientos.index', $this->cuenta->id))
            ->assertSessionHas('success', 'Movimiento eliminado. Ya no cuenta para tu saldo.');

        $this->assertSame('ANULADO', $movimiento->fresh()->estado);
        $this->assertDatabaseCount('movimientos', 1);
    }

    public function test_deleted_movement_no_longer_counts_for_the_balance(): void
    {
        $ingresos = Categoria::create(['nombre' => 'Sueldo', 'tipo' => 'INGRESO']);
        Movimiento::create([
            'cuenta_id' => $this->cuenta->id,
            'categoria_id' => $ingresos->id,
            'tipo' => 'INGRESO',
            'monto' => 10000,
            'fecha' => now()->toDateString(),
            'estado' => 'CONFIRMADO',
        ]);
        $gasto = $this->movimiento(4000, 'Error de carga');

        $this->actingAs($this->user)
            ->getJson(route('dashboard.data', $this->cuenta->id))
            ->assertOk()
            ->assertJsonFragment(['saldo' => 6000]);

        $this->deleteJson(route('movimientos.destroy', $gasto->id))
            ->assertOk()
            ->assertJsonPath('data.estado', 'ANULADO');

        $this->getJson(route('dashboard.data', $this->cuenta->id))
            ->assertOk()
            ->assertJsonFragment(['saldo' => 10000]);
    }

    public function test_deleting_an_already_cancelled_movement_is_harmless(): void
    {
        $movimiento = $this->movimiento(100, 'Ya anulado', 'ANULADO');

        $this->actingAs($this->user)
            ->deleteJson(route('movimientos.destroy', $movimiento->id))
            ->assertOk()
            ->assertJsonPath('message', 'Ese movimiento ya estaba eliminado.');

        $this->assertSame('ANULADO', $movimiento->fresh()->estado);
    }

    public function test_user_cannot_delete_another_accounts_movement(): void
    {
        $otro = User::factory()->create();
        $otraCuenta = $otro->cuenta()->create(['nombre' => 'Ajena', 'moneda' => 'ARS']);
        $ajeno = Movimiento::create([
            'cuenta_id' => $otraCuenta->id,
            'categoria_id' => $this->categoria->id,
            'tipo' => 'GASTO',
            'monto' => 999,
            'fecha' => now()->toDateString(),
            'estado' => 'CONFIRMADO',
        ]);

        $this->actingAs($this->user)
            ->delete(route('movimientos.destroy', $ajeno->id))
            ->assertNotFound();

        $this->assertSame('CONFIRMADO', $ajeno->fresh()->estado);
    }

    public function test_guest_cannot_delete_movements(): void
    {
        $movimiento = $this->movimiento(100, 'Algo');

        $this->delete(route('movimientos.destroy', $movimiento->id))
            ->assertRedirect(route('login'));

        $this->assertSame('CONFIRMADO', $movimiento->fresh()->estado);
    }

    public function test_list_shows_delete_button_only_for_confirmed_movements(): void
    {
        $confirmado = $this->movimiento(100, 'Confirmado');
        $anulado = $this->movimiento(200, 'Anulado antes', 'ANULADO');

        $this->actingAs($this->user)
            ->get(route('movimientos.index', $this->cuenta->id))
            ->assertOk()
            ->assertSee(route('movimientos.destroy', $confirmado->id), false)
            ->assertDontSee(route('movimientos.destroy', $anulado->id), false)
            ->assertSee('is-cancelled', false);
    }

    private function movimiento(float $monto, string $descripcion, string $estado = 'CONFIRMADO'): Movimiento
    {
        return Movimiento::create([
            'cuenta_id' => $this->cuenta->id,
            'categoria_id' => $this->categoria->id,
            'tipo' => 'GASTO',
            'monto' => $monto,
            'fecha' => now()->toDateString(),
            'descripcion' => $descripcion,
            'estado' => $estado,
        ]);
    }
}
