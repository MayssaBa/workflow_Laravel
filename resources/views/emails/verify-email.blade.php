@extends('emails.layout')

@section('title', 'Confirmez votre adresse e-mail — Teamo')

@section('content')
    <h1 style="margin:0 0 16px 0;font-size:22px;line-height:1.3;color:#17243b;">Bonjour {{ $user->name }},</h1>

    <p style="margin:0 0 16px 0;">
        Merci pour votre inscription sur Teamo. Il ne reste qu’une étape : confirmez votre adresse e-mail
        pour sécuriser votre compte.
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0;">
        <tr>
            <td align="center" style="border-radius:10px;background-color:#6478f5;">
                <a href="{{ $verificationUrl }}"
                    style="display:inline-block;padding:14px 24px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:10px;">
                    Confirmer mon adresse e-mail
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 8px 0;font-size:13px;color:#6b7280;">
        Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :
    </p>
    <p style="margin:0 0 20px 0;font-size:13px;word-break:break-all;">
        <a href="{{ $verificationUrl }}" style="color:#6478f5;">{{ $verificationUrl }}</a>
    </p>

    <p style="margin:0;color:#6b7280;font-size:14px;">
        Si vous n’êtes pas à l’origine de cette inscription, vous pouvez ignorer cet e-mail.
    </p>
@endsection
