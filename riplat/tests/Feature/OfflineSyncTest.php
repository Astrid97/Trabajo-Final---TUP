<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineSyncTest extends TestCase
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

    private function categoria(): Categoria
    {
        return Categoria::firstOrCreate(
            ['nombre' => 'Supermercado'],
            ['tipo' => 'GASTO']
        );
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'tipo' => 'GASTO',
            'categoria_id' => $this->categoria()->id,
            'monto' => 1500,
            'fecha' => '2026-12-17',
            'descripcion' => 'Compra sin conexión',
        ], $overrides);
    }

    public function test_queued_movement_is_registered_once_even_if_sent_twice(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $uuid = (string) Str::uuid();

        $this->actingAs($user)
            ->postJson(route('movimientos.store'), $this->payload(['client_uuid' => $uuid]))
            ->assertCreated()
            ->assertJsonPath('duplicado', false);

        $this->postJson(route('movimientos.store'), $this->payload(['client_uuid' => $uuid]))
            ->assertOk()
            ->assertJsonPath('duplicado', true);

        $this->assertSame(1, $cuenta->movimientos()->count());
        $this->assertDatabaseHas('movimientos', [
            'cuenta_id' => $cuenta->id,
            'client_uuid' => $uuid,
            'descripcion' => 'Compra sin conexión',
        ]);
    }

    public function test_queued_movement_keeps_the_date_it_was_loaded_offline(): void
    {
        [$user, $cuenta] = $this->userWithAccount();

        $this->actingAs($user)
            ->postJson(route('movimientos.store'), $this->payload([
                'client_uuid' => (string) Str::uuid(),
                'fecha' => '2026-12-01',
            ]))
            ->assertCreated();

        $this->assertSame(
            '2026-12-01',
            $cuenta->movimientos()->first()->fecha->toDateString()
        );
    }

    public function test_same_client_uuid_in_another_account_does_not_reuse_foreign_movement(): void
    {
        [$owner, $ownerAccount] = $this->userWithAccount();
        [$other, $otherAccount] = $this->userWithAccount();
        $uuid = (string) Str::uuid();

        $this->actingAs($owner)
            ->postJson(route('movimientos.store'), $this->payload(['client_uuid' => $uuid]))
            ->assertCreated();

        $this->actingAs($other)
            ->postJson(route('movimientos.store'), $this->payload([
                'client_uuid' => $uuid,
                'monto' => 99,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.cuenta_id', $otherAccount->id);

        $this->assertSame(1, $ownerAccount->movimientos()->count());
        $this->assertSame(1, $otherAccount->movimientos()->count());
    }

    public function test_invalid_client_uuid_is_rejected(): void
    {
        [$user] = $this->userWithAccount();

        $this->actingAs($user)
            ->postJson(route('movimientos.store'), $this->payload(['client_uuid' => 'no-es-un-uuid']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');
    }

    public function test_movements_without_client_uuid_keep_working(): void
    {
        [$user, $cuenta] = $this->userWithAccount();

        $this->actingAs($user)
            ->postJson(route('movimientos.store'), $this->payload())
            ->assertCreated();
        $this->postJson(route('movimientos.store'), $this->payload())
            ->assertCreated();

        $this->assertSame(2, $cuenta->movimientos()->count());
    }

    public function test_layout_exposes_only_minimal_offline_context(): void
    {
        [$user, $cuenta] = $this->userWithAccount();
        $categoria = $this->categoria();
        $cuenta->movimientos()->create([
            'categoria_id' => $categoria->id,
            'tipo' => 'GASTO',
            'monto' => 123456,
            'fecha' => '2026-12-10',
            'descripcion' => 'Dato privado',
        ]);

        $html = $this->actingAs($user)
            ->get(route('dashboard.account', $cuenta->id))
            ->assertOk()
            ->assertSee('offline-queue.js', false)
            ->getContent();

        preg_match(
            '/<script type="application\/json" id="riplat-offline-context">(.*?)<\/script>/s',
            $html,
            $matches
        );

        $this->assertNotEmpty($matches, 'El layout debe incluir el contexto offline.');

        $context = json_decode($matches[1], true);

        $this->assertSame($cuenta->id, $context['cuentaId']);
        $this->assertSame(['cuentaId', 'categorias'], array_keys($context));
        $this->assertSame(
            ['id' => $categoria->id, 'nombre' => 'Supermercado', 'tipo' => 'GASTO'],
            $context['categorias'][0]
        );
        $this->assertStringNotContainsString('Dato privado', $matches[1]);

        $this->get(route('movimientos.index', $cuenta->id))
            ->assertOk()
            ->assertSee('id="pending-movements"', false)
            ->assertSee('name="client_uuid"', false);
    }

    public function test_service_worker_precaches_queue_and_only_caches_app_pages(): void
    {
        $serviceWorker = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("'/offline-queue.js'", $serviceWorker);
        $this->assertStringContainsString("addEventListener('sync'", $serviceWorker);
        $this->assertStringContainsString("'riplat-sync-movimientos'", $serviceWorker);

        // Modo offline-first: guarda las pantallas de la app (los datos los
        // pone la base local), pero nunca respuestas de la API ni endpoints
        // financieros, ni el login al que redirige una sesion vencida.
        $this->assertStringContainsString('(dashboard|movimientos|chat-ia|perfil)', $serviceWorker);
        $this->assertStringContainsString('!response.redirected', $serviceWorker);

        foreach (["'/api/", "'/financial-context", "'/login", "'/logout"] as $privatePath) {
            $this->assertStringNotContainsString($privatePath, $serviceWorker);
        }

        $this->assertFileExists(public_path('offline-queue.js'));
        $this->assertStringContainsString('/offline-queue.js', file_get_contents(public_path('offline.html')));
    }
}
