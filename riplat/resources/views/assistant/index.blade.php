@extends('layouts.app')

@section('title', 'Chat IA | Riplat')
@section('local-page', 'chat')

@section('content')

<header class="topbar">
    <div>
        <p class="eyebrow">Asistente financiero</p>
        <h1>Chat IA</h1>
    </div>
</header>

<section class="panel chat-panel">
    <div class="panel-header">
        <div>
            <p class="eyebrow">Consulta</p>
            <h3>Habla con tu asistente</h3>
        </div>
        <button
            type="button"
            id="chat-clear-button"
            class="secondary-button chat-clear-button"
            data-clear-url="{{ route('assistant.clear') }}"
            @if($mensajes->isEmpty()) hidden @endif
        >
            Limpiar chat
        </button>
    </div>

    <div class="chat-thread" id="chat-thread">
        <div class="chat-message bot" data-welcome-message>
            <strong>Riplat IA</strong>
            <p>Podés registrar, corregir o eliminar movimientos, consultar si te alcanza para un gasto y configurar tu saldo mínimo por chat. Por ejemplo: “¿Puedo gastar $8000?”, “Me equivoqué, el último gasto eran $5000” o “Borrá el gasto del súper de ayer”.</p>
        </div>

        @foreach($mensajes as $msg)
            <div class="chat-message {{ $msg->rol === 'user' ? 'user' : 'bot' }}">
                <strong>{{ $msg->rol === 'user' ? 'Vos' : 'Riplat IA' }}</strong>
                <p>{{ $msg->contenido }}</p>
            </div>
        @endforeach
    </div>

    <form id="chat-form" class="chat-form" action="{{ route('assistant.chat') }}">
        <textarea
            id="chat-input"
            name="mensaje"
            rows="3"
            maxlength="255"
            placeholder="Ingresá tu mensaje..."
            required
        ></textarea>

        <button type="submit" class="primary-button">
            Enviar
        </button>
    </form>
</section>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('chat-form');
    const input = document.getElementById('chat-input');
    const thread = document.getElementById('chat-thread');
    const clearButton = document.getElementById('chat-clear-button');

    thread.scrollTop = thread.scrollHeight;

    input.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing) {
            return;
        }

        event.preventDefault();
        form.requestSubmit();
    });

    // Quita los botones de respuesta rápida de mensajes anteriores.
    const clearQuickReplies = () => {
        thread.querySelectorAll('.chat-quick-replies').forEach((node) => node.remove());
    };

    const addMessage = (text, role = 'bot', actions = []) => {
        const message = document.createElement('div');
        message.className = `chat-message ${role}`;

        const author = document.createElement('strong');
        author.textContent = role === 'bot' ? 'Riplat IA' : 'Vos';

        const content = document.createElement('p');
        content.textContent = text;

        message.append(author, content);

        // Confirmar / Cancelar o elegir una opción al modificar o eliminar.
        if (Array.isArray(actions) && actions.length) {
            const replies = document.createElement('div');
            replies.className = 'chat-quick-replies';

            actions.forEach((action) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'chat-quick-reply';
                button.textContent = action.label;
                button.addEventListener('click', () => {
                    input.value = action.mensaje;
                    form.requestSubmit();
                });
                replies.append(button);
            });

            message.append(replies);
        }

        thread.appendChild(message);
        thread.scrollTop = thread.scrollHeight;

        if (clearButton) {
            clearButton.hidden = false;
        }
    };

    if (clearButton) {
        clearButton.addEventListener('click', async () => {
            if (!confirm('¿Querés borrar el historial de esta conversación?')) {
                return;
            }

            try {
                const response = await fetch(clearButton.dataset.clearUrl, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                if (!response.ok) {
                    throw new Error('No se pudo limpiar el chat.');
                }

                thread.querySelectorAll('.chat-message:not([data-welcome-message])').forEach((node) => {
                    node.remove();
                });
                clearButton.hidden = true;
            } catch (error) {
                addMessage(error.message || 'No se pudo limpiar el historial.', 'bot');
            }
        });
    }

    const offlineChatMessage = 'Estás sin conexión y el asistente necesita internet. '
        + 'Si querés registrar un movimiento, cargalo desde Movimientos: '
        + 'queda guardado y se envía cuando vuelva la conexión.';

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const mensaje = input.value.trim();

        if (!mensaje) {
            return;
        }

        if (!navigator.onLine) {
            // El chat depende de Gemini: no se encola, el texto queda en el campo.
            addMessage(offlineChatMessage, 'bot');
            return;
        }

        clearQuickReplies();
        addMessage(mensaje, 'user');
        input.value = '';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    mensaje
                })
            });

            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'No se pudo contactar con la IA.');
            }

            addMessage(data.message || 'Recibí tu solicitud.', 'bot', data.acciones);
        } catch (error) {
            if (error instanceof TypeError) {
                // fetch falla con TypeError cuando no hay red.
                input.value = mensaje;
                addMessage(offlineChatMessage, 'bot');
                return;
            }

            addMessage(error.message || 'Ocurrió un error con el asistente.', 'bot');
        }
    });
});
</script>
@endpush
