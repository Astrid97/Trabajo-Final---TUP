<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva consulta de soporte | Riplat</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f3f8f8; font-family: Arial, Helvetica, sans-serif; color: #1f2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color: #f3f8f8; padding: 32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 540px; background-color: #ffffff; border-radius: 16px; border: 1px solid #d9e7e7; overflow: hidden;">
                    <tr>
                        <td style="padding: 24px 32px 18px; text-align: center; border-bottom: 1px solid #edf4f4;">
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
                                    width="46"
                                    height="46"
                                    style="display: block; margin: 0 auto 8px; border-radius: 10px;"
                                >
                            @endif
                            <span style="font-size: 20px; font-weight: 800; color: #0f2937;">Riplat Soporte</span>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding: 26px 32px; font-size: 14px; line-height: 1.6; color: #374151;">
                            <p style="margin: 0 0 6px;"><strong>Consulta #:</strong> {{ $consulta->id }}</p>
                            <p style="margin: 0 0 6px;"><strong>Correo del usuario:</strong> {{ $consulta->email }}</p>
                            @if($consulta->user)
                                <p style="margin: 0 0 6px;"><strong>Usuario registrado:</strong> {{ $consulta->user->username }} (ID {{ $consulta->user->id }})</p>
                            @endif
                            <p style="margin: 0 0 16px;"><strong>Asunto:</strong> {{ $consulta->asunto }}</p>

                            <hr style="border: 0; border-top: 1px solid #edf4f4; margin: 16px 0;">

                            <p style="margin: 0; white-space: pre-line;">{{ $consulta->mensaje }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
