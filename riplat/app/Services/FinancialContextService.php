<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Movimiento;
use Carbon\Carbon;
use InvalidArgumentException;

class FinancialContextService
{
    public function __construct(
        private DashboardService $dashboardService,
        private RuleEngineService $ruleEngineService
    ) {
    }

    public function evaluarGasto(
        int $userId,
        int $cuentaId,
        float $monto,
        ?int $categoriaId = null
    ): array {
        if ($monto <= 0) {
            throw new InvalidArgumentException(
                'El monto debe ser mayor a cero.'
            );
        }

        $cuenta = Cuenta::where('id', $cuentaId)
            ->where('user_id', $userId)
            ->first();

        if (! $cuenta) {
            throw new InvalidArgumentException(
                'La cuenta no pertenece al usuario indicado.'
            );
        }

        $saldoActual = $this->dashboardService
            ->calcularSaldo($cuentaId);

        $saldoPosterior = $saldoActual - $monto;

        $evaluacion = $this->ruleEngineService
            ->evaluarSaldoMinimo($userId, $saldoPosterior);

        $evaluacionCategoria = $categoriaId !== null
            ? $this->ruleEngineService->evaluarLimiteCategoria(
                $userId,
                $cuentaId,
                $categoriaId,
                $monto
            )
            : ['aplica' => false];

        $evaluacionAhorro = $this->ruleEngineService
            ->evaluarAhorroObjetivo($userId, $saldoPosterior);

        return [
            'saldo_actual' => $saldoActual,
            'monto' => $monto,
            'saldo_posterior' => $saldoPosterior,
            'evaluacion' => $evaluacion,
            'limite_categoria' => $evaluacionCategoria,
            'ahorro_objetivo' => $evaluacionAhorro,
        ];
    }

    public function resumenMensual(
        int $userId,
        int $cuentaId,
        int $anio,
        int $mes
    ): array {
        $cuenta = Cuenta::where('id', $cuentaId)
            ->where('user_id', $userId)
            ->first();

        if (! $cuenta) {
            throw new InvalidArgumentException(
                'La cuenta no pertenece al usuario indicado.'
            );
        }

        $inicio = Carbon::createFromDate($anio, $mes, 1)->startOfMonth()->toDateString();
        $fin = Carbon::createFromDate($anio, $mes, 1)->endOfMonth()->toDateString();

        $base = Movimiento::where('cuenta_id', $cuentaId)
            ->where('estado', 'CONFIRMADO')
            ->whereDate('fecha', '>=', $inicio)
            ->whereDate('fecha', '<=', $fin);

        $ingresos = (float) (clone $base)->where('tipo', 'INGRESO')->sum('monto');
        $gastos = (float) (clone $base)->where('tipo', 'GASTO')->sum('monto');

        $topCategorias = (clone $base)
            ->where('tipo', 'GASTO')
            ->with('categoria:id,nombre')
            ->selectRaw('categoria_id, SUM(monto) as total')
            ->groupBy('categoria_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'categoria' => $row->categoria?->nombre ?? 'Sin categoría',
                'total' => (float) $row->total,
            ])
            ->values()
            ->all();

        return [
            'periodo' => sprintf('%04d-%02d', $anio, $mes),
            'anio' => $anio,
            'mes' => $mes,
            'ingresos' => $ingresos,
            'gastos' => $gastos,
            'balance_neto' => round($ingresos - $gastos, 2),
            'top_categorias' => $topCategorias,
        ];
    }
}