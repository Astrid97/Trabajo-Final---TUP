/*
 * Vista local: los datos guardados en el dispositivo (snapshot) con los
 * cambios pendientes de la cola de salida aplicados encima. Es lo que la
 * app muestra cuando no puede hablar con el servidor.
 *
 * Los calculos replican los del backend (DashboardService y
 * RuleEngineService) para que los numeros coincidan; al sincronizar se
 * reemplazan por los oficiales.
 *
 * Modulo sin acceso al DOM: se puede probar con Node.
 */

const ESTADO_CONFIRMADO = 'CONFIRMADO';
const ESTADO_ANULADO = 'ANULADO';

function fromServer(movimiento) {
	return {
		key: `s:${movimiento.id}`,
		id: movimiento.id,
		clientUuid: movimiento.client_uuid || null,
		tipo: movimiento.tipo,
		categoria_id: Number(movimiento.categoria_id),
		monto: Number(movimiento.monto),
		fecha: movimiento.fecha,
		descripcion: movimiento.descripcion || null,
		estado: movimiento.estado,
		version: movimiento.version || 1,
		pendiente: false,
	};
}

function compareMovements(a, b) {
	if (a.fecha !== b.fecha) {
		return a.fecha < b.fecha ? 1 : -1;
	}

	// Los cargados sin conexion son los mas nuevos.
	if (!a.id || !b.id) {
		return (a.id ? 1 : 0) - (b.id ? 1 : 0);
	}

	return b.id - a.id;
}

function round2(value) {
	return Math.round(value * 100) / 100;
}

export function buildView(snapshot, ops = []) {
	const categorias = snapshot?.categorias || [];
	const categoryNames = new Map(categorias.map((categoria) => [Number(categoria.id), categoria.nombre]));
	const movimientos = (snapshot?.movimientos || []).map(fromServer);
	const byId = new Map(movimientos.map((movimiento) => [movimiento.id, movimiento]));
	const syncedUuids = new Set(movimientos.map((movimiento) => movimiento.clientUuid).filter(Boolean));
	let saldoMinimo = snapshot?.saldoMinimo ?? null;
	let saldoMinimoPendiente = false;

	ops.filter((op) => op.estado === 'pendiente').forEach((op) => {
		if (op.op === 'crear') {
			// Si ya esta en el servidor (se envio pero no llego la respuesta)
			// no se muestra dos veces.
			if (syncedUuids.has(op.id)) {
				return;
			}

			movimientos.push({
				key: `l:${op.id}`,
				id: null,
				clientUuid: op.id,
				tipo: op.datos.tipo,
				categoria_id: Number(op.datos.categoria_id),
				monto: Number(op.datos.monto),
				fecha: op.datos.fecha,
				descripcion: op.datos.descripcion || null,
				estado: ESTADO_CONFIRMADO,
				version: null,
				pendiente: true,
			});
			return;
		}

		if (op.op === 'saldo_minimo') {
			saldoMinimo = Number(op.datos.monto);
			saldoMinimoPendiente = true;
			return;
		}

		const target = byId.get(op.movimientoId);

		if (!target) {
			return;
		}

		if (op.op === 'editar') {
			Object.assign(target, op.datos, { pendiente: true });
			target.categoria_id = Number(target.categoria_id);
			target.monto = Number(target.monto);
		} else if (op.op === 'eliminar') {
			target.estado = ESTADO_ANULADO;
			target.pendiente = true;
		}
	});

	movimientos.forEach((movimiento) => {
		movimiento.categoria = categoryNames.get(movimiento.categoria_id) || 'Sin categoría';
	});

	movimientos.sort(compareMovements);

	return {
		cuentaId: snapshot?.cuentaId ?? null,
		usuario: snapshot?.usuario || null,
		categorias,
		categoryNames,
		movimientos,
		saldoMinimo,
		saldoMinimoPendiente,
		sincronizadoEn: snapshot?.sincronizadoEn || null,
		resumen: resumen(movimientos),
	};
}

/** Igual que DashboardService::obtenerResumen. */
export function resumen(movimientos) {
	const confirmados = movimientos.filter((movimiento) => movimiento.estado === ESTADO_CONFIRMADO);
	let ingresos = 0;
	let gastos = 0;
	const porCategoria = new Map();

	confirmados.forEach((movimiento) => {
		if (movimiento.tipo === 'INGRESO') {
			ingresos += movimiento.monto;
			return;
		}

		gastos += movimiento.monto;
		porCategoria.set(
			movimiento.categoria,
			(porCategoria.get(movimiento.categoria) || 0) + movimiento.monto
		);
	});

	const gastosPorCategoria = gastos === 0
		? []
		: Array.from(porCategoria, ([categoria, total]) => ({
			categoria,
			total: round2(total),
			porcentaje: round2((total / gastos) * 100),
		})).sort((a, b) => b.total - a.total);

	return {
		saldo: round2(ingresos - gastos),
		total_ingresos: round2(ingresos),
		total_gastos: round2(gastos),
		gastos_por_categoria: gastosPorCategoria,
		ultimos_movimientos: confirmados.slice(0, 5),
	};
}

/** Filtro por fechas de la pantalla Movimientos (fechas YYYY-MM-DD). */
export function filterByDate(movimientos, { desde = '', hasta = '' } = {}) {
	return movimientos.filter((movimiento) => (
		(!desde || movimiento.fecha >= desde)
		&& (!hasta || movimiento.fecha <= hasta)
	));
}

/** Igual que FinancialContextService::evaluarGasto (regla de saldo minimo). */
export function evaluarGasto(view, monto) {
	const saldoActual = view.resumen.saldo;
	const saldoPosterior = round2(saldoActual - monto);
	const saldoMinimo = view.saldoMinimo;

	return {
		saldo_actual: saldoActual,
		monto,
		saldo_posterior: saldoPosterior,
		evaluacion: saldoMinimo === null || saldoMinimo === undefined
			? { aplica: false, saldo_minimo: null, cumple: null, diferencia: null }
			: {
				aplica: true,
				saldo_minimo: saldoMinimo,
				cumple: saldoPosterior >= saldoMinimo,
				diferencia: round2(saldoPosterior - saldoMinimo),
			},
	};
}

/**
 * Texto para listar los cambios de la cola (pendientes o rechazados).
 */
export function describeOps(view, ops) {
	const byId = new Map(view.movimientos.filter((m) => m.id).map((m) => [m.id, m]));

	return ops.map((op) => {
		const base = { id: op.id, op: op.op, estado: op.estado, error: op.error };

		if (op.op === 'saldo_minimo') {
			return { ...base, accion: 'Saldo mínimo', titulo: 'Nuevo saldo mínimo', detalle: '', monto: op.datos.monto, tipo: null };
		}

		if (op.op === 'crear') {
			const categoria = view.categoryNames.get(Number(op.datos.categoria_id)) || 'Categoría';

			return {
				...base,
				accion: 'Nuevo',
				titulo: op.datos.descripcion || categoria,
				detalle: `${categoria} · ${formatDate(op.datos.fecha)}`,
				monto: op.datos.monto,
				tipo: op.datos.tipo,
			};
		}

		const movimiento = byId.get(op.movimientoId);
		const categoria = movimiento?.categoria || '';

		return {
			...base,
			accion: op.op === 'eliminar' ? 'Eliminación' : 'Edición',
			titulo: movimiento ? (movimiento.descripcion || categoria) : 'Movimiento',
			detalle: movimiento ? `${categoria} · ${formatDate(movimiento.fecha)}` : '',
			monto: movimiento?.monto ?? null,
			tipo: movimiento?.tipo ?? null,
		};
	});
}

export function formatDate(isoDate) {
	const [year, month, day] = String(isoDate || '').split('-');
	return day && month && year ? `${day}/${month}/${year}` : (isoDate || '');
}

const integerFormat = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 0 });

/** Igual que number_format($monto, 0, ',', '.') de las vistas Blade. */
export function formatAmount(value) {
	return integerFormat.format(Number(value) || 0);
}
