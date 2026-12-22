<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_home_renders_landing_page(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Riplat')
            ->assertSee(route('login'))
            ->assertSee(route('register'));
    }

    public function test_authenticated_home_redirects_to_dashboard(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $cuenta = $user->cuenta()->create([
            'nombre' => 'Cuenta principal',
            'moneda' => 'ARS',
        ]);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('dashboard.account', $cuenta->id));
    }
}
