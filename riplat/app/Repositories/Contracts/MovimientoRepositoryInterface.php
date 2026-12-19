<?php

namespace App\Repositories\Contracts;

use App\Models\Movimiento;
use Illuminate\Database\Eloquent\Collection;

interface MovimientoRepositoryInterface
{
    public function crear(array $datos): Movimiento;

    public function buscarPorId(int $id): ?Movimiento;

    public function buscarPorClientUuid(int $cuentaId, string $clientUuid): ?Movimiento;

    public function actualizar(Movimiento $movimiento, array $datos): Movimiento;

    public function listar(array $filtros = []): Collection;
}