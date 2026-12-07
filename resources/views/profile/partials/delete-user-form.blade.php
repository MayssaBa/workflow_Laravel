<section>
    <h2 class="h5 fw-bold mb-1">Supprimer mon compte</h2>
    @if (auth()->user()?->isAdmin())
        <p class="text-secondary small mb-0">Le compte administrateur ne peut pas être supprimé depuis cette page.</p>
    @else
        <p class="text-secondary small mb-4">Cette action est définitive : toutes les données associées au compte seront supprimées.</p>

        <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#confirmUserDeletion">
            Supprimer mon compte
        </button>

        <x-ui.modal id="confirmUserDeletion" title="Confirmer la suppression du compte"
            description="Saisissez votre mot de passe pour confirmer la suppression définitive de votre compte. Cette action ne supprime pas la photo seule."
            :form-action="route('profile.destroy')" method="DELETE" confirm-label="Supprimer mon compte"
            confirm-variant="danger" error-bag="userDeletion" :open-on-error="true">
            <div class="row g-3">
                <x-form.password col="12" field="password" input-id="delete_password" label="Mot de passe"
                    error-bag="userDeletion" autocomplete="current-password" />
            </div>
        </x-ui.modal>
    @endif
</section>
