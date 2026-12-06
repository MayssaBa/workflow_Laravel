<?php

namespace App\Services\Assistant\Tools;

use App\Models\User;

interface AssistantTool
{
    /**
     * Nom technique de l'outil exposé au modèle.
     */
    public function name(): string;

    /**
     * Description en français de l'outil pour le modèle.
     */
    public function description(): string;

    /**
     * Schéma JSON des arguments attendus par l'outil.
     *
     * @return array<string, mixed>
     */
    public function parameters(): array;

    /**
     * Règles de validation des arguments (jamais d'identifiant utilisateur).
     *
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array;

    /**
     * Rôles autorisés à exécuter l'outil.
     *
     * @return array<int, string>
     */
    public function allowedRoles(): array;

    /**
     * Exécute l'outil pour l'utilisateur authentifié.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function run(User $user, array $arguments): array;
}
