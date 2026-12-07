<?php

return [

    'groq' => [
        'base_url' => env('GROQ_BASE_URL', 'https://api.groq.com/openai/v1'),
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-120b'),
        'timeout' => (int) env('GROQ_TIMEOUT', 60),
        'connect_timeout' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Parametre de raisonnement
    |--------------------------------------------------------------------------
    |
    | Aucun parametre de raisonnement n'est envoye par defaut. Definissez une
    | valeur (ex. "low", "medium", "high") uniquement si le modele le supporte.
    |
    */

    'reasoning' => env('ASSISTANT_REASONING'),

    /*
    |--------------------------------------------------------------------------
    | Limites de l'assistant
    |--------------------------------------------------------------------------
    |
    | Nombre maximal de tours d'appel d'outils, nombre maximal de lignes
    | renvoyees par un outil et longueur maximale d'un message utilisateur.
    |
    */

    'max_tool_rounds' => 3,

    'max_results' => 10,

    'max_message_length' => 2000,

    /*
    |--------------------------------------------------------------------------
    | Journalisation de debogage
    |--------------------------------------------------------------------------
    |
    | Active des logs techniques dans storage/logs (jamais la cle API, ni le
    | contenu des resultats d'outil ni le texte complet de la conversation).
    |
    */

    'debug' => (bool) env('ASSISTANT_DEBUG', false),

];
