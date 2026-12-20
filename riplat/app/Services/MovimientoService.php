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

    /**
     * Concurrencia optimista: el dispositivo informa la version del
     * movimiento que conocia al editarlo o eliminarlo (posiblemente sin
     * conexion). Si en el servidor cambio desde entonces hay conflicto.
     *
     * Politica de Riplat: gana el ultimo cambio (el que llega ahora) y se
     * avisa al usuario. No es conflicto si el movimiento ya tiene los
     * valores pedidos (p. ej. un reintento de un envio que si se aplico).
     */
    public function hayConflicto(Movimiento $actual, ?int $versionConocida, array $cambios = []): bool
    {
        if ($versionConocida === null || $versionConocida === (int) $actual->version) {
            return false;
        }

        if ($cambios === []) {
            return true;
        }

        foreach ($cambios as $campo => $valor) {
            $valorActual = match ($campo) {
                'monto' => (float) $actual->monto,
                'fecha' => $actual->fecha?->format('Y-m-d'),
                'categoria_id' => (int) $actual->categoria_id,
                default => $actual->{$campo},
            };

            $valorPedido = match ($campo) {
                'monto' => (float) $valor,
                'fecha' => $valor ? substr((string) $valor, 0, 10) : null,
                'categoria_id' => (int) $valor,
                default => $valor,
            };

            if ($valorActual !== $valorPedido) {
                return true;
            }
        }

        return false;
    }

    public function obtenerMovimientos(array $filtros = [])
    {
        return $this->movimientoRepository->listar($filtros);
    }
}