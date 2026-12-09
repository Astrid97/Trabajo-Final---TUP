@extends('layouts.guest')

@section('title', 'Recuperar contraseña | Riplat')

@section('content')
<section class="auth-form-panel" aria-labelledby="auth-title">
    <p class="eyebrow">Recuperación de acceso</p>
    <h1 id="auth-title">¿Olvidaste tu contraseña?</h1>
    <p class="auth-intro">
        Ingresá el correo con el que te registraste y te enviaremos un enlace para elegir una nueva contraseña.
    </p>

    @if(session('status'))
        <p class="profile-success auth-status" role="status">{{ session('status') }}</p>
    @endif

    <form class="auth-form" method="POST" action="{{ route('password.email') }}">
        @csrf

        <div class="auth-field">
            <label for="email">Correo electrónico</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email') }}"
                autocomplete="email"
                required
                autofocus
                aria-describedby="email-error"
            >
            @error('email')
                <p class="auth-error" id="email-error">{{ $message }}</p>
            @enderror
        </div>

        <button class="primary-button auth-submit" type="submit">Enviar enlace de recuperación</button>
    </form>

    <p class="auth-switch">
        ¿Recordaste tu contraseña?
        <a href="{{ route('login') }}">Volver al ingreso</a>
    </p>
</section>
@endsection
