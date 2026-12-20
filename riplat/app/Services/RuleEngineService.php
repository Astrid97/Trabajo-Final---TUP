<?php

namespace App\Services;

use App\Models\Movimiento;
use App\Models\ReglaFinanciera;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RuleEngineService
{
    public function obtenerSaldoMinimo(int $userId): ?float
    {
        $regla = ReglaFinanciera::where('user_id', $userId)
            ->where('tipo', 'SALDO_MINIMO')
            ->whereNull('categoria_id')
            ->where('activa', true)
            ->orderByDesc('id')
            ->first();

        return $regla ? (float) $regla->valor : null;
    }

    public function configurarSaldoMinimo(int $userId, float $valor): ReglaFinanciera
    {
        return DB::transaction(function () use ($userId, $valor): ReglaFinanciera {
            $reglas = ReglaFinanciera::where('user_id', $userId)
                ->where('tipo', 'SALDO_MINIMO')
                ->whereNull('categoria_id');

            $regla = (clone $reglas)->orderByDesc('id')->first();

            if ($regla) {
                $regla->valor = $valor;
                $regla->activa = true;
                $regla->save();
            } else {
                $regla = ReglaFinanciera::create([
                    'user_id' => $userId,
                    'categoria_id' => null,
                    'tipo' => 'SALDO_MINIMO',
                    'valor' => $valor,
                    'activa' => true,
                ]);
            }

            $reglas->where('id', '!=', $regla->id)
                ->update(['activa' => false]);

            return $regla;
        });
    }

    public function evaluarSaldoMinimo(
        int $userId,
        float $saldoPosterior
    ): array {
        $saldoMinimo = $this->obtenerSaldoMinimo($userId);

        if ($saldoMinimo === null) {
            return [
                'aplica' => false,
                'saldo_minimo' => null,
                'cumple' => null,
                'diferencia' => null,
            ];
        }

        $diferencia = $saldoPosterior - $saldoMinimo;

        return [
            'aplica' => true,
            'saldo_minimo' => $saldoMinimo,
            'cumple' => $saldoPosterior >= $saldoMinimo,
            'diferencia' => $diferencia,
        ];
    }

    public function obtenerLimiteCategoria(int $userId, int $categoriaId): ?ReglaFinanciera
    {
        return ReglaFinanciera::where('user_id', $userId)
            ->where('tipo', 'LIMITE_CATEGORIA')
            ->where('categoria_id', $categoriaId)
            ->where('activa', true)
            ->orderByDesc('id')
            ->first();
    }

    public function evaluarLimiteCategoria(
        int $userId,
        int $cuentaId,
        int $categoriaId,
        float $montoNuevo = 0.0,
        ?string $desde = null,
        ?string $hasta = null
    ): array {
        $regla = $this->obtenerLimiteCategoria($userId, $categoriaId);

        if (! $regla) {
            return [
                'aplica' => false,
                'limite' => null,
                'gastado' => null,
                'restante' => null,
                'cumple' => null,
                'excedido' => null,
                'porcentaje' => null,
            ];
        }

        $inicio = $desde ?? now()->startOfMonth()->toDateString();
        $fin = $hasta ?? now()->endOfMonth()->toDateString();
        $limite = (float) $regla->valor;

        $gastadoActual = (float) Movimiento::where('cuenta_id', $cuentaId)
            ->where('categoria_id', $categoriaId)
            ->where('tipo', 'GASTO')
            ->where('estado', 'CONFIRMADO')
            ->whereDate('fecha', '>=', $inicio)
            ->whereDate('fecha', '<=', $fin)
            ->sum('monto');

        $gastadoProyectado = $gastadoActual + $montoNuevo;
        $restante = $limite - $gastadoProyectado;
        $porcentaje = $limite > 0 ? round(($gastadoProyectado / $limite) * 100, 2) : 0.0;

        return [
            'aplica' => true,
            'limite' => $limite,
            'gastado' => $gastadoProyectado,
            'restante' => max(0.0, round($restante, 2)),
            'cumple' => $gastadoProyectado <= $limite,
            'excedido' => $gastadoProyectado > $limite,
            'porcentaje' => $porcentaje,
        ];
    }

    public function obtenerAhorroObjetivo(int $userId): ?ReglaFinanciera
    {
        return ReglaFinanciera::where('user_id', $userId)
            ->where('tipo', 'AHORRO_OBJETIVO')
            ->where('activa', true)
            ->orderByDesc('id')
            ->first();
    }

    public function evaluarAhorroObjetivo(int $userId, float $saldoActual): array
    {
        $regla = $this->obtenerAhorroObjetivo($userId);

        if (! $regla) {
            return [
                'aplica' => false,
                'objetivo' => null,
                'acumulado' => null,
                'faltante' => null,
                'progreso' => null,
                'cumple' => null,
                'fecha_objetivo' => null,
                'dias_restantes' => null,
                'aporte_diario_necesario' => null,
            ];
        }

        $objetivo = (float) $regla->valor;
        $faltante = max(0.0, round($objetivo - $saldoActual, 2));
        $progreso = $objetivo > 0
            ? min(100.0, round((max(0.0, $saldoActual) / $objetivo) * 100, 2))
            : 0.0;

        $diasRestantes = null;
        $aporteDiarioNecesario = null;

        if ($regla->fecha_objetivo) {
            $hoy = Carbon::today();
            $fechaMeta = Carbon::parse($regla->fecha_objetivo)->startOfDay();
            $diasRestantes = $hoy->diffInDays($fechaMeta, false);

            if ($faltante > 0 && $diasRestantes > 0) {
                $aporteDiarioNecesario = round($faltante / $diasRestantes, 2);
            } elseif ($faltante === 0.0) {
                $aporteDiarioNecesario = 0.0;
            }
        }

        return [
            'aplica' => true,
            'objetivo' => $objetivo,
            'acumulado' => $saldoActual,
            'faltante' => $faltante,
            'progreso' => $progreso,
            'cumple' => $saldoActual >= $objetivo,
            'fecha_objetivo' => $regla->fecha_objetivo?->toDateString(),
            'dias_restantes' => $diasRestantes,
            'aporte_diario_necesario' => $aporteDiarioNecesario,
        ];
    }
}
