@php
    $interpellationTenants = $tenants ?? collect();
    $interpellationCategories = \App\Models\OwnerInterpellation::CATEGORIES;
@endphp

<div x-data="ownerInterpellationModal()"
     @open-interpellation.window="openWith($event.detail)"
     x-show="open"
     style="display: none;"
     class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
    <div @click.away="close()" class="w-full max-w-lg rounded-xl bg-white shadow-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between">
            <h3 class="text-sm font-bold">Noter / Interpeller le directeur</h3>
            <button type="button" @click="close()" class="text-slate-400 hover:text-white text-lg leading-none">&times;</button>
        </div>

        <form @submit.prevent="submit()" class="p-5 space-y-3 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Établissement *</label>
                    <select x-model="form.tenant_id" required class="w-full rounded-lg border-slate-300 text-xs">
                        <option value="">— Choisir —</option>
                        @foreach($interpellationTenants as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Directeur / Responsable visé</label>
                    <input type="text" x-model="form.director_name" placeholder="Ex : DG / Contrôleur"
                           class="w-full rounded-lg border-slate-300 text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Catégorie</label>
                    <select x-model="form.category" class="w-full rounded-lg border-slate-300 text-xs">
                        @foreach($interpellationCategories as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Période concernée</label>
                    <input type="text" x-model="form.period_label" placeholder="Ex : 01/11 – 15/11/2026"
                           class="w-full rounded-lg border-slate-300 text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Titre / Objet *</label>
                    <input type="text" x-model="form.title" required placeholder="Ex : Écart de caisse réception"
                           class="w-full rounded-lg border-slate-300 text-xs">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Montant / Indicateur capturé</label>
                    <input type="text" x-model="displayAmount" readonly
                           class="w-full rounded-lg border-slate-200 bg-slate-50 text-xs font-mono text-slate-700">
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-600 mb-1">Constat / Question au directeur *</label>
                <textarea x-model="form.note" rows="3" required placeholder="Explications attendues sur ce chiffre..."
                          class="w-full rounded-lg border-slate-300 text-xs"></textarea>
            </div>

            <div>
                <label class="block font-bold text-slate-600 mb-1">Proposition d'ajustement</label>
                <textarea x-model="form.adjustment_proposal" rows="2" placeholder="Ex : Contrôle double signature à la clôture..."
                          class="w-full rounded-lg border-slate-300 text-xs"></textarea>
            </div>

            <div x-show="error" class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-red-700 font-semibold" x-text="error"></div>

            <div class="pt-2 flex items-center justify-end gap-2 border-t border-slate-100">
                <button type="button" @click="close()" class="rounded-lg border border-slate-300 px-3.5 py-2 font-semibold text-slate-600 hover:bg-slate-50">
                    Annuler
                </button>
                <button type="submit" :disabled="saving"
                        class="rounded-lg bg-indigo-600 px-4 py-2 font-bold text-white hover:bg-indigo-700 disabled:opacity-50">
                    <span x-text="saving ? 'Enregistrement…' : 'Enregistrer dans mon journal'"></span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
window.openInterpellationModal = function(detail = {}) {
    window.dispatchEvent(new CustomEvent('open-interpellation', { detail }));
};

function ownerInterpellationModal() {
    return {
        open: false,
        saving: false,
        error: null,
        displayAmount: '—',
        form: {
            tenant_id: '',
            director_name: '',
            category: 'general',
            metric_label: '',
            captured_amount: null,
            period_label: '',
            title: '',
            note: '',
            adjustment_proposal: '',
        },
        openWith(d = {}) {
            this.error = null;
            this.form = {
                tenant_id: d.tenant_id ? String(d.tenant_id) : '',
                director_name: d.director_name || '',
                category: d.category || 'general',
                metric_label: d.metric_label || '',
                captured_amount: d.captured_amount !== undefined ? d.captured_amount : null,
                period_label: d.period_label || '',
                title: d.title || '',
                note: d.note || '',
                adjustment_proposal: d.adjustment_proposal || '',
            };
            if (this.form.captured_amount !== null && this.form.captured_amount !== '') {
                const v = this.form.captured_amount / 100;
                const dec = Math.abs(this.form.captured_amount % 100) > 0 ? 2 : 0;
                this.displayAmount = (this.form.metric_label ? this.form.metric_label + ' : ' : '')
                    + new Intl.NumberFormat('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: 2 }).format(v) + ' FCFA';
            } else {
                this.displayAmount = this.form.metric_label || '—';
            }
            this.open = true;
        },
        close() { this.open = false; },
        async submit() {
            this.saving = true;
            this.error = null;
            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch('{{ route('business.interpellations.store') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token,
                    },
                    body: JSON.stringify({
                        ...this.form,
                        tenant_id: this.form.tenant_id ? Number(this.form.tenant_id) : null,
                    }),
                });
                const json = await res.json();
                if (!res.ok) {
                    this.error = json.message || 'Erreur lors de l\'enregistrement.';
                } else {
                    this.open = false;
                    window.dispatchEvent(new CustomEvent('interpellation-created', { detail: json.item }));
                }
            } catch (e) {
                this.error = 'Erreur réseau.';
            }
            this.saving = false;
        },
    };
}
</script>
