@extends('layouts.auth.template')

@section('title', 'Vérification de l’adresse e-mail')

@section('content')
    <div class="mb-4">
        <h1 class="h3 fw-bold mb-2">Vérifiez votre adresse e-mail</h1>
        <p class="text-secondary small mb-0">
            Nous vous avons envoyé un code de vérification à 6 chiffres.
            Saisissez-le ci-dessous pour activer votre compte.
        </p>
    </div>

    @if (session('status'))
        <x-alert type="success" class="small mb-4">
            {{ session('status') }}
        </x-alert>
    @endif

    <form method="POST" action="{{ route('verification.verify') }}">
        @csrf

        <div class="mb-3">
            <label for="otp" class="form-label">Code de vérification</label>

            <input id="otp" type="text" name="otp" class="form-control text-center @error('otp') is-invalid @enderror"
                value="{{ old('otp') }}" maxlength="6" minlength="6" inputmode="numeric" pattern="[0-9]{6}"
                placeholder="000000" autocomplete="one-time-code" autofocus required>

            @error('otp')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100">
            Vérifier mon adresse e-mail
        </button>
    </form>

    <div class="text-center mt-4">
        <p class="text-secondary small mb-2">
            Vous n'avez pas reçu le code ?
        </p>

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <button type="submit" class="btn btn-link text-decoration-none">
                Renvoyer un code
            </button>
        </form>
    </div>
@endsection