<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cuenta;
use App\Models\Movimiento;
use App\Models\User;
use App\Services\IA\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AssistantMovementEditTest extends TestCase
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

    public function test_user_can_delete_last_expense_after_confirming(): void
    {
        $this->movimiento($this->supermercado, 3000, '2026-12-10', 'Compra semanal');
        $ultimo = $this->movimiento($this->transporte, 800, '2026-12-15', 'SUBE');

        $this->geminiDevuelve('eliminar_movimiento', ['tipo' => 'GASTO', 'ultimo' => true]);

        $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Borrá el último gasto'])
            ->assertOk()
            ->assertJsonPath('status', 'confirmacion')
            ->assertJsonPath('acciones.0.label', 'Confirmar')
            ->assertJsonPath('message', '¿Confirmás que querés eliminar el gasto de $ 800 en Transporte ("SUBE") del 15/12/2026?');

        $this->assertSame('CONFIRMADO', $ultimo->fresh()->estado);

        // La confirmación se resuelve sin volver a llamar a Gemini (once()).
        $this->postJson(route('assistant.chat'), ['mensaje' => 'Sí, dale'])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('movimiento_id', $ultimo->id);

        $this->assertSame('ANULADO', $ultimo->fresh()->estado);
        $this->assertDatabaseCount('movimientos', 2);
    }

    public function test_user_can_cancel_a_pending_deletion(): void
    {
        $movimiento = $this->movimiento($this->supermercado, 3000, '2026-12-10', 'Compra semanal');
        $this->geminiDevuelve('eliminar_movimiento', ['descripcion' => 'compra']);

        $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Eliminá la compra semanal'])
            ->assertJsonPath('status', 'confirmacion');

        $this->postJson(route('assistant.chat'), ['mensaje' => 'No'])
            ->assertOk()
            ->assertJsonPath('message', 'Listo, no hice ningún cambio.');

        $this->assertSame('CONFIRMADO', $movimiento->fresh()->estado);
    }

    public function test_user_can_modify_amount_and_description_after_confirming(): void
    {
        $movimiento = $this->movimiento($this->supermercado, 500, '2026-12-17', 'Super');
        $this->geminiDevuelve('modificar_movimiento', [
            'descripcion' => 'super',
            'monto' => 500,
            'nuevo_monto' => 5000,
            'nueva_descripcion' => 'Super del mes',
        ]);

        $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Me equivoqué, el super eran 5000'])
            ->assertOk()
            ->assertJsonPath('status', 'confirmacion')
            ->assertJsonPath(
                'message',
                "Voy a modificar el gasto de $ 500 en Supermercado (\"Super\") del 17/12/2026.\n"
                ."Cambios: monto: $ 500 → $ 5.000; descripción: \"Super\" → \"Super del mes\".\n¿Confirmás?"
            );

        $this->assertEquals(500, (float) $movimiento->fresh()->monto);

        $this->postJson(route('assistant.chat'), ['mensaje' => 'confirmo'])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $movimiento->refresh();
        $this->assertEquals(5000, (float) $movimiento->monto);
        $this->assertSame('Super del mes', $movimiento->descripcion);
        $this->assertSame('CONFIRMADO', $movimiento->estado);
    }

    public function test_user_picks_one_option_when_several_movements_match(): void
    {
        $antiguo = $this->movimiento($this->supermercado, 1000, '2026-12-01', 'Super chino');
        $reciente = $this->movimiento($this->supermercado, 2000, '2026-12-12', 'Super grande');
        $this->geminiDevuelve('eliminar_movimiento', ['categoria' => 'Supermercado']);

        $response = $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Borrá el gasto del super'])
            ->assertOk()
            ->assertJsonPath('status', 'seleccion')
            ->assertJsonPath('acciones.0.mensaje', '1')
            ->assertJsonPath('acciones.2.label', 'Cancelar');

        $this->assertStringContainsString('1. el gasto de $ 2.000', $response->json('message'));
        $this->assertStringContainsString('2. el gasto de $ 1.000', $response->json('message'));

        $this->postJson(route('assistant.chat'), ['mensaje' => 'el 2'])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('ANULADO', $antiguo->fresh()->estado);
        $this->assertSame('CONFIRMADO', $reciente->fresh()->estado);
    }

    public function test_chat_cannot_find_or_change_movements_from_another_account(): void
    {
        $otro = User::factory()->create();
        $otraCuenta = $otro->cuenta()->create(['nombre' => 'Ajena', 'moneda' => 'ARS']);
        $ajeno = Movimiento::create([
            'cuenta_id' => $otraCuenta->id,
            'categoria_id' => $this->supermercado->id,
            'tipo' => 'GASTO',
            'monto' => 9999,
            'fecha' => '2026-12-10',
            'descripcion' => 'Super ajeno',
            'estado' => 'CONFIRMADO',
        ]);

        $this->geminiDevuelve('eliminar_movimiento', ['descripcion' => 'super']);

        $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Borrá el super'])
            ->assertOk()
            ->assertJsonPath('status', 'info');

        $this->assertSame('CONFIRMADO', $ajeno->fresh()->estado);
    }

    public function test_already_cancelled_movements_are_not_offered(): void
    {
        $this->movimiento($this->supermercado, 1000, '2026-12-01', 'Super', 'ANULADO');
        $this->geminiDevuelve('eliminar_movimiento', ['descripcion' => 'super']);

        $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Borrá el super'])
            ->assertOk()
            ->assertJsonPath('status', 'info');
    }

    public function test_modification_rejects_category_of_another_type(): void
    {
        $movimiento = $this->movimiento($this->supermercado, 1000, '2026-12-01', 'Super');
        $this->geminiDevuelve('modificar_movimiento', [
            'descripcion' => 'super',
            'nueva_categoria' => 'Sueldo',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Pasá el super a sueldo'])
            ->assertOk()
            ->assertJsonPath('status', 'info');

        $this->assertStringContainsString("La categoría 'Sueldo' es de tipo INGRESO", $response->json('message'));
        $this->assertSame($this->supermercado->id, $movimiento->fresh()->categoria_id);
    }

    public function test_modification_without_changes_asks_what_to_change(): void
    {
        $this->movimiento($this->supermercado, 1000, '2026-12-01', 'Super');
        $this->geminiDevuelve('modificar_movimiento', ['descripcion' => 'super']);

        $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Cambiá el super'])
            ->assertOk()
            ->assertJsonPath('status', 'info')
            ->assertJsonPath('message', 'Decime qué querés cambiar del movimiento: el monto, la categoría, la descripción o la fecha.');
    }

    public function test_changing_topic_discards_the_pending_action(): void
    {
        $movimiento = $this->movimiento($this->supermercado, 1000, '2026-12-01', 'Super');

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('analyzeIntent')
            ->times(3)
            ->andReturn(
                $this->respuestaTool('eliminar_movimiento', ['descripcion' => 'super']),
                ['candidates' => [['content' => ['parts' => [['text' => '¡Hola! ¿En qué te ayudo?']]]]]],
                ['candidates' => [['content' => ['parts' => [['text' => '¿Sí a qué?']]]]]]
            );
        $this->app->instance(GeminiService::class, $gemini);

        $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Borrá el super'])
            ->assertJsonPath('status', 'confirmacion');

        $this->postJson(route('assistant.chat'), ['mensaje' => 'Hola, ¿cómo andás?'])
            ->assertOk()
            ->assertJsonPath('message', '¡Hola! ¿En qué te ayudo?');

        // Un "sí" posterior ya no confirma nada.
        $this->postJson(route('assistant.chat'), ['mensaje' => 'sí']);

        $this->assertSame('CONFIRMADO', $movimiento->fresh()->estado);
    }

    public function test_clearing_chat_discards_the_pending_action(): void
    {
        $movimiento = $this->movimiento($this->supermercado, 1000, '2026-12-01', 'Super');

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('analyzeIntent')
            ->twice()
            ->andReturn(
                $this->respuestaTool('eliminar_movimiento', ['descripcion' => 'super']),
                ['candidates' => [['content' => ['parts' => [['text' => '¿Qué querés confirmar?']]]]]]
            );
        $this->app->instance(GeminiService::class, $gemini);

        $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Borrá el super'])
            ->assertJsonPath('status', 'confirmacion');

        $this->deleteJson(route('assistant.clear'))->assertOk();

        $this->postJson(route('assistant.chat'), ['mensaje' => 'sí'])
            ->assertJsonPath('message', '¿Qué querés confirmar?');

        $this->assertSame('CONFIRMADO', $movimiento->fresh()->estado);
    }

    public function test_gemini_receives_edit_tools_and_current_date(): void
    {
        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('analyzeIntent')
            ->once()
            ->withArgs(function (string $prompt, array $tools, ?string $instruction): bool {
                $nombres = array_column($tools['functionDeclarations'] ?? [], 'name');

                return in_array('modificar_movimiento', $nombres, true)
                    && in_array('eliminar_movimiento', $nombres, true)
                    && str_contains((string) $instruction, 'Hoy es '.now()->toDateString());
            })
            ->andReturn(['candidates' => [['content' => ['parts' => [['text' => 'Hola']]]]]]);
        $this->app->instance(GeminiService::class, $gemini);

        $this->actingAs($this->user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Hola'])
            ->assertOk();
    }

    private function movimiento(
        Categoria $categoria,
        float $monto,
        string $fecha,
        ?string $descripcion,
        string $estado = 'CONFIRMADO'
    ): Movimiento {
        return Movimiento::create([
            'cuenta_id' => $this->cuenta->id,
            'categoria_id' => $categoria->id,
            'tipo' => $categoria->tipo,
            'monto' => $monto,
            'fecha' => $fecha,
            'descripcion' => $descripcion,
            'estado' => $estado,
        ]);
    }

    private function geminiDevuelve(string $tool, array $args): void
    {
        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('analyzeIntent')
            ->once()
            ->andReturn($this->respuestaTool($tool, $args));
        $this->app->instance(GeminiService::class, $gemini);
    }

    private function respuestaTool(string $tool, array $args): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'functionCall' => [
                            'name' => $tool,
                            'args' => $args,
                        ],
                    ]],
                ],
            ]],
        ];
    }
}
