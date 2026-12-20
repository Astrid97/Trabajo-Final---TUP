@extends('layouts.app')

@section('title', 'Movimientos | Riplat')
@section('local-page', 'movimientos')

@section('content')

<header class="topbar">
    <div>
        <p class="eyebrow">Tu actividad</p>
        <h1>Movimientos</h1>
    </div>
</header>


{{-- MENSAJE DE ÉXITO --}}
@if(session('success'))
    <div class="alert-success">
        {{ session('success') }}
    </div>
@endif


{{-- ERRORES DE VALIDACIÓN --}}
@php
    $erroresMovimiento = collect($errors->getMessages())
        ->except(['fecha_desde', 'fecha_hasta'])
        ->flatten();
@endphp

@if($erroresMovimiento->isNotEmpty())
    <div class="alert-error">
        <strong>No pudimos registrar el movimiento.</strong>

        <ul>
            @foreach($erroresMovimiento as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif


{{-- MOVIMIENTOS CARGADOS SIN CONEXIÓN (los completa offline-queue.js) --}}
<section
    class="pending-movements"
    id="pending-movements"
    aria-labelledby="pending-movements-title"
    hidden
>
    <div class="pending-movements-header">
        <div>
            <p class="eyebrow">Sin sincronizar</p>
            <h3 id="pending-movements-title">Guardados en este dispositivo</h3>
        </div>

        <button type="button" class="secondary-button pending-retry" id="pending-retry">
            Enviar ahora
        </button>
    </div>

    <ul class="pending-list" id="pending-list"></ul>
</section>


<section class="panel">

    <div class="panel-header">
        <div>
            <p class="eyebrow">Historial</p>
            <h3>Tus movimientos</h3>
        </div>

        <span class="panel-count" id="movement-count">
            {{ $movimientos->count() }}
        </span>
    </div>

    @php
        $filtroDesde = old('fecha_desde', request('fecha_desde')) ?: null;
        $filtroHasta = old('fecha_hasta', request('fecha_hasta')) ?: null;
        $hayErrorFiltro = $errors->has('fecha_desde') || $errors->has('fecha_hasta');

        $periodoActivo = collect($periodos)->search(
            fn ($periodo) => $periodo['desde'] === $filtroDesde && $periodo['hasta'] === $filtroHasta
        );
        $personalizado = $periodoActivo === false || $hayErrorFiltro;

        $fechaCorta = fn ($fecha) => \Illuminate\Support\Carbon::parse($fecha)->format('d/m');
        $etiquetaPersonalizada = match (true) {
            $hayErrorFiltro || (! $filtroDesde && ! $filtroHasta) => 'Elegir fechas',
            $filtroDesde && $filtroHasta => $fechaCorta($filtroDesde).' – '.$fechaCorta($filtroHasta),
            (bool) $filtroDesde => 'Desde '.$fechaCorta($filtroDesde),
            default => 'Hasta '.$fechaCorta($filtroHasta),
        };
    @endphp

    {{-- Filtro por fechas: atajos + rango personalizado (ver resources/js/date-filter.js) --}}
    <form
        class="date-filter"
        method="GET"
        action="{{ route('movimientos.index', $cuentaId) }}"
        aria-label="Filtrar movimientos por fecha"
    >
        <div class="date-filter-chips" role="group" aria-label="Período">
            @foreach($periodos as $clave => $periodo)
                <a
                    href="{{ route('movimientos.index', array_filter([
                        'cuentaId' => $cuentaId,
                        'fecha_desde' => $periodo['desde'],
                        'fecha_hasta' => $periodo['hasta'],
                    ])) }}"
                    class="date-chip {{ ! $personalizado && $periodoActivo === $clave ? 'is-active' : '' }}"
                    data-preset="{{ $clave }}"
                    @if(! $personalizado && $periodoActivo === $clave) aria-current="true" @endif
                >{{ $periodo['etiqueta'] }}</a>
            @endforeach

            <button
                type="button"
                class="date-chip date-chip-custom {{ $personalizado ? 'is-active' : '' }}"
                aria-expanded="{{ $personalizado ? 'true' : 'false' }}"
                aria-controls="date-filter-custom"
            >
                <span class="date-chip-label">{{ $etiquetaPersonalizada }}</span>
                <i data-lucide="chevron-down" aria-hidden="true"></i>
            </button>
        </div>

        <div class="date-filter-custom" id="date-filter-custom" @unless($personalizado) hidden @endunless>
            <div class="date-filter-fields">
                <div class="form-field">
                    <label for="fecha_desde">Desde</label>
                    <div class="date-input {{ $filtroDesde ? '' : 'is-empty' }}">
                        <input
                            id="fecha_desde"
                            name="fecha_desde"
                            type="date"
                            value="{{ $filtroDesde }}"
                        >
                        <span class="date-input-placeholder" aria-hidden="true">
                            <i data-lucide="calendar" aria-hidden="true"></i>
                            Elegir fecha
                        </span>
                    </div>
                </div>

                <div class="form-field">
                    <label for="fecha_hasta">Hasta</label>
                    <div class="date-input {{ $filtroHasta ? '' : 'is-empty' }}">
                        <input
                            id="fecha_hasta"
                            name="fecha_hasta"
                            type="date"
                            value="{{ $filtroHasta }}"
                            @if($filtroDesde) min="{{ $filtroDesde }}" @endif
                        >
                        <span class="date-input-placeholder" aria-hidden="true">
                            <i data-lucide="calendar" aria-hidden="true"></i>
                            Elegir fecha
                        </span>
                    </div>
                </div>
            </div>

            <button type="submit" class="primary-button date-filter-apply">
                Aplicar
            </button>

            @error('fecha_hasta')
                <p class="date-filter-error">{{ $message }}</p>
            @enderror
            @error('fecha_desde')
                <p class="date-filter-error">{{ $message }}</p>
            @enderror
        </div>
    </form>


    <div class="movement-list" id="movement-list">

        @forelse($movimientos as $movimiento)

            <div class="movement {{ $movimiento->estado === 'ANULADO' ? 'is-cancelled' : '' }}">

                <div class="movement-left">

                    <div
                        class="movement-icon
                        {{ $movimiento->tipo === 'INGRESO'
                            ? 'movement-income'
                            : 'movement-expense' }}"
                    >
                        {{ $movimiento->tipo === 'INGRESO'
                            ? '↑'
                            : '↓' }}
                    </div>


                    <div>
                        <strong>
                            {{ $movimiento->descripcion
                                ?? $movimiento->categoria->nombre }}
                        </strong>

                        <p>
                            {{ $movimiento->categoria->nombre }}
                            ·
                            {{ $movimiento->fecha->format('d/m/Y') }}
                        </p>
                    </div>

                </div>


                <div class="movement-data">

                    <strong
                        class="movement-amount
                        {{ $movimiento->tipo === 'INGRESO'
                            ? 'amount-income'
                            : 'amount-expense' }}"
                    >
                        {{ $movimiento->tipo === 'INGRESO'
                            ? '+'
                            : '-' }}

                        $ {{ number_format(
                            $movimiento->monto,
                            0,
                            ',',
                            '.'
                        ) }}
                    </strong>


                    @if($movimiento->estado === 'ANULADO')
                        <small class="movement-status">
                            Anulado
                        </small>
                    @else
                        <div class="movement-actions">
                        <button
                            type="button"
                            class="movement-action movement-edit"
                            aria-label="Editar {{ $movimiento->descripcion ?? $movimiento->categoria->nombre }}"
                            title="Editar movimiento"
                            data-update-url="{{ route('movimientos.update', $movimiento->id) }}"
                            data-movement-id="{{ $movimiento->id }}"
                            data-client-uuid=""
                            data-version="{{ $movimiento->version }}"
                            data-tipo="{{ $movimiento->tipo }}"
                            data-categoria-id="{{ $movimiento->categoria_id }}"
                            data-monto="{{ (float) $movimiento->monto }}"
                            data-fecha="{{ $movimiento->fecha->format('Y-m-d') }}"
                            data-descripcion="{{ $movimiento->descripcion }}"
                        >
                            <i data-lucide="pencil" aria-hidden="true"></i>
                        </button>
                        <form
                            method="POST"
                            action="{{ route('movimientos.destroy', $movimiento->id) }}"
                            class="movement-delete-form"
                            data-movement-id="{{ $movimiento->id }}"
                            data-client-uuid=""
                            data-version="{{ $movimiento->version }}"
                            data-movement-label="{{ $movimiento->tipo === 'INGRESO' ? 'el ingreso' : 'el gasto' }} de $ {{ number_format($movimiento->monto, 0, ',', '.') }} ({{ $movimiento->descripcion ?? $movimiento->categoria->nombre }})"
                        >
                            @csrf
                            @method('DELETE')
                            <button
                                type="submit"
                                class="movement-action movement-delete"
                                aria-label="Eliminar {{ $movimiento->descripcion ?? $movimiento->categoria->nombre }}"
                                title="Eliminar movimiento"
                            >
                                <i data-lucide="trash-2" aria-hidden="true"></i>
                            </button>
                        </form>
                        </div>
                    @endif

                </div>

            </div>

        @empty

            <div class="empty-state">
                Todavía no hay movimientos registrados.
            </div>

        @endforelse

    </div>

</section>


{{-- BOTÓN FLOTANTE --}}
<button
    type="button"
    class="floating-button modal-trigger"
    id="open-movement-modal"
    aria-label="Nuevo movimiento"
    aria-controls="movement-modal"
    aria-expanded="false"
    data-tooltip="Nuevo movimiento"
>
    <i data-lucide="plus" aria-hidden="true"></i>
</button>


{{-- MODAL --}}
<div
    class="modal-overlay"
    id="movement-modal"
    aria-hidden="true"
    data-validation-errors="{{ $erroresMovimiento->isNotEmpty() ? 'true' : 'false' }}"
>

    <div
        class="modal-card"
        role="dialog"
        aria-modal="true"
        aria-labelledby="movement-modal-title"
    >

        <div class="modal-header">

            <div>
                <p class="eyebrow" id="movement-modal-eyebrow">
                    Carga manual
                </p>

                <h2 id="movement-modal-title">
                    Nuevo movimiento
                </h2>
            </div>

            <button
                type="button"
                class="modal-close"
                id="close-movement-modal"
                aria-label="Cerrar"
            >
                ×
            </button>

        </div>


        <p class="modal-description" id="movement-modal-description">
            Ingresá los datos del movimiento que querés registrar.
        </p>


        <div class="alert-error modal-form-error" id="movement-form-error" role="alert" hidden></div>

        <form
            action="{{ route('movimientos.store') }}"
            method="POST"
            class="movement-form"
            id="movement-form"
        >
            @csrf
            <input
                type="hidden"
                name="client_uuid"
                value="{{ old('client_uuid', (string) \Illuminate\Support\Str::uuid()) }}"
            >

            <div class="form-field">

                <label for="tipo">
                    Tipo
                </label>

                <select
                    id="tipo"
                    name="tipo"
                    required
                >
                    <option value="">
                        Seleccionar
                    </option>

                    <option
                        value="INGRESO"
                        {{ old('tipo') === 'INGRESO' ? 'selected' : '' }}
                    >
                        Ingreso
                    </option>

                    <option
                        value="GASTO"
                        {{ old('tipo') === 'GASTO' ? 'selected' : '' }}
                    >
                        Gasto
                    </option>

                </select>

            </div>


            <div class="form-field">

                <label for="categoria_id">
                    Categoría
                </label>

                <select
                    id="categoria_id"
                    name="categoria_id"
                    required
                >
                    <option value="">
                        Seleccionar
                    </option>

                    @foreach($categorias as $categoria)

                        <option
                            value="{{ $categoria->id }}"
                            data-tipo="{{ $categoria->tipo }}"
                            {{ (string) old('categoria_id') === (string) $categoria->id
                                ? 'selected'
                                : '' }}
                        >
                            {{ $categoria->nombre }}
                        </option>

                    @endforeach

                </select>

            </div>


            <div class="form-field">

                <label for="monto">
                    Monto
                </label>

                <div class="amount-input movement-amount-input">

                    <span>$</span>

                    <input
                        id="monto"
                        name="monto"
                        type="number"
                        min="0.01"
                        step="0.01"
                        value="{{ old('monto') }}"
                        placeholder="30000"
                        required
                    >

                </div>

            </div>


            <div class="form-field">

                <label for="fecha">
                    Fecha
                </label>

                <input
                    id="fecha"
                    name="fecha"
                    type="date"
                    value="{{ old('fecha', now()->format('Y-m-d')) }}"
                >

            </div>


            <div class="form-field">

                <label for="descripcion">
                    Descripción
                </label>

                <input
                    id="descripcion"
                    name="descripcion"
                    type="text"
                    maxlength="255"
                    value="{{ old('descripcion') }}"
                    placeholder="Ej: Supermercado"
                >

            </div>


            <div class="modal-actions">

                <button
                    type="submit"
                    class="primary-button"
                >
                    Registrar
                </button>

            </div>

        </form>

    </div>

</div>

@endsection


@push('scripts')

<script>
document.addEventListener('DOMContentLoaded', () => {

    const modal = document.getElementById('movement-modal');

    const openButton = document.getElementById(
        'open-movement-modal'
    );

    const closeButton = document.getElementById(
        'close-movement-modal'
    );

    const submitButton = modal.querySelector('.movement-form button[type="submit"]');

    function openModal() {
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        openButton.setAttribute('aria-expanded', 'true');
        document.body.classList.add('modal-open');
        closeButton.focus();
    }


    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        openButton.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('modal-open');
        openButton.focus();
    }


    openButton.addEventListener('click', openModal);

    closeButton.addEventListener('click', closeModal);

    modal.addEventListener('click', (event) => {

        if (event.target === modal) {
            closeModal();
        }

    });


    document.addEventListener('keydown', (event) => {
        if (!modal.classList.contains('is-open')) return;

        if (event.key === 'Escape') {
            closeModal();
        } else if (event.key === 'Tab') {
            if (event.shiftKey && document.activeElement === closeButton) {
                event.preventDefault();
                submitButton.focus();
            } else if (!event.shiftKey && document.activeElement === submitButton) {
                event.preventDefault();
                closeButton.focus();
            }
        }
    });

const hasValidationErrors = modal.dataset.validationErrors === 'true';

if (hasValidationErrors) {
    openModal();
}


/* FILTRAR CATEGORÍAS SEGÚN TIPO */

const typeSelect = document.getElementById('tipo');
const categorySelect = document.getElementById('categoria_id');

function filterCategories() {

    const selectedType = typeSelect.value;

    Array.from(categorySelect.options).forEach((option) => {

        if (!option.value) {
            return;
        }

        const categoryType = option.dataset.tipo;

        option.hidden =
            selectedType !== ''
            && categoryType !== selectedType;
    });


    const selectedCategory =
        categorySelect.options[
            categorySelect.selectedIndex
        ];

    if (
        selectedCategory
        && selectedCategory.value
        && selectedCategory.hidden
    ) {
        categorySelect.value = '';
    }
}


typeSelect.addEventListener(
    'change',
    filterCategories
);

filterCategories();


/*
 * Todo cambio (alta, edición, eliminación) pasa por la cola de salida
 * (offline-queue.js) y, si hay servidor, se envía en el momento. Sin
 * conexión queda guardado, la lista se redibuja con los datos locales
 * (resources/js/offline/pages.js) y se envía cuando vuelve la conexión.
 */

const queue = window.RiplatOfflineQueue;
const offline = window.RiplatOffline;
const movementList = document.getElementById('movement-list');
const movementForm = document.getElementById('movement-form');
const modalTitle = document.getElementById('movement-modal-title');
const modalEyebrow = document.getElementById('movement-modal-eyebrow');
const modalDescription = document.getElementById('movement-modal-description');
const movementFormError = document.getElementById('movement-form-error');
const uuidInput = movementForm.querySelector('input[name="client_uuid"]');

const createTexts = {
    eyebrow: modalEyebrow.textContent.trim(),
    title: modalTitle.textContent.trim(),
    description: modalDescription.textContent.trim(),
    submit: submitButton.textContent.trim(),
};

let editingTarget = null;

function showMovementError(message) {
    movementFormError.textContent = message || '';
    movementFormError.hidden = !message;
}

function setModalTexts(texts) {
    modalEyebrow.textContent = texts.eyebrow;
    modalTitle.textContent = texts.title;
    modalDescription.textContent = texts.description;
    submitButton.textContent = texts.submit;
}

function resetForm() {
    movementForm.reset();
    document.getElementById('fecha').value = queue ? queue.todayIso() : document.getElementById('fecha').value;

    if (queue) {
        uuidInput.value = queue.uuid();
    }

    filterCategories();
    showMovementError('');
}

function setCreateMode() {
    editingTarget = null;
    resetForm();
    setModalTexts(createTexts);
}

// Movimiento al que apunta un botón de editar o un formulario de eliminar:
// id en el servidor, o client_uuid si se cargó sin conexión y no se envió.
function targetFrom(node) {
    return {
        movimientoId: node.dataset.movementId ? Number(node.dataset.movementId) : null,
        clientUuid: node.dataset.clientUuid || null,
        version: node.dataset.version ? Number(node.dataset.version) : null,
    };
}

function setEditMode(button) {
    editingTarget = targetFrom(button);
    showMovementError('');

    typeSelect.value = button.dataset.tipo;
    filterCategories();
    categorySelect.value = button.dataset.categoriaId;
    document.getElementById('monto').value = button.dataset.monto;
    document.getElementById('fecha').value = button.dataset.fecha;
    document.getElementById('descripcion').value = button.dataset.descripcion || '';

    setModalTexts({
        eyebrow: 'Edición',
        title: 'Editar movimiento',
        description: 'Corregí los datos del movimiento y guardá los cambios.',
        submit: 'Guardar cambios',
    });
}

function formData() {
    const data = Object.fromEntries(new FormData(movementForm).entries());

    return {
        tipo: data.tipo,
        categoria_id: Number(data.categoria_id),
        monto: Number(data.monto),
        fecha: data.fecha,
        descripcion: data.descripcion || null,
    };
}

async function runWithButton(label, task) {
    const original = submitButton.textContent;
    submitButton.disabled = true;
    submitButton.textContent = label;

    try {
        return await task();
    } finally {
        submitButton.disabled = false;
        submitButton.textContent = original;
    }
}

function savedOfflineMessage(what) {
    return navigator.onLine
        ? `No pudimos contactar al servidor. ${what} quedó guardado en este dispositivo y se enviará automáticamente.`
        : `Sin conexión: ${what.toLowerCase()} quedó guardado en este dispositivo y se enviará cuando vuelva internet.`;
}

// El botón "+" siempre abre el modal en modo carga.
openButton.addEventListener('click', () => {
    if (editingTarget) {
        setCreateMode();
    }
});

// Delegado: la lista puede redibujarse con los datos locales.
movementList.addEventListener('click', (event) => {
    const button = event.target.closest('.movement-edit');

    if (!button) {
        return;
    }

    setEditMode(button);
    openModal();
});


/* EDITAR MOVIMIENTOS (reutiliza el modal de carga) */

// Se registra antes que el envío de carga: en modo edición lo reemplaza.
movementForm.addEventListener('submit', async (event) => {
    if (!editingTarget) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    showMovementError('');

    const item = queue && offline
        ? queue.enqueueEdit(offline.cuentaId, editingTarget, formData())
        : null;

    if (!item) {
        showMovementError('No pudimos guardar el cambio en este dispositivo. Revisá que el navegador permita almacenamiento local.');
        return;
    }

    const result = await runWithButton('Guardando…', () => offline.submitChange(item));

    if (result.estado === 'enviado') {
        offline.flashAfterReload(result.conflicto
            ? 'Movimiento actualizado. Reemplazó una modificación hecha desde otro dispositivo o desde el chat.'
            : 'Movimiento actualizado.');
        window.location.reload();
        return;
    }

    if (result.estado === 'descartado') {
        offline.flashAfterReload(result.error);
        window.location.reload();
        return;
    }

    if (result.estado === 'rechazado') {
        // Queda en la cola como rechazado; al corregir y guardar se reintenta.
        showMovementError(result.error);
        return;
    }

    closeModal();
    setCreateMode();
    offline.notify(savedOfflineMessage('El cambio'), { tone: navigator.onLine ? 'warning' : 'offline' });
});


/* ELIMINAR (ANULAR) MOVIMIENTOS */

movementList.addEventListener('submit', async (event) => {
    const deleteForm = event.target.closest('.movement-delete-form');

    if (!deleteForm) {
        return;
    }

    event.preventDefault();

    const label = deleteForm.dataset.movementLabel || 'este movimiento';

    if (!confirm(`¿Eliminar ${label}? Va a dejar de contar para tu saldo y quedará como "Anulado" en el historial.`)) {
        return;
    }

    const item = queue && offline
        ? queue.enqueueDelete(offline.cuentaId, targetFrom(deleteForm))
        : null;

    if (!item) {
        // Sin almacenamiento local: envío tradicional del formulario.
        deleteForm.submit();
        return;
    }

    const result = await offline.submitChange(item);

    if (result.estado === 'enviado' || result.estado === 'descartado') {
        offline.flashAfterReload(result.conflicto
            ? 'Movimiento eliminado. Se había modificado desde otro dispositivo o desde el chat.'
            : (result.error || 'Movimiento eliminado. Ya no cuenta para tu saldo.'));
        window.location.reload();
        return;
    }

    if (result.estado === 'local') {
        offline.notify('Movimiento descartado. Todavía no se había enviado al servidor.', { tone: 'success' });
        return;
    }

    if (result.estado === 'rechazado') {
        offline.notify(result.error, { tone: 'warning' });
        return;
    }

    offline.notify(savedOfflineMessage('La eliminación'), { tone: navigator.onLine ? 'warning' : 'offline' });
});


/* CARGA DE MOVIMIENTOS */

if (queue && offline) {
    movementForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        showMovementError('');

        const item = queue.enqueue(offline.cuentaId, formData());

        if (!item) {
            // LocalStorage no disponible (p. ej. modo privado estricto):
            // se usa el envío tradicional del formulario.
            movementForm.submit();
            return;
        }

        const result = await runWithButton('Registrando…', () => offline.submitChange(item));

        if (result.estado === 'enviado') {
            offline.flashAfterReload('Movimiento registrado con éxito.');
            window.location.reload();
            return;
        }

        if (result.estado === 'rechazado') {
            // Con el formulario abierto, el usuario corrige y reenvía.
            queue.remove(item.id);
            showMovementError(result.error);
            return;
        }

        resetForm();
        closeModal();
        offline.notify(savedOfflineMessage('El movimiento'), { tone: navigator.onLine ? 'warning' : 'offline' });
    });
}

});
</script>

@endpush