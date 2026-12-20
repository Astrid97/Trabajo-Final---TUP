/*
 * Base de datos local (IndexedDB) con la copia de los datos de la cuenta.
 *
 * Se guarda un "snapshot" por cuenta: categorias, movimientos (incluidos
 * los anulados), saldo minimo y la hora del servidor de la ultima
 * sincronizacion. Con eso la app puede dibujar todas sus pantallas sin
 * conexion. Los cambios hechos sin conexion NO se guardan aca: viven en la
 * cola de salida (offline-queue.js) y se aplican encima al mostrar.
 */

const DB_NAME = 'riplat-local';
const DB_VERSION = 1;
const STORE = 'snapshots';

let dbPromise = null;

function openDb() {
	if (!('indexedDB' in window)) {
		return Promise.reject(new Error('IndexedDB no disponible'));
	}

	if (!dbPromise) {
		dbPromise = new Promise((resolve, reject) => {
			const request = indexedDB.open(DB_NAME, DB_VERSION);

			request.onupgradeneeded = () => {
				const db = request.result;

				if (!db.objectStoreNames.contains(STORE)) {
					db.createObjectStore(STORE, { keyPath: 'cuentaId' });
				}
			};

			request.onsuccess = () => resolve(request.result);
			request.onerror = () => reject(request.error);
			request.onblocked = () => reject(new Error('IndexedDB bloqueada'));
		}).catch((error) => {
			dbPromise = null;
			throw error;
		});
	}

	return dbPromise;
}

function transaction(mode, run) {
	return openDb().then((db) => new Promise((resolve, reject) => {
		const tx = db.transaction(STORE, mode);
		const store = tx.objectStore(STORE);
		let result;

		Promise.resolve(run(store)).then((value) => {
			result = value;
		});

		tx.oncomplete = () => resolve(result);
		tx.onerror = () => reject(tx.error);
		tx.onabort = () => reject(tx.error);
	}));
}

function requestToPromise(request) {
	return new Promise((resolve, reject) => {
		request.onsuccess = () => resolve(request.result);
		request.onerror = () => reject(request.error);
	});
}

export function getSnapshot(cuentaId) {
	return transaction('readonly', (store) => requestToPromise(store.get(cuentaId)))
		.then((snapshot) => snapshot || null)
		.catch(() => null);
}

export function saveSnapshot(snapshot) {
	return transaction('readwrite', (store) => requestToPromise(store.put(snapshot)))
		.then(() => true)
		.catch(() => false);
}

/** Borra los datos de otras cuentas que hayan usado este dispositivo. */
export function deleteOtherSnapshots(cuentaId) {
	return transaction('readwrite', (store) => {
		const request = store.getAllKeys();

		// Se borra dentro del callback para que la transaccion siga activa.
		request.onsuccess = () => {
			request.result
				.filter((key) => key !== cuentaId)
				.forEach((key) => store.delete(key));
		};
	}).catch(() => null);
}

export function clearAll() {
	return transaction('readwrite', (store) => requestToPromise(store.clear()))
		.catch(() => null);
}

/**
 * Combina la respuesta de /api/sync con el snapshot que ya habia.
 * Los movimientos se reemplazan por id; si la respuesta es completa,
 * se descarta lo anterior.
 */
export function mergeSnapshot(previous, response) {
	const byId = new Map();

	if (previous && !response.completo) {
		previous.movimientos.forEach((movimiento) => byId.set(movimiento.id, movimiento));
	}

	response.movimientos.forEach((movimiento) => byId.set(movimiento.id, movimiento));

	return {
		cuentaId: response.cuenta.id,
		cuenta: response.cuenta,
		usuario: response.usuario,
		categorias: response.categorias,
		saldoMinimo: response.saldo_minimo,
		movimientos: Array.from(byId.values()),
		servidorHora: response.servidor_hora,
		sincronizadoEn: new Date().toISOString(),
	};
}

/**
 * Descarga los cambios desde la ultima sincronizacion y actualiza la base
 * local. Devuelve el snapshot nuevo, o null si no se pudo (sin conexion,
 * sesion vencida, servidor caido).
 */
export async function pull(cuentaId) {
	const previous = await getSnapshot(cuentaId);
	const params = previous?.servidorHora
		? `?desde=${encodeURIComponent(previous.servidorHora)}`
		: '';

	let response;

	try {
		response = await fetch(`/api/sync/${cuentaId}${params}`, {
			credentials: 'same-origin',
			cache: 'no-store',
			headers: {
				'Accept': 'application/json',
				'X-Requested-With': 'XMLHttpRequest',
			},
		});
	} catch {
		return null;
	}

	// Una sesion vencida redirige al login (HTML), no es un dato valido.
	if (!response.ok || response.redirected) {
		return null;
	}

	let body;

	try {
		body = await response.json();
	} catch {
		return null;
	}

	if (!body?.cuenta || body.cuenta.id !== cuentaId) {
		return null;
	}

	const snapshot = mergeSnapshot(previous, body);
	await saveSnapshot(snapshot);

	return snapshot;
}
