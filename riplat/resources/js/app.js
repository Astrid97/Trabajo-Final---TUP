import './bootstrap';
import { createIcons, House, ArrowLeftRight, Sparkles, CircleUserRound, Plus, LogOut, Eye, EyeOff, Download, Trash2, Pencil, Share, ChevronDown, Calendar } from 'lucide';
import { ArcElement, Chart, DoughnutController, Tooltip } from 'chart.js';
import { detectInstallPlatform, getInstallGuide } from './pwa-install-guide';
import { clearAll, deleteOtherSnapshots, getSnapshot, pull } from './offline/local-store';
import { buildView, evaluarGasto } from './offline/local-view';
import { clearPages, purgeOtherAccounts, warmPages } from './offline/page-cache';
import { setupLocalPages } from './offline/pages';
import { setupDateFilter } from './date-filter';

createIcons({ icons: { House, ArrowLeftRight, Sparkles, CircleUserRound, Plus, LogOut, Eye, EyeOff, Download, Trash2, Pencil, ChevronDown, Calendar } });

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
	const targetId = button.dataset.passwordToggle;
	const input = document.getElementById(targetId);

	if (!input) {
		return;
	}

	button.addEventListener('click', () => {
		const isHidden = input.type === 'password';
		input.type = isHidden ? 'text' : 'password';
		button.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
		button.setAttribute('aria-label', isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña');

		const showIcon = button.querySelector('[data-icon-show]');
		const hideIcon = button.querySelector('[data-icon-hide]');

		if (showIcon && hideIcon) {
			showIcon.hidden = isHidden;
			hideIcon.hidden = !isHidden;
		}
	});
});

const pwaInstallControl = document.getElementById('pwa-install-control');
const pwaInstallButton = document.getElementById('pwa-install-button');
const pwaInstallHelp = document.getElementById('pwa-install-help');
let pendingInstallPrompt = null;

if (pwaInstallControl && pwaInstallButton && pwaInstallHelp) {
	const standaloneQuery = window.matchMedia('(display-mode: standalone)');
	const updateInstallControl = () => {
		pwaInstallControl.hidden = standaloneQuery.matches
			|| window.navigator.standalone === true;
	};

	updateInstallControl();
	standaloneQuery.addEventListener('change', updateInstallControl);

	window.addEventListener('beforeinstallprompt', (event) => {
		event.preventDefault();
		pendingInstallPrompt = event;
		pwaInstallHelp.hidden = true;
		pwaInstallButton.setAttribute('aria-expanded', 'false');
		pwaInstallButton.querySelector('span').textContent = 'Instalar app';
	});

	window.addEventListener('appinstalled', () => {
		pendingInstallPrompt = null;
		pwaInstallControl.hidden = true;
	});

	const helpTitle = document.getElementById('pwa-install-help-title');
	const helpSteps = document.getElementById('pwa-install-steps');
	const helpNote = document.getElementById('pwa-install-note');
	const helpClose = document.getElementById('pwa-install-help-close');

	const platformKey = detectInstallPlatform({
		userAgent: navigator.userAgent,
		platform: navigator.platform,
		maxTouchPoints: navigator.maxTouchPoints,
	});

	// En iPhone/iPad la instalación es manual desde Compartir.
	if (platformKey.startsWith('ios-')) {
		pwaInstallButton.querySelector('span').textContent = 'Cómo instalar';
	}

	const renderGuide = () => {
		const guide = getInstallGuide(platformKey);
		helpTitle.textContent = guide.title;
		helpSteps.replaceChildren();

		guide.steps.forEach((step) => {
			const item = document.createElement('li');

			step.split('{share}').forEach((chunk, index) => {
				if (index > 0) {
					const icon = document.createElement('i');
					icon.dataset.lucide = 'share';
					icon.className = 'pwa-install-inline-icon';
					icon.setAttribute('aria-label', 'Compartir');
					item.append(icon);
				}

				item.append(document.createTextNode(chunk));
			});

			helpSteps.append(item);
		});

		helpNote.textContent = guide.note || '';
		helpNote.hidden = !guide.note;
		createIcons({ icons: { Share }, root: helpSteps });
	};

	const setHelpOpen = (open) => {
		if (open) {
			renderGuide();
		}

		pwaInstallHelp.hidden = !open;
		pwaInstallButton.setAttribute('aria-expanded', open ? 'true' : 'false');
	};

	helpClose.addEventListener('click', () => {
		setHelpOpen(false);
		pwaInstallButton.focus();
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !pwaInstallHelp.hidden) {
			setHelpOpen(false);
		}
	});

	document.addEventListener('click', (event) => {
		if (!pwaInstallHelp.hidden && !pwaInstallControl.contains(event.target)) {
			setHelpOpen(false);
		}
	});

	pwaInstallButton.addEventListener('click', async () => {
		if (!pendingInstallPrompt) {
			setHelpOpen(pwaInstallHelp.hidden);
			return;
		}

		await pendingInstallPrompt.prompt();
		await pendingInstallPrompt.userChoice;
		pendingInstallPrompt = null;
	});
}


if ('serviceWorker' in navigator) {
	window.addEventListener('load', () => {
		navigator.serviceWorker.register('/sw.js', {
			scope: '/',
			updateViaCache: 'none',
		}).catch((error) => {
			console.error('No se pudo registrar el service worker de Riplat.', error);
		});
	});

	// El service worker recibe el evento "sync" y pide a la página que
	// envíe la cola (LocalStorage solo es accesible desde aquí).
	navigator.serviceWorker.addEventListener('message', (event) => {
		if (event.data?.type === 'riplat:sync-queue') {
			window.RiplatOffline?.syncNow();
		}
	});
}

Chart.register(ArcElement, DoughnutController, Tooltip);

const CATEGORY_COLORS = [
	'#11cec7',
	'#e87968',
	'#527aa5',
	'#d4a64a',
	'#65a982',
	'#8b79a8',
];
let categoryChart = null;

/** Gráfico de gastos por categoría (dashboard). Se puede volver a dibujar. */
function drawCategoryChart(canvas, categories) {
	const currencyFormatter = new Intl.NumberFormat('es-AR', {
		style: 'currency',
		currency: 'ARS',
		maximumFractionDigits: 0,
	});

	categoryChart?.destroy();

	document.querySelectorAll('#category-list .category-swatch').forEach((swatch, index) => {
		swatch.style.setProperty(
			'--category-color',
			CATEGORY_COLORS[index % CATEGORY_COLORS.length]
		);
	});

	categoryChart = new Chart(canvas, {
		type: 'doughnut',
		data: {
			labels: categories.map((category) => category.categoria),
			datasets: [{
				data: categories.map((category) => category.total),
				backgroundColor: categories.map((_, index) => (
					CATEGORY_COLORS[index % CATEGORY_COLORS.length]
				)),
				borderColor: '#ffffff',
				borderWidth: 3,
				borderRadius: 3,
				hoverOffset: 5,
			}],
		},
		options: {
			responsive: true,
			maintainAspectRatio: false,
			cutout: '72%',
			plugins: {
				legend: {
					display: false,
				},
				tooltip: {
					callbacks: {
						label(context) {
							const amount = context.parsed;
							const percentage = categories[context.dataIndex].porcentaje;

							return ` ${currencyFormatter.format(amount)} (${percentage.toLocaleString('es-AR')}%)`;
						},
					},
				},
			},
		},
	});
}

const categoryChartData = document.getElementById('category-chart-data');
const categoryCanvas = document.getElementById('category-doughnut');

if (categoryChartData && categoryCanvas) {
	drawCategoryChart(categoryCanvas, JSON.parse(categoryChartData.dataset.categories));
}

setupDateFilter();
setupOfflineSync();

/*
 * MODO SIN CONEXIÓN
 *
 * - Con conexión: se envían los cambios pendientes, se descargan los datos
 *   a la base local (IndexedDB) y se guardan copias de las pantallas.
 * - Sin conexión (o con el servidor caído): el service worker sirve la copia
 *   de la pantalla y acá se reemplazan sus datos por los locales, con los
 *   cambios pendientes aplicados. Todo cambio pasa por la cola de salida.
 * - Al volver la conexión se envía la cola en orden y se actualiza todo.
 */
function setupOfflineSync() {
	const queue = window.RiplatOfflineQueue;
	const contextNode = document.getElementById('riplat-offline-context');
	const statusBox = document.getElementById('connection-status');

	if (!queue || !contextNode || !statusBox) {
		return;
	}

	let context = null;

	try {
		context = JSON.parse(contextNode.textContent);
	} catch {
		return;
	}

	if (!context?.cuentaId) {
		return;
	}

	queue.saveContext(context);

	const FLASH_KEY = 'riplat:flash';
	const PROBE_INTERVAL_MS = 15000;
	const cuentaId = context.cuentaId;
	// La pantalla es una copia guardada (la sirvió el service worker).
	const offlinePage = Boolean(document.querySelector('meta[name="riplat-offline-page"]'));
	const statusText = document.getElementById('connection-status-text');
	const statusAction = document.getElementById('connection-status-action');
	const subscribers = new Set();
	let transientMessage = null;
	let transientTimer = null;
	let sessionExpired = false;
	let syncing = false;
	let serverReachable = !offlinePage;
	let snapshot = null;
	let localMode = offlinePage;
	let probeTimer = null;

	const plural = (count, singular, pluralForm) => `${count} ${count === 1 ? singular : pluralForm}`;
	const isOffline = () => !navigator.onLine || !serverReachable;
	const pendingOps = () => queue.forAccount(cuentaId).filter((item) => item.estado === 'pendiente');

	function savedAtLabel() {
		if (!snapshot?.sincronizadoEn) {
			return '';
		}

		const date = new Date(snapshot.sincronizadoEn);

		return ` · datos del ${date.toLocaleDateString('es-AR', { day: '2-digit', month: '2-digit' })} `
			+ date.toLocaleTimeString('es-AR', { hour: '2-digit', minute: '2-digit' });
	}

	function currentView() {
		// Sin datos locales todavía: alcanza con las categorías para
		// describir los cambios pendientes.
		return buildView(snapshot || { categorias: context.categorias, movimientos: [] }, queue.forAccount(cuentaId));
	}

	function emit() {
		// Con cambios sin enviar, la pantalla pasa a mostrar los datos locales
		// (los del servidor todavía no los incluyen).
		if (snapshot && !localMode && pendingOps().length) {
			localMode = true;
		}

		const state = { view: currentView(), local: Boolean(snapshot) && localMode };
		subscribers.forEach((fn) => fn(state));
	}

	function subscribe(fn) {
		subscribers.add(fn);
	}

	function render() {
		const items = queue.forAccount(cuentaId);
		const pending = items.filter((item) => item.estado === 'pendiente').length;
		const rejected = items.length - pending;
		let message = '';
		let tone = 'info';
		let action = null;

		if (transientMessage) {
			({ message, tone, action } = transientMessage);
		} else if (isOffline()) {
			tone = 'offline';
			message = pending
				? `Sin conexión · ${plural(pending, 'cambio pendiente', 'cambios pendientes')} de enviar`
				: `Sin conexión · podés seguir usando Riplat${savedAtLabel()}`;
		} else if (syncing) {
			message = 'Sincronizando…';
		} else if (sessionExpired && pending) {
			tone = 'warning';
			message = `Tu sesión venció. Iniciá sesión de nuevo para enviar ${plural(pending, 'cambio', 'cambios')}.`;
			action = { label: 'Iniciar sesión', run: () => window.location.reload() };
		} else if (pending) {
			tone = 'warning';
			message = `${plural(pending, 'cambio pendiente', 'cambios pendientes')} de enviar`;
			action = { label: 'Reintentar', run: () => syncNow() };
		} else if (rejected) {
			tone = 'warning';
			message = `${plural(rejected, 'cambio fue rechazado', 'cambios fueron rechazados')}. Revisalos en Movimientos.`;
		}

		statusBox.hidden = !message;
		statusBox.dataset.tone = tone;
		statusText.textContent = message;
		statusAction.hidden = !action;

		if (action) {
			statusAction.textContent = action.label;
			statusAction.onclick = action.run;
		}
	}

	function notify(message, { tone = 'info', action = null, duration = 6000 } = {}) {
		transientMessage = { message, tone, action };
		clearTimeout(transientTimer);
		render();

		if (duration) {
			transientTimer = setTimeout(() => {
				transientMessage = null;
				render();
			}, duration);
		}
	}

	function setServerReachable(reachable) {
		if (serverReachable === reachable) {
			return;
		}

		serverReachable = reachable;
		render();
		emit();

		if (!reachable) {
			startProbe();
		}
	}

	/*
	 * Con el servidor caído (aunque haya internet) se consulta cada tanto
	 * /up. Cuando responde: si la pantalla es una copia guardada se recarga
	 * la real; si no, se envían los cambios pendientes.
	 */
	function startProbe() {
		if (probeTimer) {
			return;
		}

		probeTimer = setInterval(probeServer, PROBE_INTERVAL_MS);
	}

	async function probeServer() {
		if (!navigator.onLine) {
			return;
		}

		try {
			const response = await fetch('/up', { cache: 'no-store', credentials: 'same-origin' });

			if (!response.ok) {
				return;
			}
		} catch {
			return;
		}

		clearInterval(probeTimer);
		probeTimer = null;

		if (offlinePage) {
			window.location.reload();
			return;
		}

		serverReachable = true;
		syncNow();
	}

	async function refreshLocalData() {
		const fresh = await pull(cuentaId);

		if (fresh) {
			snapshot = fresh;
			emit();
			render();
		}

		return fresh;
	}

	function reportOutcome(result, silent) {
		const messages = [];

		if (result.conflictos.length) {
			messages.push(`${plural(result.conflictos.length, 'cambio reemplazó', 'cambios reemplazaron')} una modificación hecha desde otro dispositivo o desde el chat.`);
		}

		if (result.descartados.length) {
			messages.push(`${plural(result.descartados.length, 'cambio se descartó', 'cambios se descartaron')} porque ese movimiento ya había sido eliminado.`);
		}

		if (messages.length) {
			notify(messages.join(' '), { tone: 'warning', duration: 10000 });
			return;
		}

		if (!silent && result.enviados) {
			const message = `Se ${result.enviados === 1 ? 'sincronizó' : 'sincronizaron'} ${plural(result.enviados, 'cambio', 'cambios')}.`;

			// Si la pantalla muestra los datos locales ya están al día; si
			// la dibujó el servidor antes de enviar, hay que recargarla.
			notify(message, localMode && snapshot
				? { tone: 'success' }
				: { tone: 'success', action: { label: 'Actualizar', run: () => window.location.reload() }, duration: 0 });
		}
	}

	let inFlight = null;

	async function syncNow({ silent = false } = {}) {
		// Si ya hay un envío en curso, se espera a que termine y se vuelve
		// a sincronizar: puede haber cambios agregados mientras tanto.
		while (inFlight) {
			await inFlight.catch(() => null);
		}

		if (!navigator.onLine) {
			render();
			return null;
		}

		syncing = true;
		render();

		let result = null;
		let run = null;

		inFlight = run = (async () => {
			result = await queue.sync(cuentaId);

			if (result.motivo === 'sin-conexion') {
				setServerReachable(false);
				return;
			}

			if (result.motivo === 'sesion') {
				setServerReachable(true);
				return;
			}

			// Después de enviar, se baja lo que cambió (incluye lo enviado).
			if (await refreshLocalData()) {
				setServerReachable(true);
				return;
			}

			// No se pudo descargar: se distingue servidor caído de otro error.
			const up = await fetch('/up', { cache: 'no-store' })
				.then((response) => response.ok)
				.catch(() => false);
			setServerReachable(up);
		})();

		try {
			await run;
		} finally {
			inFlight = null;
			syncing = false;
		}

		emit();

		sessionExpired = result?.motivo === 'sesion';

		if (result) {
			reportOutcome(result, silent);
		}

		render();

		return result;
	}

	/**
	 * Después de encolar un cambio: si hay servidor lo envía enseguida.
	 * Devuelve { estado: 'enviado' | 'rechazado' | 'descartado' | 'pendiente' | 'local' | 'error' }.
	 */
	async function submitChange(item) {
		if (!item) {
			return { estado: 'error' };
		}

		if (item.local) {
			return { estado: 'local' };
		}

		// Con internet se intenta aunque el servidor no respondiera antes.
		if (!navigator.onLine) {
			return { estado: 'pendiente' };
		}

		await syncNow({ silent: true });

		const queued = queue.find(item.id);

		if (queued?.estado === 'rechazado') {
			return { estado: 'rechazado', error: queued.error };
		}

		if (queued) {
			return { estado: 'pendiente' };
		}

		const outcome = queue.outcome(item.id);

		if (outcome?.estado === 'descartado') {
			return { estado: 'descartado', error: outcome.error };
		}

		return { estado: 'enviado', conflicto: Boolean(outcome?.conflicto) };
	}

	function flashAfterReload(message) {
		try {
			sessionStorage.setItem(FLASH_KEY, message);
		} catch {
			// Sin sessionStorage: se omite el aviso.
		}
	}

	/** Borra los datos financieros guardados en el dispositivo. */
	function clearDeviceData() {
		queue.clearContext();
		return Promise.all([clearAll(), clearPages()]);
	}

	function refreshIcons(root) {
		createIcons({ icons: { Pencil, Trash2 }, root });
	}

	window.RiplatOffline = {
		cuentaId,
		queue,
		offlinePage,
		isOffline,
		hasPendingChanges: () => pendingOps().length > 0,
		syncNow,
		submitChange,
		subscribe,
		getView: currentView,
		hasLocalData: () => Boolean(snapshot),
		evaluarGastoLocal: (monto) => evaluarGasto(currentView(), monto),
		notify,
		flashAfterReload,
		clearDeviceData,
		refreshIcons,
		drawCategoryChart,
	};

	setupLocalPages(window.RiplatOffline);

	window.addEventListener(queue.CHANGE_EVENT, () => {
		render();

		// Durante el envío se redibuja al final, con los datos ya descargados
		// (si no, un cambio recién enviado "desaparecería" por un instante).
		if (!syncing) {
			emit();
		}
	});
	window.addEventListener('offline', () => {
		render();
		emit();
	});
	window.addEventListener('online', () => {
		if (offlinePage) {
			// La copia guardada no tiene la sesión al día: se carga la real.
			probeServer();
			return;
		}

		syncNow();
	});

	// Otra pestaña modificó la cola.
	window.addEventListener('storage', (event) => {
		if (event.key === null || event.key.startsWith('riplat:offline-queue')) {
			render();
			emit();
		}
	});

	// Cerrar sesión: requiere al servidor y borra los datos del dispositivo.
	document.querySelectorAll('form[action$="/logout"]').forEach((logoutForm) => {
		logoutForm.addEventListener('submit', (event) => {
			event.preventDefault();

			if (isOffline()) {
				notify('Necesitás conexión para cerrar sesión.', { tone: 'offline' });
				return;
			}

			const pending = queue.forAccount(cuentaId).length;

			if (pending && !confirm(`Tenés ${plural(pending, 'cambio', 'cambios')} sin sincronizar. Quedarán guardados en este dispositivo hasta que vuelvas a ingresar con esta cuenta. ¿Cerrar sesión igual?`)) {
				return;
			}

			clearDeviceData().finally(() => logoutForm.submit());
		});
	});

	if (offlinePage) {
		// Los avisos que traía la copia guardada ya no corresponden.
		document.querySelectorAll('.main-content .alert-success, .main-content .alert-error, .profile-success')
			.forEach((node) => node.remove());
		startProbe();
	}

	let flash = null;

	try {
		flash = sessionStorage.getItem(FLASH_KEY);
		sessionStorage.removeItem(FLASH_KEY);
	} catch {
		flash = null;
	}

	if (flash) {
		notify(flash, { tone: 'success' });
	} else {
		render();
	}

	// Primero se muestran los datos locales; después, si hay servidor,
	// se envían los cambios y se actualiza la base local.
	getSnapshot(cuentaId).then((saved) => {
		snapshot = saved;
		emit();
		render();

		if (offlinePage) {
			return;
		}

		deleteOtherSnapshots(cuentaId);
		purgeOtherAccounts(cuentaId);

		syncNow().then(() => {
			if (serverReachable) {
				warmPages(cuentaId);
			}
		});
	});
}
