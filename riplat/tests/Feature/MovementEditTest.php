<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cuenta;
use App\Models\Movimiento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MovementEditTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Cuenta $cuenta;

    private Categoria $supermercado;

    private Categoria $transporte;

    private Categoria $sueldo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->cuenta = $this->user->cuenta()->create([
            'nombre' => 'Cuenta principal',
            'moneda' => 'ARS',
        ]);
        $this->supermercado = Categoria::create(['nombre' => 'Supermercado', 'tipo' => 'GASTO']);
        $this->transporte = Categoria::create(['nombre' => 'Transporte', 'tipo' => 'GASTO']);
        $this->sueldo = Categoria::create(['nombre' => 'Sueldo', 'tipo' => 'INGRESO']);
    }

    public function test_user_can_edit_all_fields_of_a_movement(): void
    {
        $movimiento = $this->movimiento();

        $this->actingAs($this->user)
            ->putJson(route('movimientos.update', $movimiento->id), [
                'tipo' => 'GASTO',
                'categoria_id' => $this->transporte->id,
                'monto' => 1234.5,
                'fecha' => '2026-12-05',
                'descripcion' => 'Taxi',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $movimiento->refresh();
        $this->assertSame($this->transporte->id, $movimiento->categoria_id);
        $this->assertEquals(1234.5, (float) $movimiento->monto);
        $this->assertSame('2026-12-05', $movimiento->fecha->toDateString());
        $this->assertSame('Taxi', $movimiento->descripcion);
        $this->assertSame('CONFIRMADO', $movimiento->estado);
    }

    public function test_user_can_switch_type_together_with_a_matching_category(): void
    {
        $movimiento = $this->movimiento();

        $this->actingAs($this->user)
            ->putJson(route('movimientos.update', $movimiento->id), [
                'tipo' => 'INGRESO',
                'categoria_id' => $this->sueldo->id,
            ])
            ->assertOk();

        $this->assertSame('INGRESO', $movimiento->fresh()->tipo);
    }

    public function test_category_must_match_the_movement_type(): void
    {
        $movimiento = $this->movimiento();

        $this->actingAs($this->user)
            ->putJson(route('movimientos.update', $movimiento->id), [
                'categoria_id' => $this->sueldo->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('categoria_id');

        $this->assertSame($this->supermercado->id, $movimiento->fresh()->categoria_id);
    }

    public function test_cancelled_movement_cannot_be_edited(): void
    {
        $movimiento = $this->movimiento('ANULADO');

        $this->actingAs($this->user)
            ->putJson(route('movimientos.update', $movimiento->id), ['monto' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('estado');

        $this->assertEquals(500, (float) $movimiento->fresh()->monto);
    }

    public function test_invalid_amount_is_rejected(): void
    {
        $movimiento = $this->movimiento();

        $this->actingAs($this->user)
            ->putJson(route('movimientos.update', $movimiento->id), ['monto' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('monto');
    }

    public function test_edit_updates_the_balance(): void
    {
        $movimiento = $this->movimiento();

        $this->actingAs($this->user)
            ->getJson(route('dashboard.data', $this->cuenta->id))
            ->assertJsonFragment(['saldo' => -500]);

        $this->putJson(route('movimientos.update', $movimiento->id), ['monto' => 2000])
            ->assertOk();

        $this->getJson(route('dashboard.data', $this->cuenta->id))
            ->assertJsonFragment(['saldo' => -2000]);
    }

    public function test_list_shows_edit_button_with_current_data_only_for_confirmed(): void
    {
        $confirmado = $this->movimiento();
        $anulado = $this->movimiento('ANULADO');

        $this->actingAs($this->user)
            ->get(route('movimientos.index', $this->cuenta->id))
            ->assertOk()
            ->assertSee('data-update-url="'.route('movimientos.update', $confirmado->id).'"', false)
            ->assertSee('data-fecha="2026-12-10"', false)
            ->assertDontSee('data-update-url="'.route('movimientos.update', $anulado->id).'"', false);
    }

    private function movimiento(string $estado = 'CONFIRMADO'): Movimiento
    {
        return Movimiento::create([
            'cuenta_id' => $this->cuenta->id,
            'categoria_id' => $this->supermercado->id,
            'tipo' => 'GASTO',
            'monto' => 500,
            'fecha' => '2026-12-10',
            'descripcion' => 'Super',
            'estado' => $estado,
        ]);
    }
}
