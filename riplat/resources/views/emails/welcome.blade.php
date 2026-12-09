@extends('emails.layouts.riplat')

@section('title', '¡Bienvenido a Riplat!')

@section('content')
    <p style="margin: 0 0 8px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #0d9f9a;">
        Cuenta creada
    </p>
    <h1 style="margin: 0 0 16px; font-size: 22px; color: #0f2937;">
        ¡Hola, {{ $username }}! Te damos la bienvenida a Riplat
    </h1>
    <p style="margin: 0 0 16px; font-size: 15px; line-height: 1.6; color: #374151;">
        Tu cuenta ya está lista para empezar a organizar tus finanzas personales de forma simple y sin fricción.
    </p>
    <p style="margin: 0 0 18px; font-size: 14px; line-height: 1.6; color: #4b5563;">
        Ya podés registrar tus ingresos y gastos, configurar tu saldo mínimo desde <strong>Perfil</strong> y consultarle
        al <strong>Chat IA</strong> antes de hacer una compra.
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin: 24px 0;">
        <tr>
            <td align="center">
                <a
                    href="{{ route('login') }}"
                    style="display: inline-block; padding: 13px 28px; background-color: #11cec7; color: #0b2430; text-decoration: none; font-size: 15px; font-weight: 700; border-radius: 10px;"
                >
                    Ir a mi cuenta
                </a>
            </td>
        </tr>
    </table>
@endsection
