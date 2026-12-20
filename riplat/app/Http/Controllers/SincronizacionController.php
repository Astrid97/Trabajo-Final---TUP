<?php

namespace App\Http\Controllers;

use App\Services\SincronizacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SincronizacionController extends Controller
{
    public function __construct(
        private SincronizacionService $sincronizacionService
    ) {}

    /**
     * Cambios de la cuenta para la base local de la PWA. Las modificaciones
     * hechas sin conexion no pasan por aca: el dispositivo las envia a las
     * rutas habituales (alta, edicion, eliminacion, saldo minimo).
     */
    public function index(Request $request, int $cuentaId): JsonResponse
    {
        $user = $request->user();
        $cuenta = $user->cuenta;
        abort_unless($cuenta && $cuenta->id === $cuentaId, 404);

        $datos = $request->validate([
            'desde' => ['nullable', 'date'],
        ]);

        return response()
            ->json($this->sincronizacionService->obtenerCambios(
                $user,
                $cuenta,
                $datos['desde'] ?? null
            ))
            ->header('Cache-Control', 'no-store, private');
    }
}
