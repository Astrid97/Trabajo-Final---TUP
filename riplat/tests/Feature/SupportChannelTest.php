<?php

namespace Tests\Feature;

use App\Mail\ConsultaSoporteMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SupportChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_page_loads_and_displays_configured_contact_email(): void
    {
        config(['app.contact_email' => 'riplat.soporte@gmail.com']);

        $this->get(route('support.index'))
            ->assertOk()
            ->assertSee('Soporte de Riplat')
            ->assertSee('riplat.soporte@gmail.com');
    }

    public function test_guest_can_submit_support_inquiry_which_persists_and_sends_email(): void
    {
        Mail::fake();
        config(['app.contact_email' => 'riplat.soporte@gmail.com']);

        $response = $this->post(route('support.store'), [
            'email' => 'usuario@example.test',
            'asunto' => 'No puedo iniciar sesión',
            'mensaje' => 'Intenté ingresar con mi nickname y necesito ayuda.',
        ]);

        $response->assertRedirect(route('support.index'));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('consultas_soporte', [
            'user_id' => null,
            'email' => 'usuario@example.test',
            'asunto' => 'No puedo iniciar sesión',
            'estado' => 'PENDIENTE',
        ]);

        Mail::assertSent(ConsultaSoporteMail::class, function (ConsultaSoporteMail $mail): bool {
            return $mail->hasTo('riplat.soporte@gmail.com')
                && $mail->consulta->email === 'usuario@example.test';
        });
    }

    public function test_authenticated_user_support_inquiry_links_user_id(): void
    {
        Mail::fake();
        config(['app.contact_email' => 'riplat.soporte@gmail.com']);

        /** @var User $user */
        $user = User::factory()->create(['email' => 'astrid@example.test']);

        $this->actingAs($user)
            ->post(route('support.store'), [
                'email' => 'astrid@example.test',
                'asunto' => 'Consulta sobre saldo mínimo',
                'mensaje' => 'Quisiera saber cómo funciona la alerta de saldo mínimo.',
            ])
            ->assertRedirect(route('support.index'));

        $this->assertDatabaseHas('consultas_soporte', [
            'user_id' => $user->id,
            'email' => 'astrid@example.test',
            'asunto' => 'Consulta sobre saldo mínimo',
        ]);

        Mail::assertSent(ConsultaSoporteMail::class, 1);
    }

    public function test_support_inquiry_validates_required_fields(): void
    {
        Mail::fake();

        $this->from(route('support.index'))
            ->post(route('support.store'), [
                'email' => 'no-es-un-correo',
                'asunto' => '',
                'mensaje' => 'corto',
            ])
            ->assertRedirect(route('support.index'))
            ->assertSessionHasErrors(['email', 'asunto', 'mensaje']);

        Mail::assertNothingSent();
    }
}
