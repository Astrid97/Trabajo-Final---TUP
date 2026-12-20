/*
 * Copias de las pantallas de la app (HTML) para abrirlas sin conexion.
 *
 * El service worker guarda cada pantalla que se visita con conexion; ademas,
 * al entrar se descargan en segundo plano las cuatro pantallas principales
 * para que esten disponibles aunque el usuario no las haya abierto.
 * Sin conexion se muestran esas copias y la app reemplaza los datos por los
 * de la base local. Debe usar el mismo nombre de cache que public/sw.js.
 */

export const PAGES_CACHE = 'riplat-pages-v1';

const WARM_KEY = 'riplat:pages-warm:';
const WARM_INTERVAL_MS = 10 * 60 * 1000;

export function appPages(cuentaId) {
	return [
		`/dashboard/${cuentaId}`,
		`/movimientos/${cuentaId}`,
		`/chat-ia/${cuentaId}`,
		`/perfil/${cuentaId}`,
	];
}

function cachesAvailable() {
	return 'caches' in window;
}

export async function warmPages(cuentaId, { force = false } = {}) {
	if (!cachesAvailable()) {
		return;
	}

	try {
		const last = Number(localStorage.getItem(WARM_KEY + cuentaId) || 0);

		if (!force && Date.now() - last < WARM_INTERVAL_MS) {
			return;
		}

		localStorage.setItem(WARM_KEY + cuentaId, String(Date.now()));
	} catch {
		// Sin LocalStorage se descargan igual.
	}

	const cache = await caches.open(PAGES_CACHE);

	await Promise.all(appPages(cuentaId).map(async (path) => {
		try {
			const response = await fetch(path, {
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { 'Accept': 'text/html' },
			});
			const isHtml = (response.headers.get('Content-Type') || '').includes('text/html');

			// Una sesion vencida redirige al login: no se guarda.
			if (response.ok && !response.redirected && isHtml) {
				await cache.put(path, response);
			}
		} catch {
			// Sin conexion: queda la copia anterior.
		}
	}));
}

/** Borra las pantallas guardadas de otras cuentas (otro usuario en el mismo dispositivo). */
export async function purgeOtherAccounts(cuentaId) {
	if (!cachesAvailable()) {
		return;
	}

	try {
		const allowed = new Set(appPages(cuentaId));
		const cache = await caches.open(PAGES_CACHE);
		const keys = await cache.keys();

		await Promise.all(keys
			.filter((request) => !allowed.has(new URL(request.url).pathname))
			.map((request) => cache.delete(request)));
	} catch {
		// Nada que limpiar.
	}
}

export async function clearPages() {
	if (!cachesAvailable()) {
		return;
	}

	try {
		await caches.delete(PAGES_CACHE);
		Object.keys(localStorage)
			.filter((key) => key.startsWith(WARM_KEY))
			.forEach((key) => localStorage.removeItem(key));
	} catch {
		// Nada que limpiar.
	}
}
