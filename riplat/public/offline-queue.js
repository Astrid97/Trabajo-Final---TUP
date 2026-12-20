/*
 * Riplat - cola de salida (outbox) para funcionar sin conexion.
 *
 * Cada cambio que hace el usuario (alta, edicion o eliminacion de un
 * movimiento, saldo minimo) se guarda primero aca, en LocalStorage, y se
 * envia al servidor en orden cuando hay conexion. Mientras tanto la app
 * muestra los datos locales con estos cambios ya aplicados.
 *
 *  - crear:        lleva un client_uuid (el id del item) para que el servidor
 *                  no lo registre dos veces aunque se reintente.
 *  - editar:       lleva la version del movimiento que conocia el
 *                  dispositivo; si en el servidor cambio, se aplica igual
 *                  (gana el ultimo cambio) y se avisa.
 *  - eliminar:     idem; si ya estaba eliminado no hay nada que hacer.
 *  - saldo_minimo: solo importa el ultimo valor.
 *
 * Los cambios sobre algo que todavia no se envio se combinan: editar un
 * movimiento creado sin conexion modifica su alta, y eliminarlo la descarta.
 *
 * El service worker no puede leer LocalStorage, asi que la sincronizacion
 * siempre la ejecuta una pagina abierta (al cargar, al recuperar la conexion
 * o cuando el service worker recibe el evento "sync" y avisa a las pestanas).
 *
 * Script clasico (sin modulos) para poder usarlo tambien desde offline.html.
 */
(function (global) {
    'use strict';

    // Se conserva la clave original: los items viejos (sin "op") son altas.
    var QUEUE_KEY = 'riplat:offline-queue:v1';
    var CONTEXT_KEY = 'riplat:offline-context:v1';
    var SYNC_TAG = 'riplat-sync-movimientos';
    var CHANGE_EVENT = 'riplat:offline-queue-change';

    var syncing = false;
    // Resultado del ultimo envio de cada item, para la pagina que lo encolo.
    var outcomes = {};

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

    function normalize(item) {
        if (!item.op) {
            item.op = 'crear';
        }

        return item;
    }

    function all() {
        var items = readJson(QUEUE_KEY, []);
        return Array.isArray(items) ? items.map(normalize) : [];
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

    function find(id) {
        return all().filter(function (item) {
            return item.id === id;
        })[0] || null;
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

    function movementData(datos) {
        var result = {};

        if (datos.tipo !== undefined) result.tipo = datos.tipo;
        if (datos.categoria_id !== undefined) result.categoria_id = Number(datos.categoria_id);
        if (datos.monto !== undefined) result.monto = Number(datos.monto);
        if (datos.fecha !== undefined) result.fecha = datos.fecha || todayIso();
        if (datos.descripcion !== undefined) result.descripcion = datos.descripcion || null;

        return result;
    }

    function newItem(cuentaId, op, extra) {
        return Object.assign({
            id: uuid(),
            op: op,
            cuentaId: cuentaId,
            creadoEn: new Date().toISOString(),
            estado: 'pendiente',
            error: null,
        }, extra);
    }

    function commit(items, item) {
        if (!save(items)) {
            return null;
        }

        requestBackgroundSync();
        return item;
    }

    /**
     * Alta de un movimiento. Devuelve el item guardado o null si el
     * navegador no permite usar LocalStorage.
     */
    function enqueue(cuentaId, datos) {
        var item = newItem(cuentaId, 'crear', {
            datos: {
                tipo: datos.tipo,
                categoria_id: Number(datos.categoria_id),
                monto: Number(datos.monto),
                // Se fija la fecha al momento de la carga para que no quede
                // registrada con el dia en que se sincroniza.
                fecha: datos.fecha || todayIso(),
                descripcion: datos.descripcion || null,
            },
        });

        var items = all();
        items.push(item);

        return commit(items, item);
    }

    /**
     * Edicion. target: { movimientoId, clientUuid, version }.
     *  - movimientoId: id en el servidor (null si se creo sin conexion).
     *  - clientUuid: id del alta pendiente, si todavia no se envio.
     */
    function enqueueEdit(cuentaId, target, datos) {
        var items = all();
        var cambios = movementData(datos);
        var pendingCreate = target.clientUuid && items.filter(function (item) {
            return item.op === 'crear' && item.id === target.clientUuid;
        })[0];

        if (pendingCreate) {
            pendingCreate.datos = Object.assign({}, pendingCreate.datos, cambios);
            pendingCreate.estado = 'pendiente';
            pendingCreate.error = null;
            return commit(items, pendingCreate);
        }

        if (!target.movimientoId) {
            return null;
        }

        var previous = items.filter(function (item) {
            return item.op === 'editar' && item.movimientoId === target.movimientoId;
        })[0];

        if (previous) {
            // Se conserva la version original: es la que vio el usuario
            // antes del primer cambio.
            previous.datos = Object.assign({}, previous.datos, cambios);
            previous.estado = 'pendiente';
            previous.error = null;
            return commit(items, previous);
        }

        var item = newItem(cuentaId, 'editar', {
            movimientoId: target.movimientoId,
            version: target.version || null,
            datos: cambios,
        });
        items.push(item);

        return commit(items, item);
    }

    /**
     * Eliminacion (anulacion). Devuelve el item encolado, o { local: true }
     * si era un alta que todavia no se habia enviado (se descarta y listo).
     */
    function enqueueDelete(cuentaId, target) {
        var items = all();

        if (target.clientUuid && items.some(function (item) {
            return item.op === 'crear' && item.id === target.clientUuid;
        })) {
            save(items.filter(function (item) {
                return item.id !== target.clientUuid;
            }));
            return { local: true };
        }

        if (!target.movimientoId) {
            return null;
        }

        var previousEdit = items.filter(function (item) {
            return item.op === 'editar' && item.movimientoId === target.movimientoId;
        })[0];

        // Las ediciones pendientes ya no importan: el movimiento se elimina.
        items = items.filter(function (item) {
            return !(item.movimientoId === target.movimientoId
                && (item.op === 'editar' || item.op === 'eliminar'));
        });

        var item = newItem(cuentaId, 'eliminar', {
            movimientoId: target.movimientoId,
            version: (previousEdit && previousEdit.version) || target.version || null,
            datos: {},
        });
        items.push(item);

        return commit(items, item);
    }

    function enqueueMinimumBalance(cuentaId, monto) {
        var items = all().filter(function (item) {
            return !(item.op === 'saldo_minimo' && item.cuentaId === cuentaId);
        });
        var item = newItem(cuentaId, 'saldo_minimo', {
            datos: { monto: Number(monto) },
        });
        items.push(item);

        return commit(items, item);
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

        return (body && body.message) || 'El servidor rechazó el cambio.';
    }

    function describe(item) {
        if (item.op === 'saldo_minimo') {
            return 'el saldo mínimo';
        }

        if (item.op === 'eliminar') {
            return 'la eliminación de un movimiento';
        }

        if (item.op === 'editar') {
            return 'la edición de un movimiento';
        }

        return 'un movimiento';
    }

    function requestFor(item) {
        if (item.op === 'editar') {
            return {
                url: '/movimientos/' + item.movimientoId,
                method: 'PUT',
                body: Object.assign({}, item.datos, item.version ? { version: item.version } : {}),
            };
        }

        if (item.op === 'eliminar') {
            return {
                url: '/movimientos/' + item.movimientoId,
                method: 'DELETE',
                body: item.version ? { version: item.version } : {},
            };
        }

        if (item.op === 'saldo_minimo') {
            return {
                url: '/financial-context/' + item.cuentaId + '/saldo-minimo',
                method: 'PUT',
                body: { monto: item.datos.monto },
            };
        }

        return {
            url: '/movimientos',
            method: 'POST',
            body: Object.assign({}, item.datos, { client_uuid: item.id }),
        };
    }

    /**
     * Envia, en orden, los cambios pendientes de la cuenta indicada.
     * Resultado: { enviados, rechazados, pendientes, conflictos, descartados, motivo }
     *   conflictos:  cambios aplicados sobre algo que se habia modificado
     *                desde otro lado (gano este dispositivo).
     *   descartados: cambios que el servidor ya no podia aplicar (p. ej.
     *                editar un movimiento que se elimino desde otro lado).
     *   motivo: null | 'sin-conexion' | 'sesion' | 'en-curso' | 'sin-token'
     */
    function sync(cuentaId) {
        var result = {
            enviados: 0,
            rechazados: 0,
            pendientes: 0,
            conflictos: [],
            descartados: [],
            motivo: null,
        };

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

        pendientes.forEach(function (queued) {
            chain = chain.then(function (detener) {
                if (detener) {
                    result.pendientes += 1;
                    return true;
                }

                // Pudo cambiar mientras se enviaban los anteriores.
                var item = find(queued.id);

                if (!item || item.estado !== 'pendiente') {
                    return false;
                }

                var request = requestFor(item);

                return global.fetch(request.url, {
                    method: request.method,
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token,
                    },
                    body: JSON.stringify(request.body),
                }).then(function (response) {
                    if (response.ok) {
                        return response.json()
                            .catch(function () { return null; })
                            .then(function (body) {
                                remove(item.id);
                                result.enviados += 1;
                                outcomes[item.id] = { estado: 'enviado' };

                                if (body && body.conflicto) {
                                    result.conflictos.push(item);
                                    outcomes[item.id].conflicto = true;
                                }

                                return false;
                            });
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

                    return response.json()
                        .catch(function () { return null; })
                        .then(function (body) {
                            var deletedElsewhere = item.op === 'editar'
                                && (response.status === 404
                                    || (body && body.errors && body.errors.estado));
                            var missing = item.op === 'eliminar' && response.status === 404;

                            if (deletedElsewhere || missing) {
                                // Gana el servidor: el movimiento ya no existe
                                // o se elimino desde otro lado.
                                remove(item.id);
                                result.descartados.push(item);
                                outcomes[item.id] = {
                                    estado: 'descartado',
                                    error: 'Ese movimiento ya había sido eliminado, así que se descartó tu cambio.',
                                };
                                return false;
                            }

                            // 4xx: datos invalidos. No tiene sentido reintentar
                            // automaticamente; queda visible para que el
                            // usuario lo corrija o lo descarte.
                            var error = firstError(body);
                            update(item.id, { estado: 'rechazado', error: error });
                            result.rechazados += 1;
                            outcomes[item.id] = { estado: 'rechazado', error: error };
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

    function outcome(id) {
        return outcomes[id] || null;
    }

    global.RiplatOfflineQueue = {
        CHANGE_EVENT: CHANGE_EVENT,
        SYNC_TAG: SYNC_TAG,
        all: all,
        forAccount: forAccount,
        find: find,
        enqueue: enqueue,
        enqueueEdit: enqueueEdit,
        enqueueDelete: enqueueDelete,
        enqueueMinimumBalance: enqueueMinimumBalance,
        remove: remove,
        sync: sync,
        outcome: outcome,
        describe: describe,
        getContext: getContext,
        saveContext: saveContext,
        clearContext: clearContext,
        uuid: uuid,
        todayIso: todayIso,
    };
})(window);
