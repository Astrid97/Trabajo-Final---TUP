<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_messages_persist_across_page_reloads_and_are_isolated_per_account(): void
    {
        config([
            'services.gemini.key' => 'test-key',
            'services.gemini.models' => ['gemini-test'],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => '¡Hola! ¿En qué te ayudo hoy?']]]],
                ],
            ], 200),
        ]);

        /** @var User $user */
        $user = User::factory()->create();
        $cuenta = $user->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);

        /** @var User $otherUser */
        $otherUser = User::factory()->create();
        $otherCuenta = $otherUser->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);

        $this->actingAs($user)
            ->postJson(route('assistant.chat'), ['mensaje' => 'Hola Riplat'])
            ->assertOk()
            ->assertJson(['message' => '¡Hola! ¿En qué te ayudo hoy?']);

        $this->assertDatabaseHas('mensajes_chat', [
            'cuenta_id' => $cuenta->id,
            'rol' => 'user',
            'contenido' => 'Hola Riplat',
        ]);
        $this->assertDatabaseHas('mensajes_chat', [
            'cuenta_id' => $cuenta->id,
            'rol' => 'bot',
            'contenido' => '¡Hola! ¿En qué te ayudo hoy?',
        ]);

        $this->actingAs($user)
            ->get(route('assistant.index', $cuenta->id))
            ->assertOk()
            ->assertSee('Hola Riplat')
            ->assertSee('¡Hola! ¿En qué te ayudo hoy?');

        $this->actingAs($otherUser)
            ->get(route('assistant.index', $otherCuenta->id))
            ->assertOk()
            ->assertDontSee('Hola Riplat');
    }

    public function test_user_can_clear_their_own_chat_history(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $cuenta = $user->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);
        $cuenta->mensajesChat()->create(['rol' => 'user', 'contenido' => 'Mensaje viejo']);
        $cuenta->mensajesChat()->create(['rol' => 'bot', 'contenido' => 'Respuesta vieja']);

        $this->actingAs($user)
            ->deleteJson(route('assistant.clear'))
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        $this->assertDatabaseCount('mensajes_chat', 0);
    }

    public function test_chat_can_register_multiple_movements_in_a_single_message(): void
    {
        config([
            'services.gemini.key' => 'test-key',
            'services.gemini.models' => ['gemini-test'],
        ]);

        $supermercado = Categoria::create(['nombre' => 'Supermercado', 'tipo' => 'GASTO']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'functionCall' => [
                                        'name' => 'registrar_movimiento',
                                        'args' => [
                                            'tipo' => 'GASTO',
                                            'monto' => 13000,
                                            'categoria' => 'Supermercado',
                                            'descripcion' => 'Pollo',
                                        ],
                                    ],
                                ],
                                [
                                    'functionCall' => [
                                        'name' => 'registrar_movimiento',
                                        'args' => [
                                            'tipo' => 'GASTO',
                                            'monto' => 6500,
                                            'categoria' => 'Supermercado',
                                            'descripcion' => 'Verduras',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        /** @var User $user */
        $user = User::factory()->create();
        $cuenta = $user->cuenta()->create(['nombre' => 'Cuenta principal', 'moneda' => 'ARS']);

        $response = $this->actingAs($user)
            ->postJson(route('assistant.chat'), [
                'mensaje' => 'compré pollo por 13 mil y verduras por 6500',
            ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertStringContainsString('Registré 2 movimientos', (string) $response->json('message'));

        $this->assertDatabaseHas('movimientos', [
            'cuenta_id' => $cuenta->id,
            'categoria_id' => $supermercado->id,
            'tipo' => 'GASTO',
            'monto' => 13000,
            'descripcion' => 'Pollo',
        ]);

        $this->assertDatabaseHas('movimientos', [
            'cuenta_id' => $cuenta->id,
            'categoria_id' => $supermercado->id,
            'tipo' => 'GASTO',
            'monto' => 6500,
            'descripcion' => 'Verduras',
        ]);
    }
}
