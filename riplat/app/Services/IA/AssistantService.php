<?php

namespace App\Services\IA;

use App\Models\Categoria;
use App\Models\Cuenta;
use App\Services\FinancialContextService;
use App\Services\MovimientoService;
use App\Services\RuleEngineService;
use Carbon\Carbon;

class AssistantService
{
    public function __construct(
        private readonly GeminiService $gemini,
        private readonly MovimientoService $movimientoService,
        private readonly FinancialContextService $financialContextService,
        private readonly RuleEngineService $ruleEngineService,
        private readonly ChatMovimientoActionService $accionesMovimiento
    ) {}

    public function processChat(string $prompt, Cuenta $cuenta)
    {
        // Respuesta a una modificación/eliminación que espera confirmación
        // ("sí", "no" o el número de una opción): se resuelve sin Gemini.
        $respuestaPendiente = $this->accionesMovimiento->resolverPendiente($prompt, $cuenta);

        if ($respuestaPendiente !== null) {
            return $respuestaPendiente;
        }

        $categoriasValidas = Categoria::pluck('nombre')->toArray();
        $hoy = Carbon::now();

        $criteriosBusqueda = [
            'tipo' => [
                'type' => 'STRING',
                'enum' => ['INGRESO', 'GASTO'],
                'description' => 'Tipo del movimiento a buscar, si el usuario lo indica.',
            ],
            'categoria' => [
                'type' => 'STRING',
                'enum' => $categoriasValidas,
                'description' => 'Categoría actual del movimiento a buscar.',
            ],
            'descripcion' => [
                'type' => 'STRING',
                'description' => 'Palabra clave para encontrar el movimiento (por ejemplo "super", "alquiler").',
            ],
            'monto' => [
                'type' => 'NUMBER',
                'description' => 'Monto actual registrado del movimiento a buscar (no el nuevo).',
            ],
            'fecha' => [
                'type' => 'STRING',
                'description' => 'Fecha del movimiento a buscar en formato YYYY-MM-DD.',
            ],
            'ultimo' => [
                'type' => 'BOOLEAN',
                'description' => 'true si el usuario se refiere al último movimiento registrado (por ejemplo "el último gasto").',
            ],
        ];

        $tools = [
            'functionDeclarations' => [
                [
                    'name' => 'registrar_movimiento',
                    'description' => 'Registra un ingreso o gasto financiero del usuario.',
                    'parameters' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'tipo' => ['type' => 'STRING', 'enum' => ['INGRESO', 'GASTO']],
                            'monto' => ['type' => 'NUMBER'],
                            'categoria' => ['type' => 'STRING', 'enum' => $categoriasValidas],
                            'descripcion' => ['type' => 'STRING'],
                        ],
                        'required' => ['tipo', 'monto', 'categoria'],
                    ],
                ],
                [
                    'name' => 'evaluar_gasto',
                    'description' => 'Evalúa si un gasto futuro es compatible con el saldo y las reglas financieras del usuario. No registra el gasto.',
                    'parameters' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'monto' => [
                                'type' => 'NUMBER',
                                'description' => 'Importe del gasto que el usuario está considerando.',
                            ],
                            'categoria' => [
                                'type' => 'STRING',
                                'enum' => $categoriasValidas,
                                'description' => 'Categoría del gasto futuro, si el usuario la menciona.',
                            ],
                        ],
                        'required' => ['monto'],
                    ],
                ],
                [
                    'name' => 'consultar_resumen_historico',
                    'description' => 'Obtiene el resumen de ingresos, gastos, balance neto y categorías principales de un mes específico.',
                    'parameters' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'anio' => [
                                'type' => 'INTEGER',
                                'description' => 'Año del período consultado (por ejemplo 2026).',
                            ],
                            'mes' => [
                                'type' => 'INTEGER',
                                'description' => 'Número de mes del 1 al 12.',
                            ],
                            'periodo_relativo' => [
                                'type' => 'STRING',
                                'enum' => ['mes_actual', 'mes_anterior', 'hace_2_meses'],
                                'description' => 'Usar si el usuario habla en términos relativos como "este mes", "el mes pasado" o "hace dos meses".',
                            ],
                        ],
                    ],
                ],
                [
                    'name' => 'configurar_saldo_minimo',
                    'description' => 'Crea o actualiza el saldo mínimo personal solo cuando el usuario pide explícitamente configurarlo o cambiarlo.',
                    'parameters' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'monto' => [
                                'type' => 'NUMBER',
                                'description' => 'Importe mínimo que el usuario quiere conservar en su cuenta.',
                            ],
                        ],
                        'required' => ['monto'],
                    ],
                ],
                [
                    'name' => 'modificar_movimiento',
                    'description' => 'Corrige un movimiento ya registrado del usuario. Los criterios sirven para encontrarlo y los campos nuevo_* indican qué cambiar. Siempre se pide confirmación antes de aplicar el cambio.',
                    'parameters' => [
                        'type' => 'OBJECT',
                        'properties' => $criteriosBusqueda + [
                            'nuevo_monto' => [
                                'type' => 'NUMBER',
                                'description' => 'Monto correcto que debe quedar.',
                            ],
                            'nueva_categoria' => [
                                'type' => 'STRING',
                                'enum' => $categoriasValidas,
                                'description' => 'Categoría correcta que debe quedar.',
                            ],
                            'nueva_descripcion' => [
                                'type' => 'STRING',
                                'description' => 'Descripción correcta que debe quedar.',
                            ],
                            'nueva_fecha' => [
                                'type' => 'STRING',
                                'description' => 'Fecha correcta en formato YYYY-MM-DD.',
                            ],
                        ],
                    ],
                ],
                [
                    'name' => 'eliminar_movimiento',
                    'description' => 'Elimina (anula) un movimiento ya registrado del usuario. Los criterios sirven para encontrarlo. Siempre se pide confirmación antes de anularlo.',
                    'parameters' => [
                        'type' => 'OBJECT',
                        'properties' => $criteriosBusqueda,
                    ],
                ],
            ],
        ];

        $instruccionSistema = 'Sos el asistente financiero virtual de la app Riplat.'
            .'Hablá en argentino, de forma muy amigable, natural y concisa. '
            .'Si consulta por una compra futura o expresa intención de comprar (por ejemplo "me quiero comprar", '
            .'"estoy pensando comprar", "¿me alcanza?" o "¿puedo gastar?"), usá evaluar_gasto con el monto '
            .'mencionado; nunca registres un movimiento para una intención futura o una pregunta de viabilidad. '
            .'Si la evaluación indica que no tiene saldo mínimo configurado, ofrecé configurarlo y explicá '
            .'que puede decir, por ejemplo, "configurá mi saldo mínimo en 400000". '
            .'Usá configurar_saldo_minimo solo cuando el usuario pida explícitamente guardar o cambiar '
            .'ese monto; no lo configures por inferencia. '
            .'Usá registrar_movimiento solo si afirma que el gasto o ingreso ya ocurrió (por ejemplo "compré", '
            .'"ya gasté" o "pagué"). '
            .'Si menciona varios gastos o ingresos en un mismo mensaje (por ejemplo "compré pollo por 13000 y '
            .'verduras por 6500"), invocá registrar_movimiento una vez por cada movimiento con su monto, '
            .'categoría y descripción correspondiente. '
            .'Si pide corregir, cambiar o editar un movimiento que ya registró (por ejemplo "me equivoqué, '
            .'eran 5000", "cambiá la categoría del gasto del super"), usá modificar_movimiento: en los '
            .'criterios poné los datos que identifican el movimiento tal como está registrado y en los '
            .'campos nuevo_* solo lo que hay que cambiar. Nunca uses registrar_movimiento para una corrección. '
            .'Si pide borrar, eliminar o anular un movimiento, usá eliminar_movimiento. '
            .'Si se refiere al último movimiento, marcá ultimo en true. '
            .'Hoy es '.$hoy->toDateString().'; convertí expresiones como "ayer" o "el lunes" a fechas YYYY-MM-DD. '
            .'Si te saluda o habla de temas fuera de las finanzas, respondé con calidez y recordale '
            .'sutilmente que estás para ayudarle con sus finanzas.'
            .'Si pregunta por balances pasados, cuánto gastó o cómo cerró un mes anterior '
            .'(por ejemplo "¿cómo me fue el mes pasado?", "resumen de octubre"), usá '
            .'consultar_resumen_historico. ';


        $response = $this->gemini->analyzeIntent($prompt, $tools, $instruccionSistema);
        $parts = $response['candidates'][0]['content']['parts'] ?? [];

        $registros = [];
        foreach ($parts as $part) {
            if (($part['functionCall']['name'] ?? null) === 'registrar_movimiento') {
                $registros[] = $part['functionCall']['args'] ?? [];
            }
        }

        if (count($registros) === 1) {
            return $this->ejecutarRegistro($registros[0], $cuenta);
        }

        if (count($registros) > 1) {
            return $this->ejecutarRegistrosMultiples($registros, $cuenta);
        }

        foreach ($parts as $part) {
            if (! isset($part['functionCall'])) {
                continue;
            }

            $functionCall = $part['functionCall'];
            $args = $functionCall['args'] ?? [];

            if (($functionCall['name'] ?? null) === 'evaluar_gasto') {
                return $this->evaluarGasto($args, $cuenta);
            }

            if (($functionCall['name'] ?? null) === 'configurar_saldo_minimo') {
                return $this->configurarSaldoMinimo($args, $cuenta);
            }

            if (($functionCall['name'] ?? null) === 'modificar_movimiento') {
                return $this->accionesMovimiento->solicitarModificacion($args, $cuenta);
            }

            if (($functionCall['name'] ?? null) === 'eliminar_movimiento') {
                return $this->accionesMovimiento->solicitarAnulacion($args, $cuenta);
            }
            if (($functionCall['name'] ?? null) === 'consultar_resumen_historico') {
                return $this->consultarResumenHistorico($args, $cuenta);
            }
        }
        // Si no hubo function call, buscamos si Gemini generó una respuesta en texto
        $textoGenerado = collect($parts)
            ->pluck('text')
            ->filter() // descarta valores null o vacíos
            ->implode(' ');

        return [
            'status' => 'info',
            'message' => $textoGenerado !== ''
            ? $textoGenerado
            : 'No comprendí la transacción. ¿Podrías decirme si fue un ingreso o un gasto, el monto, y en que concepto?',
        ];
    }

    private function evaluarGasto(array $args, Cuenta $cuenta): array
    {
        $monto = $args['monto'] ?? null;

        if (! is_numeric($monto) || (float) $monto <= 0) {
            return [
                'status' => 'info',
                'message' => 'Decime el monto del gasto que querés evaluar y lo reviso con tu saldo y tus reglas.',
            ];
        }

        $categoriaId = null;
        if (! empty($args['categoria'])) {
            $categoriaId = Categoria::where('nombre', $args['categoria'])->value('id');
        }

        $resultado = $this->financialContextService->evaluarGasto(
            (int) $cuenta->user_id,
            (int) $cuenta->id,
            (float) $monto,
            $categoriaId ? (int) $categoriaId : null
        );

        return [
            'status' => 'success',
            'message' => $this->crearRespuestaEvaluacion($resultado),
            'evaluacion' => $resultado,
        ];
    }

    private function consultarResumenHistorico(array $args, Cuenta $cuenta): array
    {
        $fecha = Carbon::now();

        if (! empty($args['periodo_relativo'])) {
            $fecha = match ($args['periodo_relativo']) {
                'mes_anterior' => Carbon::now()->subMonthNoOverflow(),
                'hace_2_meses' => Carbon::now()->subMonthsNoOverflow(2),
                default => Carbon::now(),
            };
        }

        $anio = isset($args['anio']) && is_numeric($args['anio'])
            ? (int) $args['anio']
            : (int) $fecha->year;

        $mes = isset($args['mes']) && is_numeric($args['mes'])
            ? (int) $args['mes']
            : (int) $fecha->month;

        if ($mes < 1 || $mes > 12) {
            return [
                'status' => 'info',
                'message' => 'Indicame un mes válido (de enero a diciembre) y te armo el resumen.',
            ];
        }

        $resumen = $this->financialContextService->resumenMensual(
            (int) $cuenta->user_id,
            (int) $cuenta->id,
            $anio,
            $mes
        );

        $texto = "Resumen de {$resumen['periodo']}: "
            .'ingresos '.$this->formatearDinero($resumen['ingresos'])
            .', gastos '.$this->formatearDinero($resumen['gastos'])
            .' y balance neto '.$this->formatearDinero($resumen['balance_neto']).'.';

        if (! empty($resumen['top_categorias'])) {
            $detalle = collect($resumen['top_categorias'])
                ->map(fn ($c) => $c['categoria'].' ('.$this->formatearDinero($c['total']).')')
                ->implode(', ');
            $texto .= " Principales gastos: {$detalle}.";
        } else {
            $texto .= ' No hubo gastos confirmados en ese período.';
        }

        return [
            'status' => 'success',
            'message' => $texto,
            'resumen' => $resumen,
        ];
    }

    private function crearRespuestaEvaluacion(array $resultado): string
    {
        $saldoPosterior = (float) $resultado['saldo_posterior'];
        $monto = (float) $resultado['monto'];
        $evaluacion = $resultado['evaluacion'];
        $respuesta = 'Si hacés ese gasto de '
            .$this->formatearDinero($monto)
            .', tu saldo quedaría en '
            .$this->formatearDinero($saldoPosterior)
            .'.';

        if (! $evaluacion['aplica']) {
            $respuesta .= ' Todavía no tenés un saldo mínimo configurado, así que no puedo compararlo con una regla. Si querés, decime "configurá mi saldo mínimo en 400000" y lo guardo.';
        } elseif ($evaluacion['cumple']) {
            $saldoMinimo = (float) $evaluacion['saldo_minimo'];
            $respuesta .= ' Sí: respetás tu saldo mínimo de '
                .$this->formatearDinero($saldoMinimo)
                .' y quedarías '
                .$this->formatearDinero((float) $evaluacion['diferencia'])
                .' por encima.';
        } else {
            $saldoMinimo = (float) $evaluacion['saldo_minimo'];
            $respuesta .= ' No: quedarías '
                .$this->formatearDinero(abs((float) $evaluacion['diferencia']))
                .' por debajo de tu saldo mínimo de '
                .$this->formatearDinero($saldoMinimo)
                .'.';
        }

        $limiteCat = $resultado['limite_categoria'] ?? ['aplica' => false];
        if (! empty($limiteCat['aplica'])) {
            if ($limiteCat['excedido']) {
                $respuesta .= ' Ojo: te pasarías de tu límite en esa categoría ('
                    .$this->formatearDinero((float) $limiteCat['gastado'])
                    .' de '.$this->formatearDinero((float) $limiteCat['limite']).').';
            } else {
                $respuesta .= ' Dentro de esa categoría seguirías en límite ('
                    .$limiteCat['porcentaje'].'% usado, te quedarían '
                    .$this->formatearDinero((float) $limiteCat['restante']).').';
            }
        }

        $ahorro = $resultado['ahorro_objetivo'] ?? ['aplica' => false];
        if (! empty($ahorro['aplica']) && ! $ahorro['cumple']) {
            $respuesta .= ' Para tu objetivo de ahorro de '
                .$this->formatearDinero((float) $ahorro['objetivo'])
                .' te faltarían '.$this->formatearDinero((float) $ahorro['faltante'])
                .' ('.$ahorro['progreso'].'% alcanzado).';
        }

        return $respuesta;
    }

    private function configurarSaldoMinimo(array $args, Cuenta $cuenta): array
    {
        $monto = $args['monto'] ?? null;

        if (! is_numeric($monto) || (float) $monto <= 0) {
            return [
                'status' => 'info',
                'message' => 'Decime qué monto querés conservar como saldo mínimo y lo guardo.',
            ];
        }

        $regla = $this->ruleEngineService->configurarSaldoMinimo(
            (int) $cuenta->user_id,
            (float) $monto
        );

        return [
            'status' => 'success',
            'message' => 'Listo, configuré tu saldo mínimo en '
                .$this->formatearDinero((float) $regla->valor)
                .'. Si necesitás cambiarlo, podés hacerlo desde Perfil.',
            'saldo_minimo' => (float) $regla->valor,
        ];
    }

    private function formatearDinero(float $monto): string
    {
        return '$ '.number_format($monto, 2, ',', '.');
    }

    private function ejecutarRegistro(array $args, Cuenta $cuenta)
    {
        // 1. Validamos el TIPO primero, porque las validaciones siguientes lo necesitan
        //    para armar mensajes de error coherentes (ej: listar categorías de ESE tipo).
        if (! in_array($args['tipo'], ['INGRESO', 'GASTO'], true)) {
            return [
                'status' => 'info',
                'message' => "No entendí si fue un ingreso o un gasto. ¿Podrías reformularlo? Por ejemplo: 'gasté 500 en comida' o 'cobré 1000 de sueldo'.",
            ];
        }

        // 2. Buscamos la categoría por nombre (es la columna única en tu tabla)
        $categoria = Categoria::where('nombre', $args['categoria'])->first();

        if (! $categoria) {
            // No existe esa categoría en absoluto: le mostramos las opciones válidas
            // PARA EL TIPO que ya confirmamos en el paso 1.
            $categoriasValidas = Categoria::where('tipo', $args['tipo'])->pluck('nombre');

            return [
                'status' => 'info',
                'message' => "No reconocí la categoría '{$args['categoria']}'. Las categorías disponibles para un {$args['tipo']} son: ".$categoriasValidas->implode(', ').'.',
            ];
        }

        // 3. La categoría existe, pero puede no corresponder al tipo que interpretó la IA
        //    (ej: Gemini dice GASTO pero la categoría "Sueldo" es de tipo INGRESO)
        if ($categoria->tipo !== $args['tipo']) {
            return [
                'status' => 'info',
                'message' => "La categoría '{$categoria->nombre}' es de tipo {$categoria->tipo}, no {$args['tipo']}. ¿Podrías confirmar el movimiento?",
            ];
        }

        // 4. Validamos que el monto sea un número positivo
        if (! is_numeric($args['monto']) || $args['monto'] <= 0) {
            return [
                'status' => 'info',
                'message' => 'No pude identificar un monto válido. ¿Podrías indicarme el importe exacto?',
            ];
        }

        // 5. Si llegamos hasta acá, todos los datos son válidos: registramos el movimiento
        $datosMovimiento = [
            'cuenta_id' => $cuenta->id,
            'categoria_id' => $categoria->id,
            'tipo' => $args['tipo'],
            'monto' => $args['monto'],
            'descripcion' => $args['descripcion'] ?? null,
            'fecha' => Carbon::now()->toDateString(),
            'estado' => 'CONFIRMADO',
        ];

        $movimiento = $this->movimientoService->registrarMovimiento($datosMovimiento);

        return [
            'status' => 'success',
            'message' => "¡Listo! Registré un {$args['tipo']} de ".$this->formatearDinero((float) $movimiento->monto)." en la categoría {$categoria->nombre}.",
            'movimiento' => $movimiento,
        ];
    }

    private function ejecutarRegistrosMultiples(array $registros, Cuenta $cuenta): array
    {
        $movimientos = [];
        $resumenes = [];
        $errores = [];

        foreach ($registros as $args) {
            $resultado = $this->ejecutarRegistro($args, $cuenta);

            if (($resultado['status'] ?? null) === 'success' && isset($resultado['movimiento'])) {
                $mov = $resultado['movimiento'];
                $movimientos[] = $mov;

                $detalle = trim((string) ($args['descripcion'] ?? ''));
                $categoriaNombre = (string) ($args['categoria'] ?? '');
                $montoFormateado = $this->formatearDinero((float) $mov->monto);

                $resumenes[] = "{$mov->tipo} de {$montoFormateado} en {$categoriaNombre}"
                    .($detalle !== '' ? " ({$detalle})" : '');
            } else {
                $errores[] = (string) ($resultado['message'] ?? 'No se pudo registrar uno de los movimientos.');
            }
        }

        if ($movimientos === []) {
            return [
                'status' => 'info',
                'message' => implode(' ', $errores),
            ];
        }

        $cantidad = count($movimientos);
        $mensaje = "¡Listo! Registré {$cantidad} movimientos: ".implode('; ', $resumenes).'.';

        if ($errores !== []) {
            $mensaje .= ' Aviso: '.implode(' ', $errores);
        }

        return [
            'status' => 'success',
            'message' => $mensaje,
            'movimientos' => $movimientos,
        ];
    }
}
