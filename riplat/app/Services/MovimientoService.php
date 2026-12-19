<?php

namespace App\Services;

use App\Models\Movimiento;
use App\Repositories\Contracts\MovimientoRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class MovimientoService
{
    public function __construct(
        protected MovimientoRepositoryInterface $movimientoRepository
    ) {}

    /**
     * Registra un movimiento. Si llega un client_uuid ya usado en la cuenta
     * (reintento de la cola offline), devuelve el movimiento existente en
     * lugar de duplicarlo; wasRecentlyCreated indica si se creo uno nuevo.
     */
    public function registrarMovimiento(array $datos): Movimiento
    {
        $clientUuid = $datos['client_uuid'] ?? null;

        if ($clientUuid) {
            $existente = $this->movimientoRepository
                ->buscarPorClientUuid((int) $datos['cuenta_id'], $clientUuid);

            if ($existente) {
                return $existente;
            }
        }

        try {
            return DB::transaction(function () use ($datos) {

                $datos['fecha'] = $datos['fecha'] ?? now()->toDateString();

                $datos['estado'] = $datos['estado'] ?? 'CONFIRMADO';

                return $this->movimientoRepository->crear($datos);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Dos envios simultaneos con el mismo client_uuid: gana el primero.
            $existente = $clientUuid
                ? $this->movimientoRepository->buscarPorClientUuid((int) $datos['cuenta_id'], $clientUuid)
                : null;

            if (!$existente) {
                throw $exception;
            }

            return $existente;
        }
    }

    /**
     * "Eliminar" un movimiento lo deja ANULADO: deja de contar para el
     * saldo y los graficos, pero se conserva en el historial.
     */
    public function anularMovimiento(int $id): Movimiento
    {
        return $this->corregirMovimiento($id, ['estado' => 'ANULADO']);
    }

    public function corregirMovimiento(int $id, array $datos): Movimiento
    {
        return DB::transaction(function () use ($id, $datos) {
            $movimiento = $this->movimientoRepository->buscarPorId($id);

            if (!$movimiento) {
                throw new ModelNotFoundException("El movimiento con ID {$id} no fue encontrado.");
            }

            return $this->movimientoRepository->actualizar($movimiento, $datos);
        });
    }

    public function obtenerMovimientos(array $filtros = [])
    {
        return $this->movimientoRepository->listar($filtros);
    }
}