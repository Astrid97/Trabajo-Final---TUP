@extends('emails.layouts.riplat')

@section('title', 'Tu contraseña fue actualizada | Riplat')

@section('content')
    <p style="margin: 0 0 8px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #0d9f9a;">
        Seguridad de tu cuenta
    </p>
    <h1 style="margin: 0 0 16px; font-size: 22px; color: #0f2937;">
        ¡Hola, {{ $username }}!
    </h1>
    <p style="margin: 0 0 16px; font-size: 15px; line-height: 1.6; color: #374151;">
        Te confirmamos que la contraseña de tu cuenta en <strong>Riplat</strong> fue actualizada correctamente.
    </p>
    <p style="margin: 0 0 16px; font-size: 14px; line-height: 1.6; color: #4b5563;">
        Si fuiste vos quien realizó este cambio, no necesitás hacer nada más.
    </p>
    <p style="margin: 0; padding: 14px 16px; background-color: #fef2f2; border-left: 3px solid #e87968; border-radius: 8px; font-size: 13px; line-height: 1.55; color: #7f1d1d;">
        <strong>¿No reconocés este cambio?</strong> Restablecé tu contraseña de inmediato o escribinos a
        <a href="mailto:{{ config('app.contact_email') }}" style="color: #991b1b; font-weight: 700;">{{ config('app.contact_email') }}</a>.
    </p>
@endsection
