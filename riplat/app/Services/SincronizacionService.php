<?php

namespace App\Services;

use App\Models\Categoria;
use App\Models\Cuenta;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Datos que la PWA guarda en el dispositivo para funcionar sin conexion.
 *
 * La primera vez (o si el dispositivo no informa desde cuando tiene datos)
 * se envian todos los movimientos de la cuenta. Despues, solo los creados o
 * modificados desde la ultima sincronizacion. Los eliminados tambien viajan,
 * porque "eliminar" es dejarlos ANULADOS.
 */
class SincronizacionService
{
    /**
     * Margen para no perder cambios guardados en el mismo segundo en que se
     * respondio la sincronizacion anterior. Repetir algun movimiento no es
     * problema: el dispositivo los reemplaza por id.
     */
    private const MARGEN_SEGUNDOS = 5;

    public function __construct(
        private RuleEngineService $ruleEngineService
    ) {}

    public function obtenerCambios(User $user, Cuenta $cuenta, ?string $desde = null): array
    {
        // Se toma la hora antes de consultar: lo que cambie durante la
        // consulta entra en la proxima sincronizacion.
        $ahora = CarbonImmutable::now();

        $movimientos = $cuenta->movimientos()
            ->when($desde, function ($query) use ($desde) {
                $query->where(
                    'updated_at',
                    '>=',
                    CarbonImmutable::parse($desde)
                        ->setTimezone(config('app.timezone'))
                        ->subSeconds(self::MARGEN_SEGUNDOS)
                );
            })
            ->orderBy('id')
            ->get()
            ->map->paraSincronizacion()
            ->values()
            ->all();

        return [
            'servidor_hora' => $ahora->toIso8601String(),
            'completo' => $desde === null,
            'cuenta' => [
                'id' => $cuenta->id,
                'nombre' => $cuenta->nombre,
                'moneda' => $cuenta->moneda,
            ],
            'usuario' => [
                'username' => $user->username,
            ],
            'categorias' => Categoria::orderBy('nombre')
                ->get(['id', 'nombre', 'tipo'])
                ->toArray(),
            'saldo_minimo' => $this->ruleEngineService->obtenerSaldoMinimo($user->id),
            'movimientos' => $movimientos,
        ];
    }
}
