/*
 * Pantallas en modo local: cuando la app no puede hablar con el servidor
 * (o hay cambios sin enviar), reemplaza los datos que dibujo Blade por los
 * de la base local con los cambios pendientes aplicados.
 *
 * Cada vista indica cual es con data-local-page en <main>, y marca las
 * zonas con datos con ids / data-local.
 */

import { categoryBreakdown, emptyState, movementRow } from './render';
import { describeOps, filterByDate, formatAmount } from './local-view';

export function setupLocalPages(offline) {
	const page = document.querySelector('[data-local-page]')?.dataset.localPage;

	if (page === 'dashboard') {
		offline.subscribe((state) => {
			if (state.local) {
				renderDashboard(state.view, offline);
			}
		});
	}

	if (page === 'movimientos') {
		offline.subscribe((state) => {
			renderPendingChanges(state.view, offline);

			if (state.local) {
				renderMovements(state.view, offline);
			}
		});
	}

	if (page === 'perfil') {
		setupProfileForms(offline);
		offline.subscribe((state) => {
			if (state.local) {
				renderProfile(state.view);
			}
		});
	}
}

function setText(selector, text) {
	document.querySelectorAll(selector).forEach((node) => {
		node.textContent = text;
	});
}

/* DASHBOARD */

function renderDashboard(view, offline) {
	const { resumen } = view;

	setText('[data-local="saldo"]', `$ ${formatAmount(resumen.saldo)}`);
	setText('[data-local="total-ingresos"]', `$ ${formatAmount(resumen.total_ingresos)}`);
	setText('[data-local="total-gastos"]', `$ ${formatAmount(resumen.total_gastos)}`);

	const categoryBody = document.getElementById('category-panel-body');

	if (categoryBody) {
		const { node, canvas } = categoryBreakdown(resumen.gastos_por_categoria, resumen.total_gastos);
		categoryBody.replaceChildren(node);

		if (canvas) {
			offline.drawCategoryChart(canvas, resumen.gastos_por_categoria);
		}
	}

	const recent = document.getElementById('recent-movements');

	if (recent) {
		recent.replaceChildren(...(resumen.ultimos_movimientos.length
			? resumen.ultimos_movimientos.map((movimiento) => movementRow(movimiento))
			: [emptyState('Todavía no hay movimientos.')]));
	}

	setText('#recent-count', String(resumen.ultimos_movimientos.length));
}

/* MOVIMIENTOS */

function currentFilter() {
	const params = new URLSearchParams(window.location.search);
	return {
		desde: params.get('fecha_desde') || '',
		hasta: params.get('fecha_hasta') || '',
	};
}

function renderMovements(view, offline) {
	const list = document.getElementById('movement-list');

	if (!list) {
		return;
	}

	const { desde, hasta } = currentFilter();
	const form = document.querySelector('.date-filter');
	const invalid = desde && hasta && hasta < desde;

	if (form) {
		form.querySelector('#fecha_desde').value = desde;
		form.querySelector('#fecha_hasta').value = hasta;

		const clear = form.querySelector('.date-filter-clear');

		if (clear) {
			clear.hidden = !desde && !hasta;
		}

		form.querySelectorAll('.date-filter-error').forEach((node) => node.remove());

		if (invalid) {
			const error = document.createElement('p');
			error.className = 'date-filter-error';
			error.textContent = 'La fecha "hasta" debe ser igual o posterior a la fecha "desde".';
			form.append(error);
		}
	}

	const movimientos = invalid ? view.movimientos : filterByDate(view.movimientos, { desde, hasta });

	list.replaceChildren(...(movimientos.length
		? movimientos.map((movimiento) => movementRow(movimiento, { actions: true }))
		: [emptyState(desde || hasta
			? 'No hay movimientos en esas fechas.'
			: 'Todavía no hay movimientos registrados.')]));

	setText('#movement-count', String(movimientos.length));
	offline.refreshIcons(list);
}

function renderPendingChanges(view, offline) {
	const section = document.getElementById('pending-movements');
	const list = document.getElementById('pending-list');
	const retry = document.getElementById('pending-retry');

	if (!section || !list) {
		return;
	}

	const ops = offline.queue.forAccount(offline.cuentaId);
	const items = describeOps(view, ops);

	section.hidden = items.length === 0;

	if (retry) {
		retry.hidden = offline.isOffline() || !ops.some((op) => op.estado === 'pendiente');
		retry.onclick = () => offline.syncNow();
	}

	list.replaceChildren(...items.map((item) => {
		const isIncome = item.tipo === 'INGRESO';
		const rejected = item.estado === 'rechazado';

		const row = document.createElement('li');
		row.className = 'pending-item';

		const info = document.createElement('div');
		const title = document.createElement('strong');
		title.textContent = item.titulo;
		const meta = document.createElement('p');
		meta.textContent = [item.accion, item.detalle].filter(Boolean).join(' · ');
		info.append(title, meta);

		if (rejected) {
			const error = document.createElement('p');
			error.className = 'pending-error';
			error.textContent = item.error || 'El servidor rechazó este cambio.';
			info.append(error);
		}

		const side = document.createElement('div');
		side.className = 'pending-side';

		if (item.monto !== null && item.monto !== undefined) {
			const amount = document.createElement('strong');
			amount.className = item.tipo ? (isIncome ? 'amount-income' : 'amount-expense') : '';
			amount.textContent = `${item.tipo ? (isIncome ? '+ ' : '- ') : ''}$ ${formatAmount(item.monto)}`;
			side.append(amount);
		}

		const badge = document.createElement('small');
		badge.className = `pending-badge ${rejected ? 'is-rejected' : ''}`;
		badge.textContent = rejected ? 'Rechazado' : 'Pendiente';

		const discard = document.createElement('button');
		discard.type = 'button';
		discard.className = 'pending-discard';
		discard.textContent = 'Descartar';
		discard.addEventListener('click', () => {
			const question = item.op === 'crear'
				? '¿Descartar este movimiento? No se va a registrar.'
				: '¿Descartar este cambio? No se va a enviar al servidor.';

			if (confirm(question)) {
				offline.queue.remove(item.id);
			}
		});

		side.append(badge, discard);
		row.append(info, side);

		return row;
	}));
}

/* PERFIL */

function renderProfile(view) {
	const label = view.saldoMinimo === null || view.saldoMinimo === undefined
		? 'Saldo mínimo · Sin configurar'
		: `Saldo mínimo · $ ${formatAmount(view.saldoMinimo)}${view.saldoMinimoPendiente ? ' · sin sincronizar' : ''}`;

	setText('[data-local="saldo-minimo"]', label);

	const input = document.getElementById('minimum-balance-amount');

	if (input && document.activeElement !== input && view.saldoMinimo !== null && view.saldoMinimo !== undefined) {
		input.value = view.saldoMinimo;
	}
}

function showFieldError(form, message) {
	let error = form.querySelector('[data-local-error]');

	if (!error) {
		error = document.createElement('p');
		error.className = 'auth-error';
		error.dataset.localError = '';
		form.querySelector('.form-field')?.append(error);
	}

	error.textContent = message || '';
	error.hidden = !message;
}

function setupProfileForms(offline) {
	const ruleForm = document.querySelector('.profile-rule-form');

	ruleForm?.addEventListener('submit', async (event) => {
		const input = ruleForm.querySelector('input[name="monto"]');
		const monto = Number(input.value);
		event.preventDefault();
		showFieldError(ruleForm, '');

		if (!monto || monto <= 0) {
			showFieldError(ruleForm, 'Ingresá un monto mayor a cero.');
			return;
		}

		const item = offline.queue.enqueueMinimumBalance(offline.cuentaId, monto);

		if (!item) {
			// Sin LocalStorage: envio tradicional.
			ruleForm.submit();
			return;
		}

		const button = ruleForm.querySelector('button[type="submit"]');
		const label = button.textContent;
		button.disabled = true;
		button.textContent = 'Guardando…';

		const result = await offline.submitChange(item);

		button.disabled = false;
		button.textContent = label;

		if (result.estado === 'enviado') {
			offline.flashAfterReload('Tu saldo mínimo quedó actualizado.');
			window.location.reload();
			return;
		}

		if (result.estado === 'rechazado') {
			offline.queue.remove(item.id);
			showFieldError(ruleForm, result.error);
			return;
		}

		offline.notify('Sin conexión: el saldo mínimo quedó guardado en este dispositivo y se enviará cuando vuelva la conexión.', { tone: 'offline' });
	});

	// Cambiar la contraseña o eliminar la cuenta necesitan al servidor.
	document.querySelectorAll('.profile-password-form, .profile-delete-form').forEach((form) => {
		form.addEventListener('submit', (event) => {
			if (event.defaultPrevented) {
				return;
			}

			if (offline.isOffline()) {
				event.preventDefault();
				offline.notify('Necesitás conexión para hacer este cambio.', { tone: 'offline' });
				return;
			}

			if (form.classList.contains('profile-delete-form')) {
				// La cuenta deja de existir: no quedan datos en el dispositivo.
				// form.submit() no vuelve a disparar este evento.
				event.preventDefault();
				offline.clearDeviceData().finally(() => form.submit());
			}
		});
	});
}
