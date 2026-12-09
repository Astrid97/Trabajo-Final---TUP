<?php

namespace App\Http\Controllers;

use App\Mail\ConsultaSoporteMail;
use App\Models\ConsultaSoporte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

class SupportController extends Controller
{
    public function index(): View
    {
        return view('support.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'asunto' => ['required', 'string', 'max:120'],
            'mensaje' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'email.required' => 'Ingresá un correo electrónico para que podamos responderte.',
            'email.email' => 'Ingresá un correo electrónico válido.',
            'asunto.required' => 'Indicá brevemente el motivo de tu consulta.',
            'asunto.max' => 'El asunto no puede superar los 120 caracteres.',
            'mensaje.required' => 'Contanos en qué podemos ayudarte.',
            'mensaje.min' => 'Escribí al menos 10 caracteres para que podamos entender tu consulta.',
            'mensaje.max' => 'El mensaje no puede superar los 2000 caracteres.',
        ]);

        $consulta = ConsultaSoporte::create([
            'user_id' => $request->user()?->id,
            'email' => $datos['email'],
            'asunto' => $datos['asunto'],
            'mensaje' => $datos['mensaje'],
            'estado' => 'PENDIENTE',
        ]);

        $contactEmail = (string) config('app.contact_email', '');

        if ($contactEmail !== '') {
            try {
                Mail::to($contactEmail)->send(new ConsultaSoporteMail($consulta));
            } catch (Throwable $e) {
                Log::warning('No se pudo enviar el correo de notificación de soporte', [
                    'consulta_id' => $consulta->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return redirect()
            ->route('support.index')
            ->with('status', 'Recibimos tu consulta. Te responderemos a la brevedad al correo indicado.');
    }
}
