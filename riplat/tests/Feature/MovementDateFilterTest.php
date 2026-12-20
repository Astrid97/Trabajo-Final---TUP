<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MovementDateFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function userWithMovements(): array
    {
        /** @var User $user */
        $user = User::factory()->create();
        $cuenta = $user->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);
        $categoria = Categoria::firstOrCreate(['nombre' => 'Supermercado'], ['tipo' => 'GASTO']);

        foreach (['2026-11-20' => 'Compra noviembre', '2026-12-03' => 'Compra diciembre', '2026-12-18' => 'Compra reciente'] as $fecha => $descripcion) {
            $cuenta->movimientos()->create([
                'categoria_id' => $categoria->id,
                'tipo' => 'GASTO',
                'monto' => 1000,
                'fecha' => $fecha,
                'descripcion' => $descripcion,
            ]);
        }

        return [$user, $cuenta];
    }

    public function test_without_filter_all_movements_are_listed_and_todos_is_active(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        [$user, $cuenta] = $this->userWithMovements();

        $response = $this->actingAs($user)
            ->get(route('movimientos.index', $cuenta->id))
            ->assertOk()
            ->assertSee('Compra noviembre')
            ->assertSee('Compra reciente')
            ->assertSee('Elegir fechas')
            ->assertSee('id="date-filter-custom"  hidden', false);

        $this->assertMatchesRegularExpression(
            '/class="date-chip is-active"\s+data-preset="todos"/',
            $response->getContent()
        );
    }

    public function test_presets_link_to_the_right_date_ranges(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        [$user, $cuenta] = $this->userWithMovements();

        $response = $this->actingAs($user)->get(route('movimientos.index', $cuenta->id));
        $base = route('movimientos.index', $cuenta->id);

        $response->assertSee($base.'?fecha_desde=2026-12-01&amp;fecha_hasta=2026-12-31', false)
            ->assertSee($base.'?fecha_desde=2026-11-01&amp;fecha_hasta=2026-11-30', false)
            ->assertSee($base.'?fecha_desde=2026-12-14&amp;fecha_hasta=2026-12-20', false);
    }

    public function test_choosing_a_preset_filters_and_marks_it_as_active(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        [$user, $cuenta] = $this->userWithMovements();

        $response = $this->actingAs($user)
            ->get(route('movimientos.index', [
                'cuentaId' => $cuenta->id,
                'fecha_desde' => '2026-11-01',
                'fecha_hasta' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertSee('Compra noviembre')
            ->assertDontSee('Compra diciembre');

        $this->assertMatchesRegularExpression(
            '/class="date-chip is-active"\s+data-preset="mes-pasado"/',
            $response->getContent()
        );
    }

    public function test_custom_range_opens_the_panel_and_shows_the_range_on_the_chip(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        [$user, $cuenta] = $this->userWithMovements();

        $this->actingAs($user)
            ->get(route('movimientos.index', [
                'cuentaId' => $cuenta->id,
                'fecha_desde' => '2026-12-02',
                'fecha_hasta' => '2026-12-10',
            ]))
            ->assertOk()
            ->assertSee('Compra diciembre')
            ->assertDontSee('Compra reciente')
            ->assertDontSee('Compra noviembre')
            ->assertSee('date-chip date-chip-custom is-active', false)
            ->assertSee('02/12 – 10/12')
            ->assertDontSee('id="date-filter-custom"  hidden', false)
            ->assertSee('min="2026-12-02"', false);
    }

    public function test_invalid_range_shows_the_error_inside_the_filter_without_opening_the_movement_modal(): void
    {
        [$user, $cuenta] = $this->userWithMovements();

        $this->actingAs($user)
            ->from(route('movimientos.index', $cuenta->id))
            ->get(route('movimientos.index', [
                'cuentaId' => $cuenta->id,
                'fecha_desde' => '2026-12-10',
                'fecha_hasta' => '2026-12-01',
            ]))
            ->assertRedirect(route('movimientos.index', $cuenta->id));

        $this->get(route('movimientos.index', $cuenta->id))
            ->assertSee('class="date-filter-error"', false)
            ->assertSee('data-validation-errors="false"', false)
            ->assertDontSee('No pudimos registrar el movimiento');
    }
}
