<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMovimientoRequest;
use App\Http\Requests\UpdateMovimientoRequest;
use App\Models\Categoria;
use App\Services\MovimientoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MovimientoController extends Controller
{
    public function __construct(
        private MovimientoService $movimientoService
    ) {}

    public function index(Request $request, int $cuentaId): View
    {
        $cuenta = $request->user()->cuenta;
        abort_unless($cuenta && $cuenta->id === $cuentaId, 404);

        $filtros = $request->validate([
            'fecha_desde' => ['nullable', 'date'],
            'fecha_hasta' => ['nullable', 'date', 'after_or_equal:fecha_desde'],
        ]);

        $movimientos = $this->movimientoService->obtenerMovimientos(
            array_merge($filtros, ['cuenta_id' => $cuenta->id])
        )->load('categoria');

        $categorias = Categoria::orderBy('nombre')
            ->get();

        return view('movimientos.index', [
            'movimientos' => $movimientos,
            'categorias' => $categorias,
            'cuentaId' => $cuentaId,
            'periodos' => $this->periodosFiltro(),
        ]);
    }

    /**
     * Atajos del filtro por fechas. El navegador los recalcula con la fecha
     * del dispositivo (resources/js/date-filter.js), asi que tienen que
     * coincidir con los de alla.
     */
    private function periodosFiltro(): array
    {
        $hoy = now();

        return [
            'todos' => [
                'etiqueta' => 'Todos',
                'desde' => null,
                'hasta' => null,
            ],
            'este-mes' => [
                'etiqueta' => 'Este mes',
                'desde' => $hoy->copy()->startOfMonth()->toDateString(),
                'hasta' => $hoy->copy()->endOfMonth()->toDateString(),
            ],
            'mes-pasado' => [
                'etiqueta' => 'Mes pasado',
                'desde' => $hoy->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                'hasta' => $hoy->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'ultimos-7' => [
                'etiqueta' => 'Últimos 7 días',
                'desde' => $hoy->copy()->subDays(6)->toDateString(),
                'hasta' => $hoy->toDateString(),
            ],
        ];
    }

    public function store(StoreMovimientoRequest $request)
    {
        $cuenta = $request->user()->cuenta;
        abort_unless($cuenta, 403);

        $movimiento = $this->movimientoService
            ->registrarMovimiento(
                array_merge($request->validated(), [
                    'cuenta_id' => $cuenta->id,
                ])
            );

        if ($request->expectsJson()) {
            $creado = $movimiento->wasRecentlyCreated;

            return response()->json([
                'status' => 'success',
                'message' => $creado
                    ? 'Movimiento registrado con éxito.'
                    : 'El movimiento ya estaba registrado.',
                'duplicado' => !$creado,
                'data' => $movimiento,
            ], $creado ? Response::HTTP_CREATED : Response::HTTP_OK);
        }

        return redirect()
            ->route(
                'movimientos.index',
                $movimiento->cuenta_id
            )
            ->with(
                'success',
                'Movimiento registrado con éxito.'
            );
    }

    public function destroy(Request $request, int $id)
    {
        $cuenta = $request->user()->cuenta;
        abort_unless($cuenta, 403);
        $movimiento = $cuenta->movimientos()->findOrFail($id);

        $datos = $request->validate([
            'version' => ['sometimes', 'integer', 'min:1'],
        ]);

        $yaAnulado = $movimiento->estado === 'ANULADO';

        // Eliminar un movimiento que se modifico desde otro dispositivo
        // despues de que este lo viera: se elimina igual y se avisa.
        $conflicto = ! $yaAnulado && $this->movimientoService->hayConflicto(
            $movimiento,
            isset($datos['version']) ? (int) $datos['version'] : null
        );

        if (! $yaAnulado) {
            $movimiento = $this->movimientoService->anularMovimiento($id);
        }

        $mensaje = $yaAnulado
            ? 'Ese movimiento ya estaba eliminado.'
            : 'Movimiento eliminado. Ya no cuenta para tu saldo.';

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $mensaje,
                'conflicto' => $conflicto,
                'data' => $movimiento,
            ]);
        }

        return redirect()
            ->route('movimientos.index', $cuenta->id)
            ->with('success', $mensaje);
    }

    public function update(
        UpdateMovimientoRequest $request,
        int $id
    ): JsonResponse {
        $cuenta = $request->user()->cuenta;
        abort_unless($cuenta, 403);
        $actual = $cuenta->movimientos()->findOrFail($id);
        $datos = $request->validated();

        if ($actual->estado === 'ANULADO') {
            throw ValidationException::withMessages([
                'estado' => 'Un movimiento anulado no se puede editar.',
            ]);
        }

        // La categoría tiene que corresponder al tipo que va a quedar.
        $tipoFinal = $datos['tipo'] ?? $actual->tipo;
        $categoriaFinal = Categoria::find($datos['categoria_id'] ?? $actual->categoria_id);

        if ($categoriaFinal && $categoriaFinal->tipo !== $tipoFinal) {
            throw ValidationException::withMessages([
                'categoria_id' => "La categoría {$categoriaFinal->nombre} no corresponde a un "
                    .($tipoFinal === 'INGRESO' ? 'ingreso' : 'gasto').'.',
            ]);
        }

        $versionConocida = isset($datos['version']) ? (int) $datos['version'] : null;
        unset($datos['version']);

        // Gana el ultimo cambio; si el movimiento se habia modificado desde
        // otro lado, la respuesta lo indica para avisar al usuario.
        $conflicto = $this->movimientoService->hayConflicto($actual, $versionConocida, $datos);

        $movimiento = $this->movimientoService
            ->corregirMovimiento(
                $id,
                $datos
            );

        return response()->json([
            'status' => 'success',
            'message' => 'Movimiento actualizado con éxito.',
            'conflicto' => $conflicto,
            'data' => $movimiento,
        ]);
    }
}