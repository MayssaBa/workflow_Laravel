@extends('layouts.admin.template')

@section('title', 'Assistant IA')

@section('content')
    @php
        $user = auth()->user();
        $userInitials = mb_strtoupper(mb_substr($user->name, 0, 1));
        $assistantEndpoint = Route::has('assistant.messages.store')
            ? route('assistant.messages.store')
            : '';

        $suggestions = [
            [
                'icon' => 'bi-folder2-open',
                'title' => 'Projets actifs',
                'question' => 'Quels sont mes projets actifs en ce moment ?',
            ],
            [
                'icon' => 'bi-check2-square',
                'title' => 'Tâches en retard',
                'question' => 'Quelles tâches sont en retard ?',
            ],
            [
                'icon' => 'bi-calendar-event',
                'title' => 'Prochaines échéances',
                'question' => 'Quelles sont les échéances à venir cette semaine ?',
            ],
            [
                'icon' => 'bi-people',
                'title' => 'Charge de l’équipe',
                'question' => 'Quelle est la charge de travail de mon équipe ?',
            ],
        ];
    @endphp

    <div class="teamo-assistant-header mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Assistant IA</h1>
            <p class="text-secondary mb-0">
                Interrogez vos projets, tâches, échéances et la charge de votre équipe.
            </p>
        </div>
        <span class="teamo-assistant-preview" title="Le service IA sera connecté prochainement">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            Interface d’aperçu
        </span>
    </div>

    <div class="teamo-assistant-shell" data-assistant
        data-endpoint="{{ $assistantEndpoint }}"
        data-user-initials="{{ $userInitials }}">

        <section class="card teamo-assistant-card" aria-label="Conversation avec l’assistant IA">
            <header class="teamo-assistant-card-header">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <span class="teamo-assistant-badge" aria-hidden="true">
                        <i class="bi bi-stars"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="d-flex align-items-center gap-2">
                            <span class="fw-semibold text-truncate">Teamo Assistant</span>
                            <span class="teamo-assistant-status">
                                <span class="teamo-assistant-status-dot" aria-hidden="true"></span>
                                Aperçu
                            </span>
                        </div>
                        <div class="small text-secondary text-truncate">
                            Projets · Tâches · Échéances · Charge d’équipe
                        </div>
                    </div>
                </div>

                <button type="button" class="btn btn-sm btn-outline-secondary teamo-assistant-clear"
                    data-assistant-clear>
                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                    <span class="d-none d-sm-inline">Nouvelle conversation</span>
                    <span class="d-sm-none">Effacer</span>
                </button>
            </header>

            <div class="teamo-assistant-body">
                <div class="teamo-assistant-scroll" data-assistant-scroll>
                    <div class="teamo-assistant-welcome" data-assistant-welcome>
                        <div class="teamo-assistant-hero" aria-hidden="true">
                            <i class="bi bi-stars"></i>
                        </div>
                        <h2 class="teamo-assistant-welcome-title">Bonjour {{ $user->name }}</h2>
                        <p class="teamo-assistant-welcome-text">
                            Je suis votre assistant IA dédié à la gestion de projets. Posez une question sur vos
                            projets, vos tâches, les échéances à venir ou la charge de votre équipe.
                        </p>

                        <div class="teamo-assistant-suggestions" aria-label="Questions suggérées">
                            @foreach ($suggestions as $suggestion)
                                <button type="button" class="teamo-assistant-suggestion"
                                    data-assistant-suggestion data-question="{{ $suggestion['question'] }}">
                                    <span class="teamo-assistant-suggestion-icon" aria-hidden="true">
                                        <i class="bi {{ $suggestion['icon'] }}"></i>
                                    </span>
                                    <span class="teamo-assistant-suggestion-content">
                                        <span class="teamo-assistant-suggestion-title">{{ $suggestion['title'] }}</span>
                                        <span class="teamo-assistant-suggestion-question">{{ $suggestion['question'] }}</span>
                                    </span>
                                    <i class="bi bi-arrow-up-right teamo-assistant-suggestion-arrow" aria-hidden="true"></i>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="teamo-assistant-messages" data-assistant-messages aria-live="polite"
                        aria-relevant="additions"></div>
                </div>
            </div>

            <footer class="teamo-assistant-composer">
                <form class="teamo-assistant-form" data-assistant-form novalidate>
                    <div class="teamo-assistant-input-wrap">
                        <label class="visually-hidden" for="assistantMessage">Votre message</label>
                        <textarea id="assistantMessage" class="teamo-assistant-textarea" rows="1"
                            maxlength="2000"
                            placeholder="Posez une question sur vos projets, tâches ou échéances…"
                            data-assistant-input></textarea>

                        <button type="submit" class="teamo-assistant-send" data-assistant-send
                            aria-label="Envoyer le message" disabled>
                            <i class="bi bi-send" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div class="teamo-assistant-hint">
                        <span>Entrée pour envoyer · Maj + Entrée pour un saut de ligne</span>
                        <span data-assistant-count aria-hidden="true"></span>
                    </div>
                </form>
            </footer>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/assistant.js') }}"></script>
@endpush
