@extends('emails.layout')

@section('title', 'Bienvenue sur Teamo')

@section('content')
    <h1 style="margin:0 0 16px 0;font-size:22px;line-height:1.3;color:#17243b;">Bienvenue sur Teamo, {{ $user->name }} !</h1>

    <p style="margin:0 0 16px 0;">
        Un compte a été créé pour vous par votre administrateur. Pour définir votre mot de passe et accéder
        à votre espace de travail, cliquez sur le bouton ci-dessous.
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0;">
        <tr>
            <td align="center" style="border-radius:10px;background-color:#6478f5;">
                <a href="{{ $setPasswordUrl }}"
                    style="display:inline-block;padding:14px 24px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:10px;">
                    Définir mon mot de passe
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 8px 0;font-size:13px;color:#6b7280;">
        Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :
    </p>
    <p style="margin:0 0 20px 0;font-size:13px;word-break:break-all;">
        <a href="{{ $setPasswordUrl }}" style="color:#6478f5;">{{ $setPasswordUrl }}</a>
    </p>

    <p style="margin:0;color:#6b7280;font-size:14px;">
        Ce lien est valable 60 minutes. Si vous n’attendiez pas cet e-mail, contactez votre administrateur.
    </p>
@endsection
