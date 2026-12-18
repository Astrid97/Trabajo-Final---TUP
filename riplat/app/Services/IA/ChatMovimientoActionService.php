<?php

namespace App\Services\IA;

use App\Models\Categoria;
use App\Models\Cuenta;
use App\Models\Movimiento;
use App\Services\MovimientoService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Modificación y anulación de movimientos desde el chat.
 *
 * Gemini solo interpreta la intención y devuelve criterios de búsqueda;
 * el backend busca el movimiento dentro de la cuenta del usuario (nunca
 * confía en un ID que venga del modelo) y pide confirmación antes de
 * aplicar el cambio. La acción queda pendiente en caché unos minutos y la
 * respuesta del usuario ("sí", "no" o el número de la opción) se resuelve
 * sin volver a consultar a Gemini.
 *
 * "Eliminar" un movimiento lo deja en estado ANULADO: sale del saldo y de
 * los gráficos pero se conserva en el historial.
 */
class ChatMovimientoActionService
{
    private const TTL_MINUTOS = 10;

    private const MAX_OPCIONES = 5;

    public const ACCION_MODIFICAR = 'modificar';

    public const ACCION_ANULAR = 'anular';

    public function __construct(
        private readonly MovimientoService $movimientoService
    ) {}

    /**
     * Si hay una acción esperando respuesta, intenta resolverla con el
     * mensaje del usuario. Devuelve null cuando el mensaje no responde a la
     * acción pendiente (en ese caso se descarta y el chat sigue normal).
     */
    public function resolverPendiente(string $mensaje, Cuenta $cuenta): ?array
    {
        $pendiente = Cache::get($this->cacheKey($cuenta));

        if (! is_array($pendiente)) {
            return null;
        }

        $texto = $this->normalizar($mensaje);

        if ($this->esCancelacion($texto)) {
            $this->olvidarPendiente($cuenta);

            return [
                'status' => 'info',
                'message' => 'Listo, no hice ningún cambio.',
            ];
        }

        if ($pendiente['etapa'] === 'seleccion') {
            $opcion = $this->numeroElegido($texto);

            if ($opcion !== null && isset($pendiente['candidatos'][$opcion - 1])) {
                $pendiente['movimiento_id'] = $pendiente['candidatos'][$opcion - 1];

                return $this->ejecutar($pendiente, $cuenta);
            }

            if ($opcion !== null || $this->esConfirmacion($texto)) {
                return [
                    'status' => 'info',
                    'message' => 'Esa opción no está en la lista. Respondé con un número del 1 al '
                        .count($pendiente['candidatos']).' o escribí "cancelar".',
                    'acciones' => $this->accionesSeleccion(count($pendiente['candidatos'])),
                ];
            }
        }

        if ($pendiente['etapa'] === 'confirmacion' && $this->esConfirmacion($texto)) {
            return $this->ejecutar($pendiente, $cuenta);
        }

        // El usuario cambió de tema: se descarta la acción pendiente.
        $this->olvidarPendiente($cuenta);

        return null;
    }

    public function cancelarPendiente(Cuenta $cuenta): void
    {
        $this->olvidarPendiente($cuenta);
    }

    public function solicitarModificacion(array $args, Cuenta $cuenta): array
    {
        $cambios = $this->validarCambios($args);

        if (isset($cambios['error'])) {
            return ['status' => 'info', 'message' => $cambios['error']];
        }

        return $this->prepararAccion(self::ACCION_MODIFICAR, $args, $cambios, $cuenta);
    }

    public function solicitarAnulacion(array $args, Cuenta $cuenta): array
    {
        return $this->prepararAccion(self::ACCION_ANULAR, $args, [], $cuenta);
    }

    private function prepararAccion(string $accion, array $args, array $cambios, Cuenta $cuenta): array
    {
        $candidatos = $this->buscarCandidatos($args, $cuenta);

        if ($candidatos->isEmpty()) {
            $this->olvidarPendiente($cuenta);

            return [
                'status' => 'info',
                'message' => 'No encontré ningún movimiento confirmado que coincida. '
                    .'Contame algún dato más, como la descripción, el monto o la fecha.',
            ];
        }

        if ($candidatos->count() === 1) {
            $movimiento = $candidatos->first();

            if ($accion === self::ACCION_MODIFICAR) {
                $error = $this->validarCambiosContraMovimiento($cambios, $movimiento);

                if ($error) {
                    return ['status' => 'info', 'message' => $error];
                }
            }

            $this->guardarPendiente($cuenta, [
                'etapa' => 'confirmacion',
                'accion' => $accion,
                'movimiento_id' => $movimiento->id,
                'cambios' => $cambios,
            ]);

            return [
                'status' => 'confirmacion',
                'message' => $this->preguntaConfirmacion($accion, $movimiento, $cambios),
                'acciones' => [
                    ['label' => 'Confirmar', 'mensaje' => 'Sí'],
                    ['label' => 'Cancelar', 'mensaje' => 'No'],
                ],
            ];
        }

        $opciones = $candidatos->take(self::MAX_OPCIONES)->values();

        $this->guardarPendiente($cuenta, [
            'etapa' => 'seleccion',
            'accion' => $accion,
            'candidatos' => $opciones->pluck('id')->all(),
            'cambios' => $cambios,
        ]);

        $verbo = $accion === self::ACCION_ANULAR ? 'eliminar' : 'modificar';
        $lista = $opciones
            ->map(fn (Movimiento $m, int $i) => ($i + 1).'. '.$this->describir($m))
            ->implode("\n");

        $extra = $candidatos->count() > self::MAX_OPCIONES
            ? "\nHay más coincidencias; si no está en la lista, dame más detalles."
            : '';

        return [
            'status' => 'seleccion',
            'message' => "Encontré varios movimientos. ¿Cuál querés {$verbo}?\n{$lista}{$extra}\n"
                .'Respondé con el número o escribí "cancelar".',
            'acciones' => $this->accionesSeleccion($opciones->count()),
        ];
    }

    private function ejecutar(array $pendiente, Cuenta $cuenta): array
    {
        $this->olvidarPendiente($cuenta);

        // Se vuelve a validar contra la base: el movimiento pudo cambiar
        // mientras la acción esperaba confirmación.
        $movimiento = $cuenta->movimientos()
            ->with('categoria')
            ->where('estado', 'CONFIRMADO')
            ->find($pendiente['movimiento_id']);

        if (! $movimiento) {
            return [
                'status' => 'info',
                'message' => 'Ese movimiento ya no está disponible (puede que se haya modificado o anulado). No hice cambios.',
            ];
        }

        if ($pendiente['accion'] === self::ACCION_ANULAR) {
            $this->movimientoService->corregirMovimiento($movimiento->id, ['estado' => 'ANULADO']);

            return [
                'status' => 'success',
                'message' => 'Listo, eliminé '.$this->describir($movimiento)
                    .'. Ya no cuenta para tu saldo; lo vas a ver como "Anulado" en tu historial.',
                'movimiento_id' => $movimiento->id,
            ];
        }

        $error = $this->validarCambiosContraMovimiento($pendiente['cambios'], $movimiento);

        if ($error) {
            return ['status' => 'info', 'message' => $error.' No hice cambios.'];
        }

        $actualizado = $this->movimientoService->corregirMovimiento(
            $movimiento->id,
            $pendiente['cambios']
        );
        $actualizado->load('categoria');

        return [
            'status' => 'success',
            'message' => 'Listo, actualicé el movimiento. Ahora quedó así: '.$this->describir($actualizado).'.',
            'movimiento' => $actualizado,
        ];
    }

    /**
     * Busca movimientos confirmados de la cuenta según los criterios que
     * interpretó Gemini, del más reciente al más antiguo.
     */
    private function buscarCandidatos(array $args, Cuenta $cuenta): Collection
    {
        $query = $cuenta->movimientos()
            ->with('categoria')
            ->where('estado', 'CONFIRMADO')
            ->orderByDesc('fecha')
            ->orderByDesc('id');

        if (in_array($args['tipo'] ?? null, ['INGRESO', 'GASTO'], true)) {
            $query->where('tipo', $args['tipo']);
        }

        if (! empty($args['categoria'])) {
            $query->whereHas('categoria', fn ($q) => $q->where('nombre', $args['categoria']));
        }

        if (isset($args['monto']) && is_numeric($args['monto']) && (float) $args['monto'] > 0) {
            $query->where('monto', (float) $args['monto']);
        }

        if (! empty($args['fecha']) && ($fecha = $this->parsearFecha($args['fecha']))) {
            $query->whereDate('fecha', $fecha->toDateString());
        }

        if (! empty($args['descripcion'])) {
            $termino = '%'.str_replace(['%', '_'], '', trim((string) $args['descripcion'])).'%';
            $query->where(function ($q) use ($termino) {
                $q->where('descripcion', 'like', $termino)
                    ->orWhereHas('categoria', fn ($c) => $c->where('nombre', 'like', $termino));
            });
        }

        if (! empty($args['ultimo'])) {
            return $query->limit(1)->get();
        }

        return $query->limit(self::MAX_OPCIONES + 1)->get();
    }

    /**
     * Arma el array de cambios a partir de los argumentos de Gemini.
     */
    private function validarCambios(array $args): array
    {
        $cambios = [];

        if (array_key_exists('nuevo_monto', $args) && $args['nuevo_monto'] !== null) {
            if (! is_numeric($args['nuevo_monto']) || (float) $args['nuevo_monto'] <= 0) {
                return ['error' => 'El nuevo monto tiene que ser un número mayor a cero.'];
            }

            $cambios['monto'] = round((float) $args['nuevo_monto'], 2);
        }

        if (! empty($args['nueva_categoria'])) {
            $categoria = Categoria::where('nombre', $args['nueva_categoria'])->first();

            if (! $categoria) {
                return ['error' => "No reconocí la categoría '{$args['nueva_categoria']}'."];
            }

            $cambios['categoria_id'] = $categoria->id;
        }

        if (array_key_exists('nueva_descripcion', $args) && $args['nueva_descripcion'] !== null) {
            $descripcion = trim((string) $args['nueva_descripcion']);
            $cambios['descripcion'] = $descripcion === '' ? null : Str::limit($descripcion, 255, '');
        }

        if (! empty($args['nueva_fecha'])) {
            $fecha = $this->parsearFecha($args['nueva_fecha']);

            if (! $fecha) {
                return ['error' => 'No pude interpretar la nueva fecha. Decímela, por ejemplo, como 15/12/2026.'];
            }

            if ($fecha->isAfter(Carbon::today())) {
                return ['error' => 'La nueva fecha no puede ser futura.'];
            }

            $cambios['fecha'] = $fecha->toDateString();
        }

        if ($cambios === []) {
            return ['error' => 'Decime qué querés cambiar del movimiento: el monto, la categoría, la descripción o la fecha.'];
        }

        return $cambios;
    }

    private function validarCambiosContraMovimiento(array $cambios, Movimiento $movimiento): ?string
    {
        if (isset($cambios['categoria_id'])) {
            $categoria = Categoria::find($cambios['categoria_id']);

            if ($categoria && $categoria->tipo !== $movimiento->tipo) {
                $tipo = strtolower($movimiento->tipo);

                return "La categoría '{$categoria->nombre}' es de tipo {$categoria->tipo} y ese movimiento es un {$tipo}. "
                    .'Si el tipo estaba mal, eliminalo y registralo de nuevo.';
            }
        }

        return null;
    }

    private function preguntaConfirmacion(string $accion, Movimiento $movimiento, array $cambios): string
    {
        if ($accion === self::ACCION_ANULAR) {
            return '¿Confirmás que querés eliminar '.$this->describir($movimiento).'?';
        }

        $detalle = [];

        if (isset($cambios['monto'])) {
            $detalle[] = 'monto: '.$this->dinero((float) $movimiento->monto).' → '.$this->dinero((float) $cambios['monto']);
        }

        if (isset($cambios['categoria_id'])) {
            $nueva = Categoria::find($cambios['categoria_id'])?->nombre;
            $detalle[] = 'categoría: '.$movimiento->categoria->nombre.' → '.$nueva;
        }

        if (array_key_exists('descripcion', $cambios)) {
            $detalle[] = 'descripción: "'.($movimiento->descripcion ?? 'sin descripción').'" → "'
                .($cambios['descripcion'] ?? 'sin descripción').'"';
        }

        if (isset($cambios['fecha'])) {
            $detalle[] = 'fecha: '.$movimiento->fecha->format('d/m/Y').' → '
                .Carbon::parse($cambios['fecha'])->format('d/m/Y');
        }

        return 'Voy a modificar '.$this->describir($movimiento).".\n"
            .'Cambios: '.implode('; ', $detalle).".\n¿Confirmás?";
    }

    private function describir(Movimiento $movimiento): string
    {
        $tipo = $movimiento->tipo === 'INGRESO' ? 'el ingreso' : 'el gasto';
        $texto = $tipo.' de '.$this->dinero((float) $movimiento->monto)
            .' en '.$movimiento->categoria->nombre;

        if ($movimiento->descripcion) {
            $texto .= ' ("'.$movimiento->descripcion.'")';
        }

        return $texto.' del '.$movimiento->fecha->format('d/m/Y');
    }

    private function accionesSeleccion(int $cantidad): array
    {
        $acciones = [];

        for ($i = 1; $i <= $cantidad; $i++) {
            $acciones[] = ['label' => (string) $i, 'mensaje' => (string) $i];
        }

        $acciones[] = ['label' => 'Cancelar', 'mensaje' => 'Cancelar'];

        return $acciones;
    }

    private function parsearFecha(mixed $valor): ?Carbon
    {
        $valor = trim((string) $valor);

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $formato) {
            try {
                $fecha = Carbon::createFromFormat('!'.$formato, $valor);

                if ($fecha && $fecha->format($formato) === $valor) {
                    return $fecha;
                }
            } catch (\Throwable) {
                // Se prueba el siguiente formato.
            }
        }

        return null;
    }

    private function normalizar(string $texto): string
    {
        $texto = Str::lower(Str::ascii(trim($texto)));
        $texto = preg_replace('/[^a-z0-9 ]+/', ' ', $texto);

        return trim(preg_replace('/\s+/', ' ', $texto));
    }

    private function esConfirmacion(string $texto): bool
    {
        return (bool) preg_match(
            '/^(si|s|dale|ok|okay|okey|confirmo|confirmar|confirmado|de una|hacelo|correcto|exacto|perfecto)( (dale|confirmo|hacelo|por favor|porfa|gracias|si))*$/',
            $texto
        );
    }

    private function esCancelacion(string $texto): bool
    {
        return (bool) preg_match(
            '/^(no|cancelar|cancela|cancelalo|mejor no|dejalo|deja|nada|olvidalo|no gracias)( (gracias|dejalo|mejor no|no))*$/',
            $texto
        );
    }

    private function numeroElegido(string $texto): ?int
    {
        if (preg_match('/^(?:el |la |opcion |numero )*(\d{1,2})$/', $texto, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function dinero(float $monto): string
    {
        return '$ '.number_format($monto, 0, ',', '.');
    }

    private function cacheKey(Cuenta $cuenta): string
    {
        return 'chat:accion-pendiente:'.$cuenta->id;
    }

    private function guardarPendiente(Cuenta $cuenta, array $pendiente): void
    {
        Cache::put($this->cacheKey($cuenta), $pendiente, now()->addMinutes(self::TTL_MINUTOS));
    }

    private function olvidarPendiente(Cuenta $cuenta): void
    {
        Cache::forget($this->cacheKey($cuenta));
    }
}
