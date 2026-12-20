/*
 * Dibuja con JS las mismas piezas que las vistas Blade (mismas clases y
 * estructura), para mostrar los datos locales cuando no hay servidor.
 * Si cambia el HTML de una vista, hay que reflejarlo aca.
 */

import { formatAmount, formatDate } from './local-view';

function el(tag, className, text) {
	const node = document.createElement(tag);

	if (className) {
		node.className = className;
	}

	if (text !== undefined && text !== null) {
		node.textContent = text;
	}

	return node;
}

function icon(name) {
	const node = el('i');
	node.dataset.lucide = name;
	node.setAttribute('aria-hidden', 'true');
	return node;
}

/** Datos que necesitan los botones de editar/eliminar. */
export function movementTargetData(node, movimiento) {
	node.dataset.movementId = movimiento.id ?? '';
	node.dataset.clientUuid = movimiento.id ? '' : (movimiento.clientUuid || '');
	node.dataset.version = movimiento.version ?? '';
}

/**
 * Fila de movimiento. Con actions: true agrega editar/eliminar (pantalla
 * Movimientos); sin ellas es la version del dashboard.
 */
export function movementRow(movimiento, { actions = false } = {}) {
	const isIncome = movimiento.tipo === 'INGRESO';
	const isCancelled = movimiento.estado === 'ANULADO';
	const label = movimiento.descripcion || movimiento.categoria;

	const row = el('div', 'movement');
	row.classList.toggle('is-cancelled', isCancelled);
	row.classList.toggle('is-pending', movimiento.pendiente);

	const left = el('div', 'movement-left');
	left.append(el('div', `movement-icon ${isIncome ? 'movement-income' : 'movement-expense'}`, isIncome ? '↑' : '↓'));

	const text = el('div');
	text.append(el('strong', null, label));

	const meta = el('p', null, `${movimiento.categoria} · ${formatDate(movimiento.fecha)}`);

	if (movimiento.pendiente) {
		meta.append(' ', el('span', 'movement-sync-badge', 'Sin sincronizar'));
	}

	text.append(meta);
	left.append(text);
	row.append(left);

	const amount = el(
		'strong',
		`movement-amount ${isIncome ? 'amount-income' : 'amount-expense'}`,
		`${isIncome ? '+' : '-'} $ ${formatAmount(movimiento.monto)}`
	);

	if (!actions) {
		row.append(amount);
		return row;
	}

	const data = el('div', 'movement-data');
	data.append(amount);

	if (isCancelled) {
		data.append(el('small', 'movement-status', 'Anulado'));
		row.append(data);
		return row;
	}

	const actionsBox = el('div', 'movement-actions');

	const edit = el('button', 'movement-action movement-edit');
	edit.type = 'button';
	edit.title = 'Editar movimiento';
	edit.setAttribute('aria-label', `Editar ${label}`);
	movementTargetData(edit, movimiento);
	edit.dataset.tipo = movimiento.tipo;
	edit.dataset.categoriaId = movimiento.categoria_id;
	edit.dataset.monto = movimiento.monto;
	edit.dataset.fecha = movimiento.fecha;
	edit.dataset.descripcion = movimiento.descripcion || '';
	edit.append(icon('pencil'));

	const deleteForm = el('form', 'movement-delete-form');
	deleteForm.method = 'POST';
	deleteForm.action = movimiento.id ? `/movimientos/${movimiento.id}` : '#';
	movementTargetData(deleteForm, movimiento);
	deleteForm.dataset.movementLabel = `${isIncome ? 'el ingreso' : 'el gasto'} de $ ${formatAmount(movimiento.monto)} (${label})`;

	const deleteButton = el('button', 'movement-action movement-delete');
	deleteButton.type = 'submit';
	deleteButton.title = 'Eliminar movimiento';
	deleteButton.setAttribute('aria-label', `Eliminar ${label}`);
	deleteButton.append(icon('trash-2'));
	deleteForm.append(deleteButton);

	actionsBox.append(edit, deleteForm);
	data.append(actionsBox);
	row.append(data);

	return row;
}

export function emptyState(text) {
	return el('div', 'empty-state', text);
}

/**
 * Contenido del panel "Gastos por categoria" del dashboard. Devuelve el
 * nodo y, si hay gastos, el canvas donde dibujar el grafico.
 */
export function categoryBreakdown(gastosPorCategoria, totalGastos) {
	if (!gastosPorCategoria.length) {
		return { node: emptyState('Todavía no hay gastos registrados.'), canvas: null };
	}

	const wrapper = el('div', 'category-breakdown');
	const chartWrap = el('div', 'category-chart-wrap');
	const canvas = el('canvas');
	canvas.id = 'category-doughnut';
	canvas.setAttribute('role', 'img');
	canvas.setAttribute('aria-label', 'Distribución de gastos por categoría');

	const center = el('div', 'category-chart-center');
	center.setAttribute('aria-hidden', 'true');
	center.append(el('span', null, 'Total gastos'), el('strong', null, `$ ${formatAmount(totalGastos)}`));
	chartWrap.append(canvas, center);

	const list = el('div', 'category-list');
	list.id = 'category-list';
	list.setAttribute('aria-label', 'Detalle de gastos por categoría');

	const percentFormat = new Intl.NumberFormat('es-AR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

	gastosPorCategoria.forEach((gasto) => {
		const item = el('div', 'category-item');
		const swatch = el('span', 'category-swatch');
		swatch.setAttribute('aria-hidden', 'true');

		const info = el('div', 'category-info');
		info.append(el('strong', null, gasto.categoria), el('span', null, `$ ${formatAmount(gasto.total)}`));

		item.append(swatch, info, el('strong', 'category-percentage', `${percentFormat.format(gasto.porcentaje)}%`));
		list.append(item);
	});

	wrapper.append(chartWrap, list);

	return { node: wrapper, canvas };
}
