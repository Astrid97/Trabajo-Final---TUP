@extends('layouts.guest')

@section('title', 'Restablecer contraseña | Riplat')

@section('content')
<section class="auth-form-panel" aria-labelledby="auth-title">
    <p class="eyebrow">Nueva contraseña</p>
    <h1 id="auth-title">Restablecé tu contraseña</h1>
    <p class="auth-intro">Elegí una nueva contraseña de al menos 8 caracteres para tu cuenta.</p>

    <form class="auth-form" method="POST" action="{{ route('password.update') }}">
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <div class="auth-field">
            <label for="email">Correo electrónico</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email', $email) }}"
                autocomplete="email"
                required
                aria-describedby="email-error"
            >
            @error('email')
                <p class="auth-error" id="email-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="auth-field">
            <label for="password">Nueva contraseña</label>
            <div class="password-input-wrap">
                <input
                    id="password"
                    name="password"
                    type="password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                    autofocus
                    aria-describedby="password-error"
                >
                <button
                    type="button"
                    class="password-toggle"
                    data-password-toggle="password"
                    aria-label="Mostrar contraseña"
                    aria-pressed="false"
                >
                    <i data-lucide="eye" data-icon-show></i>
                    <i data-lucide="eye-off" data-icon-hide hidden></i>
                </button>
            </div>
            @error('password')
                <p class="auth-error" id="password-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="auth-field">
            <label for="password_confirmation">Repetir nueva contraseña</label>
            <div class="password-input-wrap">
                <input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >
                <button
                    type="button"
                    class="password-toggle"
                    data-password-toggle="password_confirmation"
                    aria-label="Mostrar contraseña"
                    aria-pressed="false"
                >
                    <i data-lucide="eye" data-icon-show></i>
                    <i data-lucide="eye-off" data-icon-hide hidden></i>
                </button>
            </div>
        </div>

        <button class="primary-button auth-submit" type="submit">Guardar nueva contraseña</button>
    </form>

    <p class="auth-switch">
        <a href="{{ route('login') }}">Volver al ingreso</a>
    </p>
</section>
@endsection
