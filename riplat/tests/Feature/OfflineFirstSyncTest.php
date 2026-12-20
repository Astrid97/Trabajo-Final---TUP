<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cuenta;
use App\Models\Movimiento;
use App\Models\ReglaFinanciera;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Sincronizacion de la PWA offline-first: descarga de datos para la base
 * local y deteccion de conflictos al enviar cambios hechos sin conexion.
 */
class OfflineFirstSyncTest extends TestCase
{
    use RefreshDatabase;

    private function userWithAccount(): array
    {
        /** @var User $user */
        $user = User::factory()->create();
        $cuenta = $user->cuenta()->create([
            'nombre' => 'Cuenta principal',
            'moneda' => 'ARS',
        ]);

        return [$user, $cuenta];
    }

    private function categoria(string $nombre = 'Supermercado', string $tipo = 'GASTO'): Categoria
    {
        return Categoria::firstOrCreate(['nombre' => $nombre], ['tipo' => $tipo]);
    }

    private function movimiento(Cuenta $cuenta, array $overrides = []): Movimiento
    {
        return $cuenta->movimientos()->create(array_merge([
            'categoria_id' => $this->categoria()->id,
            'tipo' => 'GASTO',
            'monto' => 1000,
            'fecha' => '2026-12-10',
            'descripcion' => 'Compra',
            'estado' => 'CONFIRMADO',
        ], $overrides));
    }

    public function test_first_sync_returns_all_account_data_including_cancelled_movements(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $confirmado = $this->movimiento($cuenta);
        $anulado = $this->movimiento($cuenta, ['estado' => 'ANULADO', 'monto' => 300]);
        ReglaFinanciera::create([
            'user_id' => $user->id,
            'tipo' => 'SALDO_MINIMO',
            'valor' => 50000,
            'activa' => true,
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('sync.index', $cuenta->id))
            ->assertOk()
            ->assertJsonPath('completo', true)
            ->assertJsonPath('cuenta.id', $cuenta->id)
            ->assertJsonPath('usuario.username', $user->username)
            ->assertJsonPath('saldo_minimo', 50000)
            ->assertJsonCount(2, 'movimientos')
            ->assertJsonStructure([
                'servidor_hora',
                'categorias' => [['id', 'nombre', 'tipo']],
                'movimientos' => [['id', 'client_uuid', 'tipo', 'categoria_id', 'monto', 'fecha', 'descripcion', 'estado', 'version']],
            ]);

        $movimientos = collect($response->json('movimientos'))->keyBy('id');
        $this->assertSame('CONFIRMADO', $movimientos[$confirmado->id]['estado']);
        $this->assertSame('ANULADO', $movimientos[$anulado->id]['estado']);
        $this->assertSame('2026-12-10', $movimientos[$confirmado->id]['fecha']);
        $this->assertSame(1, $movimientos[$confirmado->id]['version']);
    }

    public function test_incremental_sync_returns_only_movements_changed_since_last_time(): void
    {
        [$user, $cuenta] = $this->userWithAccount();

        Carbon::setTestNow('2026-12-01 10:00:00');
        $viejo = $this->movimiento($cuenta, ['descripcion' => 'Viejo']);
        $editado = $this->movimiento($cuenta, ['descripcion' => 'Se edita después']);

        Carbon::setTestNow('2026-12-05 10:00:00');
        $editado->update(['monto' => 2500]);
        $nuevo = $this->movimiento($cuenta, ['descripcion' => 'Nuevo']);

        $response = $this->actingAs($user)
            ->getJson(route('sync.index', [
                'cuentaId' => $cuenta->id,
                'desde' => '2026-12-03T00:00:00+00:00',
            ]))
            ->assertOk()
            ->assertJsonPath('completo', false);

        $ids = collect($response->json('movimientos'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$editado->id, $nuevo->id], $ids);
        $this->assertNotContains($viejo->id, $ids);

        Carbon::setTestNow();
    }

    public function test_sync_is_only_available_for_the_users_own_account(): void
    {
        [$user] = $this->userWithAccount();
        [, $otraCuenta] = $this->userWithAccount();
        $this->movimiento($otraCuenta);

        $this->actingAs($user)
            ->getJson(route('sync.index', $otraCuenta->id))
            ->assertNotFound();
    }

    public function test_sync_requires_authentication(): void
    {
        [, $cuenta] = $this->userWithAccount();

        $this->getJson(route('sync.index', $cuenta->id))->assertUnauthorized();
    }

    public function test_every_change_increments_the_movement_version(): void
    {
        [, $cuenta] = $this->userWithAccount();
        $movimiento = $this->movimiento($cuenta);

        $this->assertSame(1, $movimiento->fresh()->version);

        $movimiento->update(['monto' => 1200]);
        $this->assertSame(2, $movimiento->fresh()->version);

        $movimiento->fresh()->update(['descripcion' => 'Otra']);
        $this->assertSame(3, $movimiento->fresh()->version);
    }

    public function test_offline_edit_with_current_version_has_no_conflict(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $movimiento = $this->movimiento($cuenta);

        $this->actingAs($user)
            ->putJson(route('movimientos.update', $movimiento->id), [
                'monto' => 1800,
                'version' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('conflicto', false)
            ->assertJsonPath('data.version', 2);

        $this->assertSame('1800.00', $movimiento->fresh()->monto);
    }

    public function test_offline_edit_over_a_newer_version_wins_and_reports_the_conflict(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $movimiento = $this->movimiento($cuenta);

        // Mientras el dispositivo estaba sin conexion, se modifico desde otro lado.
        $movimiento->update(['descripcion' => 'Editado desde el chat']);

        $this->actingAs($user)
            ->putJson(route('movimientos.update', $movimiento->id), [
                'monto' => 4000,
                'version' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('conflicto', true);

        // Gana el ultimo cambio.
        $actual = $movimiento->fresh();
        $this->assertSame('4000.00', $actual->monto);
        $this->assertSame(3, $actual->version);
    }

    public function test_retrying_an_edit_that_was_already_applied_is_not_a_conflict(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $movimiento = $this->movimiento($cuenta);
        $cambios = ['monto' => 2200, 'fecha' => '2026-12-11', 'version' => 1];

        $this->actingAs($user)
            ->putJson(route('movimientos.update', $movimiento->id), $cambios)
            ->assertJsonPath('conflicto', false);

        // Se perdio la respuesta y el dispositivo reintenta con la version vieja.
        $this->putJson(route('movimientos.update', $movimiento->id), $cambios)
            ->assertOk()
            ->assertJsonPath('conflicto', false);
    }

    public function test_offline_edit_of_a_movement_deleted_elsewhere_is_rejected(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $movimiento = $this->movimiento($cuenta);
        $movimiento->update(['estado' => 'ANULADO']);

        // Gana el servidor: no se "revive" un movimiento eliminado.
        $this->actingAs($user)
            ->putJson(route('movimientos.update', $movimiento->id), [
                'monto' => 9999,
                'version' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('estado');

        $this->assertSame('1000.00', $movimiento->fresh()->monto);
    }

    public function test_offline_delete_of_a_movement_modified_elsewhere_reports_the_conflict(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $movimiento = $this->movimiento($cuenta);
        $movimiento->update(['monto' => 1500]);

        $this->actingAs($user)
            ->deleteJson(route('movimientos.destroy', $movimiento->id), ['version' => 1])
            ->assertOk()
            ->assertJsonPath('conflicto', true);

        $this->assertSame('ANULADO', $movimiento->fresh()->estado);
    }

    public function test_offline_delete_with_current_version_has_no_conflict(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $movimiento = $this->movimiento($cuenta);

        $this->actingAs($user)
            ->deleteJson(route('movimientos.destroy', $movimiento->id), ['version' => 1])
            ->assertOk()
            ->assertJsonPath('conflicto', false);

        // Reintento: ya estaba eliminado, no hay nada que avisar.
        $this->deleteJson(route('movimientos.destroy', $movimiento->id), ['version' => 1])
            ->assertOk()
            ->assertJsonPath('conflicto', false);
    }

    public function test_app_pages_expose_the_markers_used_by_the_offline_mode(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $movimiento = $this->movimiento($cuenta);

        $this->actingAs($user)
            ->get(route('dashboard.account', $cuenta->id))
            ->assertOk()
            ->assertSee('data-local-page="dashboard"', false)
            ->assertSee('data-local="saldo"', false)
            ->assertSee('id="recent-movements"', false);

        $this->get(route('movimientos.index', $cuenta->id))
            ->assertOk()
            ->assertSee('data-local-page="movimientos"', false)
            ->assertSee('id="movement-list"', false)
            ->assertSee('data-movement-id="'.$movimiento->id.'"', false)
            ->assertSee('data-version="1"', false);

        $this->get(route('profile', $cuenta->id))
            ->assertOk()
            ->assertSee('data-local-page="perfil"', false)
            ->assertSee('data-local="saldo-minimo"', false);
    }
}
