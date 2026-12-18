<?php

namespace App\Http\Controllers;

use App\Services\IA\AssistantService;
use App\Services\IA\ChatMovimientoActionService;
use App\Services\IA\GeminiApiException;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class AssistantController extends Controller
{
    public function __construct(
        private readonly AssistantService $assistantService,
        private readonly ChatMovimientoActionService $accionesMovimiento
    ) {}

    public function index(int $cuentaId): View
    {
        $cuenta = request()->user()->cuenta;
        abort_unless($cuenta && $cuenta->id === $cuentaId, 404);

        $mensajes = $cuenta->mensajesChat()
            ->latest('id')
            ->take(100)
            ->get()
            ->reverse()
            ->values();

        return view('assistant.index', [
            'cuentaId' => $cuenta->id,
            'mensajes' => $mensajes,
        ]);
    }

    public function chat(Request $request)
    {
        $request->validate([
            'mensaje' => 'required|string|max:255',
        ]);

        $cuenta = $request->user()->cuenta;

        if (! $cuenta) {
            return response()->json([
                'status' => 'error',
                'message' => 'No tienes una cuenta financiera configurada.',
            ], 403);
        }

        $mensajeUsuario = trim((string) $request->input('mensaje'));

        try {
            $resultado = $this->assistantService->processChat(
                $mensajeUsuario,
                $cuenta
            );

            $cuenta->mensajesChat()->create([
                'rol' => 'user',
                'contenido' => $mensajeUsuario,
            ]);

            $cuenta->mensajesChat()->create([
                'rol' => 'bot',
                'contenido' => (string) ($resultado['message'] ?? 'Recibí tu solicitud.'),
            ]);

            return response()->json($resultado);
        } catch (GeminiApiException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], $e->httpStatus >= 400 && $e->httpStatus < 600 ? $e->httpStatus : 502);
        } catch (Exception $e) {
            Log::error('Error en AssistantController@chat', [
                'error' => $e->getMessage(),
                'user_id' => $request->user()?->id,
                'cuenta_id' => $cuenta->id,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Hubo un error al procesar tu solicitud. Intentá nuevamente en unos minutos.',
            ], 500);
        }
    }

    public function clear(Request $request)
    {
        $cuenta = $request->user()->cuenta;

        if (! $cuenta) {
            return response()->json([
                'status' => 'error',
                'message' => 'No tienes una cuenta financiera configurada.',
            ], 403);
        }

        $cuenta->mensajesChat()->delete();
        $this->accionesMovimiento->cancelarPendiente($cuenta);

        return response()->json(['status' => 'ok']);
    }
}
