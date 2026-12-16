{{--
    Modale de modification d'un propriétaire, partagée par toutes les lignes.

    Une seule modale alimentée par les data-* de la ligne cliquée, plutôt
    qu'une modale par propriétaire : sur un registre de plusieurs dizaines de
    comptes, le second choix alourdirait la page pour rien.
--}}
<div id="owner-edit-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-[#121316]/50 p-4">
    <div class="w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-xl">
        <form method="POST" id="owner-edit-form">
            @csrf

            <div class="border-b border-[#E4E4E7] px-6 py-4">
                <h3 class="text-base font-bold text-[#121316]">Modifier le propriétaire</h3>
                <p class="mt-0.5 text-xs text-[#52525B]" id="owner-edit-subtitle"></p>
            </div>

            <div class="space-y-4 px-6 py-5">
                <div>
                    <label for="owner-edit-name" class="mb-1 block text-xs font-semibold text-[#52525B]">Nom complet</label>
                    <input type="text" id="owner-edit-name" name="name" required
                           class="w-full rounded-lg border border-[#D4D4D8] px-3 py-2 text-sm outline-none focus:border-[#7122FA] focus:ring-1 focus:ring-[#7122FA]">
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="owner-edit-email" class="mb-1 block text-xs font-semibold text-[#52525B]">Email</label>
                        <input type="email" id="owner-edit-email" name="email" required
                               class="w-full rounded-lg border border-[#D4D4D8] px-3 py-2 text-sm outline-none focus:border-[#7122FA] focus:ring-1 focus:ring-[#7122FA]">
                    </div>
                    <div>
                        <label for="owner-edit-phone" class="mb-1 block text-xs font-semibold text-[#52525B]">Téléphone</label>
                        <input type="text" id="owner-edit-phone" name="phone"
                               class="w-full rounded-lg border border-[#D4D4D8] px-3 py-2 text-sm outline-none focus:border-[#7122FA] focus:ring-1 focus:ring-[#7122FA]">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="owner-edit-company" class="mb-1 block text-xs font-semibold text-[#52525B]">Société</label>
                        <input type="text" id="owner-edit-company" name="company_name"
                               class="w-full rounded-lg border border-[#D4D4D8] px-3 py-2 text-sm outline-none focus:border-[#7122FA] focus:ring-1 focus:ring-[#7122FA]">
                    </div>
                    <div>
                        <label for="owner-edit-nationality" class="mb-1 block text-xs font-semibold text-[#52525B]">Nationalité</label>
                        <input type="text" id="owner-edit-nationality" name="nationality"
                               class="w-full rounded-lg border border-[#D4D4D8] px-3 py-2 text-sm outline-none focus:border-[#7122FA] focus:ring-1 focus:ring-[#7122FA]">
                    </div>
                </div>

                <div>
                    <label for="owner-edit-password" class="mb-1 block text-xs font-semibold text-[#52525B]">
                        Nouveau mot de passe <span class="font-normal text-[#71717A]">(laisser vide pour ne pas changer)</span>
                    </label>
                    <input type="password" id="owner-edit-password" name="password" autocomplete="new-password"
                           class="w-full rounded-lg border border-[#D4D4D8] px-3 py-2 text-sm outline-none focus:border-[#7122FA] focus:ring-1 focus:ring-[#7122FA]">
                </div>
            </div>

            <div class="flex justify-end gap-3 border-t border-[#E4E4E7] bg-[#FAFAFA] px-6 py-4">
                <button type="button" onclick="window.closeOwnerEdit()"
                        class="px-4 py-2 text-sm font-medium text-[#52525B] transition hover:text-[#121316]">
                    Annuler
                </button>
                <button type="submit"
                        class="rounded-lg bg-[#121316] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#7122FA]">
                    Enregistrer
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const modal = document.getElementById('owner-edit-modal');
        const form  = document.getElementById('owner-edit-form');

        window.openOwnerEdit = function (bouton) {
            const d = bouton.dataset;
            form.action = d.action;
            document.getElementById('owner-edit-subtitle').textContent = d.email || '';
            document.getElementById('owner-edit-name').value = d.name || '';
            document.getElementById('owner-edit-email').value = d.email || '';
            document.getElementById('owner-edit-phone').value = d.phone || '';
            document.getElementById('owner-edit-company').value = d.company || '';
            document.getElementById('owner-edit-nationality').value = d.nationality || '';
            // Jamais prérempli : on ne réaffiche pas un mot de passe, et un
            // champ vide signifie « ne pas y toucher ».
            document.getElementById('owner-edit-password').value = '';

            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.getElementById('owner-edit-name').focus();
        };

        window.closeOwnerEdit = function () {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        };

        modal.addEventListener('click', (e) => { if (e.target === modal) window.closeOwnerEdit(); });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')) window.closeOwnerEdit();
        });
    })();
</script>
