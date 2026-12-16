<div class="mt-2"
     x-data="{
        period: 'month',
        customFrom: '{{ now()->startOfMonth()->toDateString() }}',
        customTo: '{{ now()->toDateString() }}',
        slug: '',
        subtab: 'discrepancies',
        loading: true,
        control: null,
        notes: [],
        noteFilter: 'open',
        periods: { today: 'Aujourd\'hui', week: 'Semaine', month: 'Mois', year: 'Année' },
        fmt(cents) {
            const v = (cents || 0) / 100;
            const hasCents = Math.abs((cents || 0) % 100) > 0;
            return new Intl.NumberFormat('fr-FR', { minimumFractionDigits: hasCents ? 2 : 0, maximumFractionDigits: 2 }).format(v);
        },
        async load() {
            this.loading = true;
            try {
                const url = new URL('{{ route('business.control.data') }}', window.location.origin);
                url.searchParams.set('period', this.period);
                if (this.period === 'custom') {
                    url.searchParams.set('from', this.customFrom);
                    url.searchParams.set('to', this.customTo);
                }
                if (this.slug) url.searchParams.set('slug', this.slug);
                const r = await fetch(url, { headers: { 'Accept': 'application/json' } });
                this.control = await r.json();
            } catch (e) { this.control = null; }
            this.loading = false;
            await this.loadNotes();
        },
        async loadNotes() {
            try {
                const url = new URL('{{ route('business.interpellations.index') }}', window.location.origin);
                if (this.noteFilter) url.searchParams.set('status', this.noteFilter);
                const r = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const j = await r.json();
                this.notes = j.items || [];
            } catch (e) { this.notes = []; }
        },
        async toggleNote(item) {
            const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
            const nextStatus = item.status === 'open' ? 'closed' : 'open';
            const resolution = nextStatus === 'closed' ? (prompt('Explication / suite retenue (optionnel) :', item.resolution_note || '') ?? item.resolution_note) : null;
            await fetch(`{{ url('business/interpellations') }}/${item.id}`, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ status: nextStatus, resolution_note: resolution }),
            });
            await this.loadNotes();
        },
        async deleteNote(id) {
            if (!confirm('Supprimer cette note du journal ?')) return;
            const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
            await fetch(`{{ url('business/interpellations') }}/${id}`, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            });
            await this.loadNotes();
        },
        interpellate(payload) {
            window.openInterpellationModal({
                ...payload,
                period_label: payload.period_label || (this.control ? this.control.range_label : this.period),
            });
        }
     }"
     @interpellation-created.window="loadNotes(); subtab = 'journal'"
     x-init="load()">

    {{-- Barre compacte : Titre + filtres --}}
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 mb-5">
        <div class="flex items-center gap-3">
            <h1 class="text-xl font-extrabold tracking-tight text-slate-800">Contrôle & Interpellations</h1>
            <button type="button" @click="interpellate({ title: '', category: 'general' })"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-indigo-700">
                + Nouvelle note
            </button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select x-model="slug" @change="load()" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700">
                <option value="">Tous les établissements</option>
                @foreach($tenants as $t)
                    <option value="{{ $t->slug }}">{{ $t->name }}</option>
                @endforeach
            </select>
            <div class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5">
                <template x-for="(label,key) in periods" :key="key">
                    <button type="button" @click="period=key; load()" class="px-2.5 py-1 text-xs font-semibold rounded-md transition" :class="period===key ? 'bg-indigo-600 text-white' : 'text-slate-500 hover:text-slate-800'" x-text="label"></button>
                </template>
            </div>
            <div class="flex items-center gap-1 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs">
                <input type="date" x-model="customFrom" class="border-0 p-0 text-xs text-slate-700 focus:ring-0">
                <span class="text-slate-400">→</span>
                <input type="date" x-model="customTo" class="border-0 p-0 text-xs text-slate-700 focus:ring-0">
                <button type="button" @click="period='custom'; load()" class="px-2 py-0.5 rounded bg-slate-800 text-white font-semibold">OK</button>
            </div>
        </div>
    </div>

    <div x-show="loading && !control" class="grid grid-cols-2 sm:grid-cols-6 gap-3 mb-5">
        <template x-for="i in 6" :key="i"><div class="h-16 rounded-xl bg-slate-100 animate-pulse"></div></template>
    </div>

    <template x-if="control">
        <div>
            {{-- Compteurs compacts cliquables --}}
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-5">
                <button type="button" @click="subtab='discrepancies'" class="text-left rounded-xl border p-3.5 transition" :class="subtab==='discrepancies' ? 'border-indigo-500 bg-indigo-50/40' : 'border-slate-200 bg-white'">
                    <p class="text-[10px] font-bold uppercase text-slate-400">Écarts caisse</p>
                    <p class="text-xl font-extrabold mt-1" :class="control.counts.cash_discrepancies > 0 ? 'text-red-600' : 'text-emerald-600'" x-text="control.counts.cash_discrepancies"></p>
                </button>
                <button type="button" @click="subtab='complimentary'" class="text-left rounded-xl border p-3.5 transition" :class="subtab==='complimentary' ? 'border-indigo-500 bg-indigo-50/40' : 'border-slate-200 bg-white'">
                    <p class="text-[10px] font-bold uppercase text-slate-400">Gratuités / Annul.</p>
                    <p class="text-xl font-extrabold mt-1 text-amber-600" x-text="control.counts.complimentary + control.counts.cancellations"></p>
                </button>
                <button type="button" @click="subtab='receivables'" class="text-left rounded-xl border p-3.5 transition" :class="subtab==='receivables' ? 'border-indigo-500 bg-indigo-50/40' : 'border-slate-200 bg-white'">
                    <p class="text-[10px] font-bold uppercase text-slate-400">Créances / Dettes</p>
                    <p class="text-xl font-extrabold mt-1 text-slate-800" x-text="control.counts.receivables + control.counts.supplier_payables"></p>
                </button>
                <button type="button" @click="subtab='stock'" class="text-left rounded-xl border p-3.5 transition" :class="subtab==='stock' ? 'border-indigo-500 bg-indigo-50/40' : 'border-slate-200 bg-white'">
                    <p class="text-[10px] font-bold uppercase text-slate-400">Stocks critiques</p>
                    <p class="text-xl font-extrabold mt-1" :class="control.counts.low_stock > 0 ? 'text-red-600' : 'text-emerald-600'" x-text="control.counts.low_stock"></p>
                </button>
                <button type="button" @click="subtab='audit'" class="text-left rounded-xl border p-3.5 transition" :class="subtab==='audit' ? 'border-indigo-500 bg-indigo-50/40' : 'border-slate-200 bg-white'">
                    <p class="text-[10px] font-bold uppercase text-slate-400">Audit sensible</p>
                    <p class="text-xl font-extrabold mt-1 text-slate-800" x-text="control.audit_logs.length"></p>
                </button>
                <button type="button" @click="subtab='journal'" class="text-left rounded-xl border p-3.5 transition" :class="subtab==='journal' ? 'border-indigo-500 bg-indigo-50/40' : 'border-slate-200 bg-white'">
                    <p class="text-[10px] font-bold uppercase text-slate-400">Mon Journal</p>
                    <p class="text-xl font-extrabold mt-1 text-indigo-600" x-text="notes.length"></p>
                </button>
            </div>

            {{-- 1. Écarts de caisse --}}
            <div x-show="subtab==='discrepancies'" class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-[10px] uppercase text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Établissement</th>
                            <th class="px-3 py-2.5 text-left">Caissier / Module</th>
                            <th class="px-3 py-2.5 text-right">Théorique <x-kpi-legend label="Solde théorique" description="Montant calculé par le système : fond initial + encaissements - décaissements." /></th>
                            <th class="px-3 py-2.5 text-right">Déclaré</th>
                            <th class="px-3 py-2.5 text-right">Écart exact</th>
                            <th class="px-3 py-2.5 text-left">Date</th>
                            <th class="px-4 py-2.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="c in control.cash_discrepancies" :key="c.establishment + '-' + c.id">
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2.5 font-bold text-slate-800" x-text="c.establishment"></td>
                                <td class="px-3 py-2.5"><span class="font-semibold" x-text="c.user"></span> <span class="text-slate-400" x-text="'(' + c.module + ')'"></span></td>
                                <td class="px-3 py-2.5 text-right font-mono" x-text="fmt(c.theoretical)"></td>
                                <td class="px-3 py-2.5 text-right font-mono" x-text="fmt(c.declared)"></td>
                                <td class="px-3 py-2.5 text-right font-mono font-bold" :class="c.discrepancy < 0 ? 'text-red-600' : 'text-amber-600'" x-text="fmt(c.discrepancy)"></td>
                                <td class="px-3 py-2.5 text-slate-500" x-text="c.closed_at"></td>
                                <td class="px-4 py-2.5 text-right">
                                    <button type="button" @click="interpellate({ tenant_id: c.tenant_id, director_name: c.user, category: 'caisse', metric_label: 'Écart caisse ' + c.module, captured_amount: c.discrepancy, title: 'Écart caisse ' + c.module + ' (' + c.user + ')', note: c.notes || 'Justification demandée sur cet écart exact.' })"
                                            class="px-2.5 py-1 rounded bg-indigo-50 text-indigo-700 font-bold hover:bg-indigo-100">
                                        Interpeller
                                    </button>
                                </td>
                            </tr>
                        </template>
                        <template x-if="control.cash_discrepancies.length === 0">
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Aucun écart de caisse ni session en attente.</td></tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- 2. Gratuités & Annulations --}}
            <div x-show="subtab==='complimentary'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-100 font-bold text-xs text-slate-800">Séjours gratuits (Manque à gagner <x-kpi-legend label="Manque à gagner" description="Valeur théorique au tarif public des séjours accordés gratuitement." />)</div>
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                            <tr><th class="px-3 py-2 text-left">Hôtel / Résa</th><th class="px-3 py-2 text-right">Valeur</th><th class="px-3 py-2 text-right">Action</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="g in control.complimentary" :key="g.establishment + g.booking_number">
                                <tr>
                                    <td class="px-3 py-2"><span class="font-bold" x-text="g.establishment"></span> · <span x-text="g.booking_number"></span> <span class="block text-[10px] text-slate-500" x-text="g.reason"></span></td>
                                    <td class="px-3 py-2 text-right font-mono font-bold text-amber-700" x-text="fmt(g.value)"></td>
                                    <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: g.tenant_id, category: 'recette', metric_label: 'Gratuité ' + g.booking_number, captured_amount: g.value, title: 'Gratuité ' + g.booking_number, note: 'Motif saisi : ' + g.reason })" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold">Interpeller</button></td>
                                </tr>
                            </template>
                            <template x-if="control.complimentary.length === 0"><tr><td colspan="3" class="px-3 py-6 text-center text-slate-400">Aucune gratuité.</td></tr></template>
                        </tbody>
                    </table>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-100 font-bold text-xs text-slate-800">Annulations enregistrées</div>
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                            <tr><th class="px-3 py-2 text-left">Hôtel / Dossier</th><th class="px-3 py-2 text-right">Pénalité</th><th class="px-3 py-2 text-right">Action</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="a in control.cancellations" :key="a.establishment + a.number">
                                <tr>
                                    <td class="px-3 py-2"><span class="font-bold" x-text="a.establishment"></span> · <span x-text="a.booking_number"></span> <span class="block text-[10px] text-slate-500" x-text="a.reason + ' (par ' + a.by + ')'"></span></td>
                                    <td class="px-3 py-2 text-right font-mono" x-text="fmt(a.penalty) + (a.penalty_waived ? ' (levée)' : '')"></td>
                                    <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: a.tenant_id, category: 'occupation', metric_label: 'Annulation ' + a.booking_number, captured_amount: a.penalty, title: 'Annulation ' + a.booking_number, note: a.reason })" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold">Interpeller</button></td>
                                </tr>
                            </template>
                            <template x-if="control.cancellations.length === 0"><tr><td colspan="3" class="px-3 py-6 text-center text-slate-400">Aucune annulation.</td></tr></template>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 3. Créances clients & Dettes fournisseurs --}}
            <div x-show="subtab==='receivables'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-100 font-bold text-xs text-slate-800">Créances clients ouvertes</div>
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                            <tr><th class="px-3 py-2 text-left">Hôtel / Client</th><th class="px-3 py-2 text-right">Âge</th><th class="px-3 py-2 text-right">Dû exact</th><th class="px-3 py-2 text-right">Action</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="r in control.receivables" :key="r.establishment + r.number">
                                <tr>
                                    <td class="px-3 py-2"><span class="font-bold" x-text="r.establishment"></span> · <span x-text="r.number"></span> <span class="block text-[10px] text-slate-500" x-text="r.customer"></span></td>
                                    <td class="px-3 py-2 text-right" :class="r.is_overdue ? 'text-red-600 font-bold' : 'text-slate-500'" x-text="r.days_open + ' j'"></td>
                                    <td class="px-3 py-2 text-right font-mono font-bold text-red-600" x-text="fmt(r.due)"></td>
                                    <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: r.tenant_id, category: 'creance', metric_label: 'Facture ' + r.number, captured_amount: r.due, title: 'Impayé ' + r.number + ' (' + r.customer + ')', note: 'Créance ouverte depuis ' + r.days_open + ' jours.' })" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold">Interpeller</button></td>
                                </tr>
                            </template>
                            <template x-if="control.receivables.length === 0"><tr><td colspan="4" class="px-3 py-6 text-center text-slate-400">Aucune créance ouverte.</td></tr></template>
                        </tbody>
                    </table>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-100 font-bold text-xs text-slate-800">Dettes fournisseurs ouvertes</div>
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                            <tr><th class="px-3 py-2 text-left">Hôtel / Fournisseur</th><th class="px-3 py-2 text-right">Échéance</th><th class="px-3 py-2 text-right">Solde dû</th><th class="px-3 py-2 text-right">Action</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="p in control.supplier_payables" :key="p.establishment + p.number">
                                <tr>
                                    <td class="px-3 py-2"><span class="font-bold" x-text="p.establishment"></span> · <span x-text="p.supplier"></span> <span class="block text-[10px] text-slate-500" x-text="p.number + ' — ' + p.label"></span></td>
                                    <td class="px-3 py-2 text-right" :class="p.overdue_days > 0 ? 'text-red-600 font-bold' : 'text-slate-500'" x-text="p.due_date"></td>
                                    <td class="px-3 py-2 text-right font-mono font-bold text-amber-700" x-text="fmt(p.balance_due)"></td>
                                    <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: p.tenant_id, category: 'dette', metric_label: 'Fournisseur ' + p.number, captured_amount: p.balance_due, title: 'Dette fournisseur ' + p.supplier, note: 'Échéance ' + p.due_date })" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold">Interpeller</button></td>
                                </tr>
                            </template>
                            <template x-if="control.supplier_payables.length === 0"><tr><td colspan="4" class="px-3 py-6 text-center text-slate-400">Aucune dette fournisseur ouverte.</td></tr></template>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 4. Stocks critiques --}}
            <div x-show="subtab==='stock'" class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-[10px] uppercase text-slate-500 border-b border-slate-200">
                        <tr><th class="px-4 py-2.5 text-left">Établissement</th><th class="px-3 py-2.5 text-left">Article</th><th class="px-3 py-2.5 text-right">Stock actuel</th><th class="px-3 py-2.5 text-right">Seuil mini</th><th class="px-4 py-2.5 text-right">Action</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="st in control.low_stock" :key="st.establishment + st.name">
                            <tr>
                                <td class="px-4 py-2 font-bold text-slate-800" x-text="st.establishment"></td>
                                <td class="px-3 py-2" x-text="st.name"></td>
                                <td class="px-3 py-2 text-right font-mono font-bold" :class="st.current_stock <= 0 ? 'text-red-600' : 'text-amber-600'" x-text="st.current_stock + ' ' + st.unit"></td>
                                <td class="px-3 py-2 text-right text-slate-500" x-text="st.min_stock + ' ' + st.unit"></td>
                                <td class="px-4 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: st.tenant_id, category: 'stock', metric_label: st.name, title: 'Rupture / Seuil stock : ' + st.name, note: 'Stock actuel : ' + st.current_stock + ' ' + st.unit })" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold">Interpeller</button></td>
                            </tr>
                        </template>
                        <template x-if="control.low_stock.length === 0"><tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Aucune alerte stock.</td></tr></template>
                    </tbody>
                </table>
            </div>

            {{-- 5. Journal d'audit sensible --}}
            <div x-show="subtab==='audit'" class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-[10px] uppercase text-slate-500 border-b border-slate-200">
                        <tr><th class="px-4 py-2.5 text-left">Établissement</th><th class="px-3 py-2.5 text-left">Utilisateur</th><th class="px-3 py-2.5 text-left">Module</th><th class="px-3 py-2.5 text-left">Action</th><th class="px-4 py-2.5 text-right">Date</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(al, idx) in control.audit_logs" :key="idx">
                            <tr>
                                <td class="px-4 py-2 font-bold text-slate-800" x-text="al.establishment"></td>
                                <td class="px-3 py-2" x-text="al.user"></td>
                                <td class="px-3 py-2 text-slate-500" x-text="al.module"></td>
                                <td class="px-3 py-2 text-slate-700" x-text="al.action"></td>
                                <td class="px-4 py-2 text-right text-slate-400" x-text="al.at"></td>
                            </tr>
                        </template>
                        <template x-if="control.audit_logs.length === 0"><tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Aucune action enregistrée.</td></tr></template>
                    </tbody>
                </table>
            </div>

            {{-- 6. Journal interne propriétaire --}}
            <div x-show="subtab==='journal'" class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                <div class="px-5 py-3 border-b border-slate-100 flex items-center justify-between gap-2">
                    <span class="font-bold text-xs text-slate-800">Journal interne propriétaire</span>
                    <div class="flex items-center gap-1 text-xs">
                        <button type="button" @click="noteFilter='open'; loadNotes()" class="px-2.5 py-1 rounded font-semibold" :class="noteFilter==='open' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Ouverts</button>
                        <button type="button" @click="noteFilter='closed'; loadNotes()" class="px-2.5 py-1 rounded font-semibold" :class="noteFilter==='closed' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Clôturés</button>
                        <button type="button" @click="noteFilter=''; loadNotes()" class="px-2.5 py-1 rounded font-semibold" :class="noteFilter==='' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Tous</button>
                    </div>
                </div>
                <div class="divide-y divide-slate-100">
                    <template x-for="n in notes" :key="n.id">
                        <div class="p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-3 hover:bg-slate-50/50">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                    <span class="px-2 py-0.5 rounded font-bold text-[10px]" :class="n.status==='open' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700'" x-text="n.status==='open' ? 'OUVERT' : 'CLÔTURÉ'"></span>
                                    <span class="font-bold text-slate-900" x-text="n.title"></span>
                                    <span class="text-slate-400">·</span>
                                    <span class="font-semibold text-indigo-700" x-text="n.establishment"></span>
                                    <template x-if="n.director_name"><span class="text-slate-500" x-text="'→ ' + n.director_name"></span></template>
                                    <template x-if="n.captured_amount !== null"><span class="font-mono font-bold text-slate-700" x-text="fmt(n.captured_amount) + ' FCFA'"></span></template>
                                </div>
                                <p class="text-xs text-slate-700" x-text="n.note"></p>
                                <template x-if="n.adjustment_proposal">
                                    <p class="text-[11px] text-indigo-700"><span class="font-bold">Ajustement proposé :</span> <span x-text="n.adjustment_proposal"></span></p>
                                </template>
                                <template x-if="n.resolution_note">
                                    <p class="text-[11px] text-emerald-700"><span class="font-bold">Réponse / Suite :</span> <span x-text="n.resolution_note"></span></p>
                                </template>
                                <p class="text-[10px] text-slate-400" x-text="n.created_at + (n.period_label ? ' · Période : ' + n.period_label : '')"></p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0 text-xs">
                                <button type="button" @click="toggleNote(n)" class="px-2.5 py-1 rounded border border-slate-300 font-semibold text-slate-700 hover:bg-slate-100" x-text="n.status==='open' ? 'Clôturer' : 'Rouvrir'"></button>
                                <button type="button" @click="deleteNote(n.id)" class="px-2 py-1 rounded text-red-600 hover:bg-red-50 font-semibold">Suppr.</button>
                            </div>
                        </div>
                    </template>
                    <template x-if="notes.length === 0">
                        <div class="p-8 text-center text-xs text-slate-400">Aucune note dans cette vue.</div>
                    </template>
                </div>
            </div>
        </div>
    </template>
</div>
