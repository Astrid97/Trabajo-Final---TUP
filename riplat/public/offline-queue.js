/*
 * Riplat - cola offline de movimientos.
 *
 * Guarda en LocalStorage los movimientos cargados sin conexion y los envia
 * al servidor cuando vuelve la red. Cada movimiento lleva un client_uuid:
 * el backend lo usa para no registrarlo dos veces aunque se reintente.
 *
 * El service worker no puede leer LocalStorage, asi que la sincronizacion
 * siempre la ejecuta una pagina abierta (al cargar, al recuperar la conexion
 * o cuando el service worker recibe el evento "sync" y avisa a las pestanas).
 *
 * Script clasico (sin modulos) para poder usarlo tambien desde offline.html.
 */
(function (global) {
    'use strict';

    var QUEUE_KEY = 'riplat:offline-queue:v1';
    var CONTEXT_KEY = 'riplat:offline-context:v1';
    var SYNC_TAG = 'riplat-sync-movimientos';
    var STORE_URL = '/movimientos';
    var CHANGE_EVENT = 'riplat:offline-queue-change';

    var syncing = false;

    function readJson(key, fallback) {
        try {
            var raw = global.localStorage.getItem(key);
            return raw ? JSON.parse(raw) : fallback;
        } catch (error) {
            return fallback;
        }
    }

    function writeJson(key, value) {
        try {
            global.localStorage.setItem(key, JSON.stringify(value));
            return true;
        } catch (error) {
            return false;
        }
    }

    function notifyChange() {
        global.dispatchEvent(new CustomEvent(CHANGE_EVENT, { detail: { items: all() } }));
    }

    function uuid() {
        if (global.crypto && typeof global.crypto.randomUUID === 'function') {
            return global.crypto.randomUUID();
        }

        // Fallback RFC 4122 v4 para navegadores sin randomUUID.
        var bytes = new Uint8Array(16);
        global.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        var hex = Array.prototype.map.call(bytes, function (b) {
            return ('0' + b.toString(16)).slice(-2);
        }).join('');

        return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16)
            + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }

    function todayIso() {
        var now = new Date();
        var offset = now.getTimezoneOffset() * 60000;
        return new Date(now.getTime() - offset).toISOString().slice(0, 10);
    }

    function all() {
        var items = readJson(QUEUE_KEY, []);
        return Array.isArray(items) ? items : [];
    }

    function save(items) {
        var ok = writeJson(QUEUE_KEY, items);
        notifyChange();
        return ok;
    }

    function forAccount(cuentaId) {
        return all().filter(function (item) {
            return item.cuentaId === cuentaId;
        });
    }

    function getContext() {
        return readJson(CONTEXT_KEY, null);
    }

    function saveContext(context) {
        if (!context || !context.cuentaId) {
            return;
        }

        writeJson(CONTEXT_KEY, {
            cuentaId: context.cuentaId,
            categorias: Array.isArray(context.categorias) ? context.categorias : [],
            guardadoEn: new Date().toISOString(),
        });
    }

    function clearContext() {
        try {
            global.localStorage.removeItem(CONTEXT_KEY);
        } catch (error) {
            // Sin almacenamiento disponible: nada que limpiar.
        }
    }

    function requestBackgroundSync() {
        if (!('serviceWorker' in global.navigator)) {
            return;
        }

        global.navigator.serviceWorker.ready
            .then(function (registration) {
                if (registration.sync && typeof registration.sync.register === 'function') {
                    return registration.sync.register(SYNC_TAG);
                }

                return null;
            })
            .catch(function () {
                // Background Sync no disponible (Safari/Firefox): se sincroniza
                // con el evento "online" o al volver a abrir la app.
            });
    }

    /**
     * Agrega un movimiento a la cola. Devuelve el item guardado o null si
     * el navegador no permite usar LocalStorage.
     */
    function enqueue(cuentaId, datos) {
        var item = {
            id: uuid(),
            cuentaId: cuentaId,
            creadoEn: new Date().toISOString(),
            estado: 'pendiente',
            error: null,
            datos: {
                tipo: datos.tipo,
                categoria_id: Number(datos.categoria_id),
                monto: Number(datos.monto),
                // Se fija la fecha al momento de la carga para que no quede
                // registrada con el dia en que se sincroniza.
                fecha: datos.fecha || todayIso(),
                descripcion: datos.descripcion || null,
            },
        };

        var items = all();
        items.push(item);

        if (!save(items)) {
            return null;
        }

        requestBackgroundSync();

        return item;
    }

    function remove(id) {
        save(all().filter(function (item) {
            return item.id !== id;
        }));
    }

    function update(id, changes) {
        save(all().map(function (item) {
            return item.id === id ? Object.assign({}, item, changes) : item;
        }));
    }

    function csrfToken() {
        var meta = global.document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : null;
    }

    function firstError(body) {
        if (body && body.errors) {
            var keys = Object.keys(body.errors);
            if (keys.length && body.errors[keys[0]].length) {
                return body.errors[keys[0]][0];
            }
        }

        return (body && body.message) || 'El servidor rechazó el movimiento.';
    }

    /**
     * Envia los movimientos pendientes de la cuenta indicada.
     * Resultado: { enviados, rechazados, pendientes, motivo }
     *   motivo: null | 'sin-conexion' | 'sesion' | 'en-curso' | 'sin-token'
     */
    function sync(cuentaId) {
        var result = { enviados: 0, rechazados: 0, pendientes: 0, motivo: null };

        if (syncing) {
            result.motivo = 'en-curso';
            return Promise.resolve(result);
        }

        var token = csrfToken();
        var pendientes = forAccount(cuentaId).filter(function (item) {
            return item.estado === 'pendiente';
        });

        if (!pendientes.length) {
            return Promise.resolve(result);
        }

        if (!token) {
            result.motivo = 'sin-token';
            result.pendientes = pendientes.length;
            return Promise.resolve(result);
        }

        syncing = true;

        var chain = Promise.resolve(false);

        pendientes.forEach(function (item) {
            chain = chain.then(function (detener) {
                if (detener) {
                    result.pendientes += 1;
                    return true;
                }

                return global.fetch(STORE_URL, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token,
                    },
                    body: JSON.stringify(Object.assign({}, item.datos, {
                        client_uuid: item.id,
                    })),
                }).then(function (response) {
                    if (response.ok) {
                        remove(item.id);
                        result.enviados += 1;
                        return false;
                    }

                    if (response.status === 401 || response.status === 419) {
                        // Sesion vencida: se conserva todo para reintentar
                        // despues de iniciar sesion de nuevo.
                        result.motivo = 'sesion';
                        result.pendientes += 1;
                        return true;
                    }

                    if (response.status >= 500 || response.status === 429) {
                        result.pendientes += 1;
                        return true;
                    }

                    // 4xx: datos invalidos. No tiene sentido reintentar
                    // automaticamente; queda visible para que el usuario
                    // decida descartarlo.
                    return response.json()
                        .catch(function () { return null; })
                        .then(function (body) {
                            update(item.id, { estado: 'rechazado', error: firstError(body) });
                            result.rechazados += 1;
                            return false;
                        });
                }).catch(function () {
                    result.motivo = 'sin-conexion';
                    result.pendientes += 1;
                    return true;
                });
            });
        });

        return chain.then(function () {
            syncing = false;
            return result;
        }, function (error) {
            syncing = false;
            throw error;
        });
    }

    global.RiplatOfflineQueue = {
        CHANGE_EVENT: CHANGE_EVENT,
        SYNC_TAG: SYNC_TAG,
        all: all,
        forAccount: forAccount,
        enqueue: enqueue,
        remove: remove,
        sync: sync,
        getContext: getContext,
        saveContext: saveContext,
        clearContext: clearContext,
        uuid: uuid,
        todayIso: todayIso,
    };
})(window);
