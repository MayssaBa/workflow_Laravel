<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light only">
    <title>@yield('title', config('app.name', 'Teamo'))</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f5f7;padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e5e7eb;">
                    <tr>
                        <td style="padding:28px 32px 4px 32px;">
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="vertical-align:middle;">
                                        <img src="{{ asset('assets/brand/teamo-icon-512.png') }}" width="40" height="40" alt="Teamo" style="display:block;border:0;border-radius:10px;">
                                    </td>
                                    <td style="vertical-align:middle;padding-left:12px;font-size:22px;font-weight:700;color:#17243b;letter-spacing:-0.02em;">
                                        Teamo
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:12px 32px 8px 32px;font-size:16px;line-height:1.6;color:#374151;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 32px 32px 32px;">
                            <hr style="border:0;border-top:1px solid #eef0f3;margin:0 0 16px 0;">
                            <p style="margin:0;font-size:14px;line-height:1.6;color:#6b7280;">
                                L’équipe Teamo
                            </p>
                            <p style="margin:8px 0 0 0;font-size:12px;color:#9ca3af;">
                                © {{ date('Y') }} Teamo. Tous droits réservés.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
