@extends('emails.layouts.riplat')

@section('title', 'Confirmación de eliminación de cuenta | Riplat')

@section('content')
    <p style="margin: 0 0 8px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #e87968;">
        Baja de cuenta
    </p>
    <h1 style="margin: 0 0 16px; font-size: 22px; color: #0f2937;">
        Tu cuenta en Riplat fue eliminada
    </h1>
    <p style="margin: 0 0 16px; font-size: 15px; line-height: 1.6; color: #374151;">
        Hola, {{ $username }}. Te confirmamos que procesamos la eliminación definitiva de tu cuenta en <strong>Riplat</strong>.
    </p>
    <p style="margin: 0 0 16px; font-size: 14px; line-height: 1.6; color: #4b5563;">
        Tus datos de acceso, tu cuenta financiera, tus movimientos y tus reglas configuradas fueron eliminados de nuestra
        base de datos conforme a nuestra Política de Privacidad y a la Ley N° 25.326.
    </p>
    <p style="margin: 0; font-size: 14px; line-height: 1.6; color: #4b5563;">
        Si en algún momento querés volver, siempre podés crear una nueva cuenta desde nuestra aplicación.
    </p>
@endsection
