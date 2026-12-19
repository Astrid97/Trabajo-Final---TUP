<?php

namespace App\Repositories\Eloquent;

use App\Models\Movimiento;
use App\Repositories\Contracts\MovimientoRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class MovimientoRepository implements MovimientoRepositoryInterface
{
    public function crear(array $datos): Movimiento
    {
        return Movimiento::create($datos);
    }

    public function buscarPorId(int $id): ?Movimiento
    {
        return Movimiento::find($id);
    }

    public function buscarPorClientUuid(int $cuentaId, string $clientUuid): ?Movimiento
    {
        return Movimiento::where('cuenta_id', $cuentaId)
            ->where('client_uuid', $clientUuid)
            ->first();
    }

    public function actualizar(Movimiento $movimiento, array $datos): Movimiento
    {
        $movimiento->update($datos);
        return $movimiento->fresh();
    }

    public function listar(array $filtros = []): Collection
    {
        return Movimiento::query()
            ->when(!empty($filtros['cuenta_id']), function ($query) use ($filtros) {
                $query->where('cuenta_id', $filtros['cuenta_id']);
            })
            ->when(!empty($filtros['fecha_desde']), function ($query) use ($filtros) {
                $query->whereDate('fecha', '>=', $filtros['fecha_desde']);
            })
            ->when(!empty($filtros['fecha_hasta']), function ($query) use ($filtros) {
                $query->whereDate('fecha', '<=', $filtros['fecha_hasta']);
            })
            ->orderBy('fecha', 'desc')
            ->get();
    }
}