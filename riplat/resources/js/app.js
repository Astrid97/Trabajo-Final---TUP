import './bootstrap';
import { createIcons, House, ArrowLeftRight, Sparkles, CircleUserRound, Plus, LogOut, Eye, EyeOff, Download, Trash2, Pencil, Share, CalendarSearch, X } from 'lucide';
import { ArcElement, Chart, DoughnutController, Tooltip } from 'chart.js';
import { detectInstallPlatform, getInstallGuide } from './pwa-install-guide';

createIcons({ icons: { House, ArrowLeftRight, Sparkles, CircleUserRound, Plus, LogOut, Eye, EyeOff, Download, Trash2, Pencil, CalendarSearch, X } });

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

setupOfflineSync();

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
	const cuentaId = context.cuentaId;
	const statusText = document.getElementById('connection-status-text');
	const statusAction = document.getElementById('connection-status-action');
	let transientMessage = null;
	let transientTimer = null;
	let sessionExpired = false;
	let syncing = false;

	const plural = (count, singular, pluralForm) => `${count} ${count === 1 ? singular : pluralForm}`;

	function render() {
		const items = queue.forAccount(cuentaId);
		const pending = items.filter((item) => item.estado === 'pendiente').length;
		const rejected = items.length - pending;
		let message = '';
		let tone = 'info';
		let action = null;

		if (transientMessage) {
			({ message, tone, action } = transientMessage);
		} else if (!navigator.onLine) {
			tone = 'offline';
			message = pending
				? `Sin conexión · ${plural(pending, 'movimiento pendiente', 'movimientos pendientes')} de enviar`
				: 'Sin conexión · podés seguir cargando movimientos';
		} else if (syncing) {
			message = 'Sincronizando movimientos…';
		} else if (sessionExpired && pending) {
			tone = 'warning';
			message = `Tu sesión venció. Iniciá sesión de nuevo para enviar ${plural(pending, 'movimiento', 'movimientos')}.`;
			action = { label: 'Iniciar sesión', run: () => window.location.reload() };
		} else if (pending) {
			tone = 'warning';
			message = `${plural(pending, 'movimiento pendiente', 'movimientos pendientes')} de enviar`;
			action = { label: 'Reintentar', run: () => syncNow() };
		} else if (rejected) {
			tone = 'warning';
			message = `${plural(rejected, 'movimiento fue rechazado', 'movimientos fueron rechazados')}. Revisalos en Movimientos.`;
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

	let inFlight = null;

	async function syncNow({ silent = false } = {}) {
		// Si ya hay un envío en curso, se espera a que termine y se vuelve
		// a sincronizar: puede haber movimientos agregados mientras tanto.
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
		inFlight = queue.sync(cuentaId);

		try {
			result = await inFlight;
		} finally {
			inFlight = null;
			syncing = false;
		}

		sessionExpired = result?.motivo === 'sesion';

		if (!silent && result?.enviados) {
			notify(`Se ${result.enviados === 1 ? 'sincronizó' : 'sincronizaron'} ${plural(result.enviados, 'movimiento', 'movimientos')}.`, {
				tone: 'success',
				action: { label: 'Actualizar', run: () => window.location.reload() },
				duration: 0,
			});
		} else {
			render();
		}

		return result;
	}

	function flashAfterReload(message) {
		try {
			sessionStorage.setItem(FLASH_KEY, message);
		} catch {
			// Sin sessionStorage: se omite el aviso.
		}
	}

	window.RiplatOffline = { cuentaId, syncNow, notify, flashAfterReload };

	window.addEventListener(queue.CHANGE_EVENT, render);
	window.addEventListener('offline', render);
	window.addEventListener('online', () => syncNow());

	// Otra pestaña modificó la cola.
	window.addEventListener('storage', (event) => {
		if (event.key === null || event.key.startsWith('riplat:offline-queue')) {
			render();
		}
	});

	// Cerrar sesión con movimientos sin enviar.
	document.querySelectorAll('form[action$="/logout"]').forEach((logoutForm) => {
		logoutForm.addEventListener('submit', (event) => {
			const pending = queue.forAccount(cuentaId).length;

			if (pending && !confirm(`Tenés ${plural(pending, 'movimiento', 'movimientos')} sin sincronizar. Quedarán guardados en este dispositivo hasta que vuelvas a ingresar con esta cuenta. ¿Cerrar sesión igual?`)) {
				event.preventDefault();
				return;
			}

			// Sin sesión, la página offline no debe ofrecer cargar
			// movimientos en esta cuenta.
			queue.clearContext();
		});
	});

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

	syncNow();
}

Chart.register(ArcElement, DoughnutController, Tooltip);

const categoryChartData = document.getElementById('category-chart-data');
const categoryCanvas = document.getElementById('category-doughnut');

if (categoryChartData && categoryCanvas) {
	const categories = JSON.parse(categoryChartData.dataset.categories);
	const categoryColors = [
		'#11cec7',
		'#e87968',
		'#527aa5',
		'#d4a64a',
		'#65a982',
		'#8b79a8',
	];
	const currencyFormatter = new Intl.NumberFormat('es-AR', {
		style: 'currency',
		currency: 'ARS',
		maximumFractionDigits: 0,
	});

	document.querySelectorAll('#category-list .category-swatch').forEach((swatch, index) => {
		swatch.style.setProperty(
			'--category-color',
			categoryColors[index % categoryColors.length]
		);
	});

	new Chart(categoryCanvas, {
		type: 'doughnut',
		data: {
			labels: categories.map((category) => category.categoria),
			datasets: [{
				data: categories.map((category) => category.total),
				backgroundColor: categories.map((_, index) => (
					categoryColors[index % categoryColors.length]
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
