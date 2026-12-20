/*
 * Filtro por fechas de Movimientos: atajos (Todos, Este mes, Mes pasado,
 * Últimos 7 días) y un rango personalizado que se despliega.
 *
 * Los atajos se recalculan con la fecha del dispositivo: la pantalla puede
 * ser una copia guardada para usar sin conexión (de otro día), y además así
 * coinciden con la hora local del usuario. Deben corresponder a los de
 * MovimientoController::periodosFiltro().
 */

const pad = (number) => String(number).padStart(2, '0');

export function isoDate(date) {
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function datePresets(today = new Date()) {
	const year = today.getFullYear();
	const month = today.getMonth();

	return {
		todos: { desde: '', hasta: '' },
		'este-mes': {
			desde: isoDate(new Date(year, month, 1)),
			hasta: isoDate(new Date(year, month + 1, 0)),
		},
		'mes-pasado': {
			desde: isoDate(new Date(year, month - 1, 1)),
			hasta: isoDate(new Date(year, month, 0)),
		},
		'ultimos-7': {
			desde: isoDate(new Date(year, month, today.getDate() - 6)),
			hasta: isoDate(today),
		},
	};
}

/** Clave del atajo que corresponde al filtro, o 'personalizado'. */
export function activePreset({ desde, hasta }, presets) {
	const match = Object.entries(presets)
		.find(([, preset]) => preset.desde === desde && preset.hasta === hasta);

	return match ? match[0] : 'personalizado';
}

function shortDate(iso) {
	const [, month, day] = iso.split('-');
	return `${day}/${month}`;
}

export function customLabel({ desde, hasta }) {
	if (desde && hasta) {
		return `${shortDate(desde)} – ${shortDate(hasta)}`;
	}

	if (desde) {
		return `Desde ${shortDate(desde)}`;
	}

	if (hasta) {
		return `Hasta ${shortDate(hasta)}`;
	}

	return 'Elegir fechas';
}

export function currentDateFilter(search = window.location.search) {
	const params = new URLSearchParams(search);

	return {
		desde: params.get('fecha_desde') || '',
		hasta: params.get('fecha_hasta') || '',
	};
}

export function setupDateFilter(form = document.querySelector('.date-filter')) {
	if (!form) {
		return;
	}

	const toggle = form.querySelector('.date-chip-custom');
	const panel = form.querySelector('.date-filter-custom');
	const desdeInput = form.querySelector('#fecha_desde');
	const hastaInput = form.querySelector('#fecha_hasta');
	const filter = currentDateFilter();
	const presets = datePresets();
	const hasError = Boolean(form.querySelector('.date-filter-error'));
	const active = hasError ? 'personalizado' : activePreset(filter, presets);
	const baseUrl = form.getAttribute('action');

	form.querySelectorAll('.date-chip[data-preset]').forEach((chip) => {
		const preset = presets[chip.dataset.preset];

		if (!preset) {
			return;
		}

		const params = new URLSearchParams();

		if (preset.desde) params.set('fecha_desde', preset.desde);
		if (preset.hasta) params.set('fecha_hasta', preset.hasta);

		chip.href = params.toString() ? `${baseUrl}?${params}` : baseUrl;

		const isActive = chip.dataset.preset === active;
		chip.classList.toggle('is-active', isActive);

		if (isActive) {
			chip.setAttribute('aria-current', 'true');
		} else {
			chip.removeAttribute('aria-current');
		}
	});

	const isCustom = active === 'personalizado';

	if (!hasError) {
		desdeInput.value = filter.desde;
		hastaInput.value = filter.hasta;
	}

	hastaInput.min = desdeInput.value || '';

	// El texto guía "Elegir fecha" se muestra solo con el campo vacío.
	const syncEmpty = (input) => {
		input.closest('.date-input')?.classList.toggle('is-empty', !input.value);
	};

	[desdeInput, hastaInput].forEach((input) => {
		syncEmpty(input);
		input.addEventListener('input', () => syncEmpty(input));
		input.addEventListener('change', () => syncEmpty(input));
	});

	toggle.classList.toggle('is-active', isCustom);
	toggle.querySelector('.date-chip-label').textContent = hasError ? 'Elegir fechas' : (isCustom ? customLabel(filter) : 'Elegir fechas');

	const setOpen = (open) => {
		panel.hidden = !open;
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
	};

	setOpen(isCustom);

	// Sin foco automático: en el celular no abre el selector y ocultaría
	// el texto guía de los campos.
	toggle.addEventListener('click', () => setOpen(panel.hidden));

	desdeInput.addEventListener('change', () => {
		hastaInput.min = desdeInput.value || '';

		if (hastaInput.value && desdeInput.value && hastaInput.value < desdeInput.value) {
			hastaInput.value = desdeInput.value;
			syncEmpty(hastaInput);
		}
	});

	// Sin fechas, "Aplicar" equivale a "Todos" (URL sin parámetros vacíos).
	form.addEventListener('submit', (event) => {
		if (!desdeInput.value && !hastaInput.value) {
			event.preventDefault();
			window.location.href = baseUrl;
			return;
		}

		desdeInput.disabled = !desdeInput.value;
		hastaInput.disabled = !hastaInput.value;
	});

	// Al volver con "atrás" el navegador restaura la página tal cual quedó.
	window.addEventListener('pageshow', () => {
		desdeInput.disabled = false;
		hastaInput.disabled = false;
	});
}
