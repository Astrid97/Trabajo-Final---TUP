<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Riplat')</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f3f8f8; font-family: Arial, Helvetica, sans-serif; color: #1f2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color: #f3f8f8; padding: 32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 540px; background-color: #ffffff; border-radius: 16px; border: 1px solid #d9e7e7; overflow: hidden;">
                    <tr>
                        <td style="padding: 28px 32px 20px; text-align: center; border-bottom: 1px solid #edf4f4;">
                            @php
                                $appUrl = rtrim((string) config('app.url', ''), '/');
                                $logoSrc = str_starts_with($appUrl, 'https://')
                                    ? $appUrl.'/images/riplat-logo-light.jpg'
                                    : (isset($message) && file_exists(public_path('images/riplat-logo-light.jpg'))
                                        ? $message->embed(public_path('images/riplat-logo-light.jpg'))
                                        : null);
                            @endphp
                            @if($logoSrc)
                                <img
                                    src="{{ $logoSrc }}"
                                    alt="Riplat"
                                    width="52"
                                    height="52"
                                    style="display: block; margin: 0 auto 10px; border-radius: 12px;"
                                >
                            @endif
                            <span style="font-size: 22px; font-weight: 800; color: #0f2937; letter-spacing: -0.02em;">Riplat</span>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding: 28px 32px;">
                            @yield('content')
                        </td>
                    </tr>

                    <tr>
                        <td style="padding: 18px 32px; background-color: #f8fbfb; border-top: 1px solid #edf4f4; text-align: center; font-size: 12px; color: #6b7280;">
                            Riplat — Tus finanzas personales, más claras.<br>
                            ¿Necesitás ayuda? Escribinos a
                            <a href="mailto:{{ config('app.contact_email') }}" style="color: #0d9f9a; text-decoration: none; font-weight: 700;">
                                {{ config('app.contact_email') }}
                            </a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
