@extends('layouts.guest')

@section('title', 'Soporte | Riplat')
@section('shell-class', 'auth-shell-wide')

@section('content')
<section class="auth-form-panel support-panel" aria-labelledby="support-title">
    <div>
        <p class="eyebrow">Centro de ayuda</p>
        <h1 id="support-title">Soporte de Riplat</h1>
        <p class="auth-intro">
            ¿Tenés alguna duda, encontraste un problema o querés ejercer tus derechos sobre tus datos? Escribinos y te ayudamos.
        </p>
    </div>

    <div class="support-faq" aria-label="Preguntas frecuentes">
        <h2>Preguntas frecuentes</h2>

        <details class="support-faq-item">
            <summary>¿Cómo registro un gasto o ingreso con el asistente IA?</summary>
            <p>
                Entrá al Chat IA y escribí en lenguaje natural, por ejemplo: <em>"Gasté 8500 en supermercado"</em> o
                <em>"Cobré 350000 de sueldo"</em>. Riplat valida y clasifica el movimiento automáticamente.
            </p>
        </details>

        <details class="support-faq-item">
            <summary>¿Cómo evalúo si puedo hacer una compra?</summary>
            <p>
                Preguntale al asistente algo como <em>"¿Me puedo comprar zapatillas de 120000?"</em>. Riplat calcula tu
                saldo disponible y verifica si respetás el saldo mínimo configurado en tu Perfil.
            </p>
        </details>

        <details class="support-faq-item">
            <summary>¿Cómo elimino mi cuenta y todos mis datos?</summary>
            <p>
                Desde la sección <strong>Perfil</strong>, abrí la <em>Zona de peligro</em>, confirmá tu contraseña actual
                y tu usuario, cuenta, movimientos y reglas se eliminarán de forma definitiva.
            </p>
        </details>
    </div>

    <div class="support-form-section">
        <h2>Enviar una consulta</h2>

        @if(session('status'))
            <p class="profile-success" role="status">{{ session('status') }}</p>
        @endif

        <form class="auth-form" method="POST" action="{{ route('support.store') }}">
            @csrf

            <div class="auth-field">
                <label for="support-email">Tu correo electrónico</label>
                <input
                    id="support-email"
                    name="email"
                    type="email"
                    value="{{ old('email', auth()->user()?->email) }}"
                    autocomplete="email"
                    required
                    aria-describedby="support-email-error"
                >
                @error('email')
                    <p class="auth-error" id="support-email-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="auth-field">
                <label for="support-asunto">Asunto</label>
                <input
                    id="support-asunto"
                    name="asunto"
                    type="text"
                    maxlength="120"
                    value="{{ old('asunto') }}"
                    placeholder="Ej: Problema al iniciar sesión o consulta sobre mi cuenta"
                    required
                    aria-describedby="support-asunto-error"
                >
                @error('asunto')
                    <p class="auth-error" id="support-asunto-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="auth-field">
                <label for="support-mensaje">Mensaje</label>
                <textarea
                    id="support-mensaje"
                    name="mensaje"
                    rows="4"
                    maxlength="2000"
                    placeholder="Contanos qué ocurrió o en qué podemos ayudarte..."
                    required
                    aria-describedby="support-mensaje-error"
                >{{ old('mensaje') }}</textarea>
                @error('mensaje')
                    <p class="auth-error" id="support-mensaje-error">{{ $message }}</p>
                @enderror
            </div>

            <button class="primary-button auth-submit" type="submit">Enviar consulta</button>
        </form>
    </div>

    <div class="support-direct-contact">
        <p>
            También podés escribirnos directamente a
            <a href="mailto:{{ config('app.contact_email') }}">{{ config('app.contact_email') }}</a>.
        </p>
    </div>

    <div class="legal-footer-links">
        <a href="{{ route('legal.terms') }}">Términos y Condiciones</a>
        <a href="{{ route('legal.privacy') }}">Política de Privacidad</a>
        @auth
            <a href="{{ route('home') }}">Volver a mi cuenta</a>
        @else
            <a href="{{ route('login') }}">Volver al ingreso</a>
        @endauth
    </div>
</section>
@endsection
