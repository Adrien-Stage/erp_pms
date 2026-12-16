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
            <h1 class="text-xl font-bold tracking-tight text-[#121316]">Contrôle & Interpellations</h1>
            <button type="button" @click="interpellate({ title: '', category: 'general' })"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-[#121316] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#7122FA] transition">
                + Nouvelle note
            </button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select x-model="slug" @change="load()" class="rounded-lg border border-[#E4E4E7] bg-white px-3 py-1.5 text-xs font-medium text-[#121316] focus:border-[#7122FA] focus:ring-[#7122FA]">
                <option value="">Tous les établissements</option>
                @foreach($tenants as $t)
                    <option value="{{ $t->slug }}">{{ $t->name }}</option>
                @endforeach
            </select>
            <div class="inline-flex rounded-lg border border-[#E4E4E7] bg-[#F3F4F6] p-0.5">
                <template x-for="(label,key) in periods" :key="key">
                    <button type="button" @click="period=key; load()" class="px-2.5 py-1 text-xs font-medium rounded-md transition" :class="period===key ? 'bg-white text-[#121316] font-semibold shadow-xs' : 'text-[#52525B] hover:text-[#121316]'" x-text="label"></button>
                </template>
            </div>
            <div class="flex items-center gap-1 bg-white border border-[#E4E4E7] rounded-lg px-2 py-1 text-xs">
                <input type="date" x-model="customFrom" class="border-0 p-0 text-xs text-[#121316] focus:ring-0">
                <span class="text-[#71717A]">→</span>
                <input type="date" x-model="customTo" class="border-0 p-0 text-xs text-[#121316] focus:ring-0">
                <button type="button" @click="period='custom'; load()" class="px-2 py-0.5 rounded bg-[#121316] hover:bg-[#7122FA] text-white font-semibold transition">OK</button>
            </div>
        </div>
    </div>

    <div x-show="loading && !control" class="grid grid-cols-2 sm:grid-cols-6 gap-3 mb-5">
        <template x-for="i in 6" :key="i"><div class="h-16 rounded-lg bg-[#F3F4F6] animate-pulse"></div></template>
    </div>

    <template x-if="control">
        <div>
            {{-- Compteurs compacts cliquables --}}
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 border border-[#E4E4E7] rounded-xl bg-white overflow-hidden divide-y sm:divide-y-0 sm:divide-x divide-[#E4E4E7] mb-5">
                <button type="button" @click="subtab='discrepancies'" class="text-left p-3.5 transition hover:bg-[#FAFAFA]" :class="subtab==='discrepancies' ? 'bg-[#F4EEFF]/60 ring-1 ring-inset ring-[#7122FA]' : 'bg-white'">
                    <p class="text-[11px] font-medium text-[#71717A]">Écarts caisse</p>
                    <p class="text-xl font-bold tabular-nums mt-1" :class="control.counts.cash_discrepancies > 0 ? 'text-red-600' : 'text-emerald-600'" x-text="control.counts.cash_discrepancies"></p>
                </button>
                <button type="button" @click="subtab='complimentary'" class="text-left p-3.5 transition hover:bg-[#FAFAFA]" :class="subtab==='complimentary' ? 'bg-[#F4EEFF]/60 ring-1 ring-inset ring-[#7122FA]' : 'bg-white'">
                    <p class="text-[11px] font-medium text-[#71717A]">Gratuités / Annul.</p>
                    <p class="text-xl font-bold tabular-nums mt-1 text-amber-600" x-text="control.counts.complimentary + control.counts.cancellations"></p>
                </button>
                <button type="button" @click="subtab='receivables'" class="text-left p-3.5 transition hover:bg-[#FAFAFA]" :class="subtab==='receivables' ? 'bg-[#F4EEFF]/60 ring-1 ring-inset ring-[#7122FA]' : 'bg-white'">
                    <p class="text-[11px] font-medium text-[#71717A]">Créances / Dettes</p>
                    <p class="text-xl font-bold tabular-nums mt-1 text-[#121316]" x-text="control.counts.receivables + control.counts.supplier_payables"></p>
                </button>
                <button type="button" @click="subtab='stock'" class="text-left p-3.5 transition hover:bg-[#FAFAFA]" :class="subtab==='stock' ? 'bg-[#F4EEFF]/60 ring-1 ring-inset ring-[#7122FA]' : 'bg-white'">
                    <p class="text-[11px] font-medium text-[#71717A]">Stocks critiques</p>
                    <p class="text-xl font-bold tabular-nums mt-1" :class="control.counts.low_stock > 0 ? 'text-red-600' : 'text-emerald-600'" x-text="control.counts.low_stock"></p>
                </button>
                <button type="button" @click="subtab='audit'" class="text-left p-3.5 transition hover:bg-[#FAFAFA]" :class="subtab==='audit' ? 'bg-[#F4EEFF]/60 ring-1 ring-inset ring-[#7122FA]' : 'bg-white'">
                    <p class="text-[11px] font-medium text-[#71717A]">Audit sensible</p>
                    <p class="text-xl font-bold tabular-nums mt-1 text-[#121316]" x-text="control.audit_logs.length"></p>
                </button>
                <button type="button" @click="subtab='journal'" class="text-left p-3.5 transition hover:bg-[#FAFAFA]" :class="subtab==='journal' ? 'bg-[#F4EEFF]/60 ring-1 ring-inset ring-[#7122FA]' : 'bg-white'">
                    <p class="text-[11px] font-medium text-[#71717A]">Mon Journal</p>
                    <p class="text-xl font-bold tabular-nums mt-1 text-[#7122FA]" x-text="notes.length"></p>
                </button>
            </div>

            {{-- 1. Écarts de caisse --}}
            <div x-show="subtab==='discrepancies'" class="rounded-xl border border-[#E4E4E7] bg-white overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]">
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
                    <tbody class="divide-y divide-[#E4E4E7]">
                        <template x-for="c in control.cash_discrepancies" :key="c.establishment + '-' + c.id">
                            <tr class="hover:bg-[#FAFAFA]">
                                <td class="px-4 py-2.5 font-semibold text-[#121316]" x-text="c.establishment"></td>
                                <td class="px-3 py-2.5"><span class="font-medium text-[#121316]" x-text="c.user"></span> <span class="text-[#71717A]" x-text="'(' + c.module + ')'"></span></td>
                                <td class="px-3 py-2.5 text-right font-mono tabular-nums" x-text="fmt(c.theoretical)"></td>
                                <td class="px-3 py-2.5 text-right font-mono tabular-nums" x-text="fmt(c.declared)"></td>
                                <td class="px-3 py-2.5 text-right font-mono tabular-nums font-semibold" :class="c.discrepancy < 0 ? 'text-red-600' : 'text-amber-600'" x-text="fmt(c.discrepancy)"></td>
                                <td class="px-3 py-2.5 text-[#71717A]" x-text="c.closed_at"></td>
                                <td class="px-4 py-2.5 text-right">
                                    <button type="button" @click="interpellate({ tenant_id: c.tenant_id, director_name: c.user, category: 'caisse', metric_label: 'Écart caisse ' + c.module, captured_amount: c.discrepancy, title: 'Écart caisse ' + c.module + ' (' + c.user + ')', note: c.notes || 'Justification demandée sur cet écart exact.' })"
                                            class="px-2.5 py-1 rounded-md bg-[#F4EEFF] text-[#7122FA] font-semibold hover:bg-[#E9DCFF] transition">
                                        Interpeller
                                    </button>
                                </td>
                            </tr>
                        </template>
                        <template x-if="control.cash_discrepancies.length === 0">
                            <tr><td colspan="7" class="px-4 py-8 text-center text-[#71717A]">Aucun écart de caisse ni session en attente.</td></tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- 2. Gratuités & Annulations --}}
            <div x-show="subtab==='complimentary'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">Séjours gratuits (Manque à gagner <x-kpi-legend label="Manque à gagner" description="Valeur théorique au tarif public des séjours accordés gratuitement." />)</div>
                    <table class="w-full text-xs">
                        <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]">
                            <tr><th class="px-3 py-2 text-left">Hôtel / Résa</th><th class="px-3 py-2 text-right">Valeur</th><th class="px-3 py-2 text-right">Action</th></tr>
                        </thead>
                        <tbody class="divide-y divide-[#E4E4E7]">
                            <template x-for="g in control.complimentary" :key="g.establishment + g.booking_number">
                                <tr class="hover:bg-[#FAFAFA]">
                                    <td class="px-3 py-2"><span class="font-semibold text-[#121316]" x-text="g.establishment"></span> · <span x-text="g.booking_number"></span> <span class="block text-[10px] text-[#71717A]" x-text="g.reason"></span></td>
                                    <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold text-amber-700" x-text="fmt(g.value)"></td>
                                    <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: g.tenant_id, category: 'recette', metric_label: 'Gratuité ' + g.booking_number, captured_amount: g.value, title: 'Gratuité ' + g.booking_number, note: 'Motif saisi : ' + g.reason })" class="px-2 py-0.5 rounded bg-[#F4EEFF] text-[#7122FA] font-semibold">Interpeller</button></td>
                                </tr>
                            </template>
                            <template x-if="control.complimentary.length === 0"><tr><td colspan="3" class="px-3 py-6 text-center text-[#71717A]">Aucune gratuité.</td></tr></template>
                        </tbody>
                    </table>
                </div>
                <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">Annulations enregistrées</div>
                    <table class="w-full text-xs">
                        <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]">
                            <tr><th class="px-3 py-2 text-left">Hôtel / Dossier</th><th class="px-3 py-2 text-right">Pénalité</th><th class="px-3 py-2 text-right">Action</th></tr>
                        </thead>
                        <tbody class="divide-y divide-[#E4E4E7]">
                            <template x-for="a in control.cancellations" :key="a.establishment + a.number">
                                <tr class="hover:bg-[#FAFAFA]">
                                    <td class="px-3 py-2"><span class="font-semibold text-[#121316]" x-text="a.establishment"></span> · <span x-text="a.booking_number"></span> <span class="block text-[10px] text-[#71717A]" x-text="a.reason + ' (par ' + a.by + ')'"></span></td>
                                    <td class="px-3 py-2 text-right font-mono tabular-nums" x-text="fmt(a.penalty) + (a.penalty_waived ? ' (levée)' : '')"></td>
                                    <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: a.tenant_id, category: 'occupation', metric_label: 'Annulation ' + a.booking_number, captured_amount: a.penalty, title: 'Annulation ' + a.booking_number, note: a.reason })" class="px-2 py-0.5 rounded bg-[#F4EEFF] text-[#7122FA] font-semibold">Interpeller</button></td>
                                </tr>
                            </template>
                            <template x-if="control.cancellations.length === 0"><tr><td colspan="3" class="px-3 py-6 text-center text-[#71717A]">Aucune annulation.</td></tr></template>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 3. Créances clients & Dettes fournisseurs --}}
            <div x-show="subtab==='receivables'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">Créances clients ouvertes</div>
                    <table class="w-full text-xs">
                        <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]">
                            <tr><th class="px-3 py-2 text-left">Hôtel / Client</th><th class="px-3 py-2 text-right">Âge</th><th class="px-3 py-2 text-right">Dû exact</th><th class="px-3 py-2 text-right">Action</th></tr>
                        </thead>
                        <tbody class="divide-y divide-[#E4E4E7]">
                            <template x-for="r in control.receivables" :key="r.establishment + r.number">
                                <tr class="hover:bg-[#FAFAFA]">
                                    <td class="px-3 py-2"><span class="font-semibold text-[#121316]" x-text="r.establishment"></span> · <span x-text="r.number"></span> <span class="block text-[10px] text-[#71717A]" x-text="r.customer"></span></td>
                                    <td class="px-3 py-2 text-right tabular-nums" :class="r.is_overdue ? 'text-red-600 font-semibold' : 'text-[#71717A]'" x-text="r.days_open + ' j'"></td>
                                    <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold text-red-600" x-text="fmt(r.due)"></td>
                                    <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: r.tenant_id, category: 'creance', metric_label: 'Facture ' + r.number, captured_amount: r.due, title: 'Impayé ' + r.number + ' (' + r.customer + ')', note: 'Créance ouverte depuis ' + r.days_open + ' jours.' })" class="px-2 py-0.5 rounded bg-[#F4EEFF] text-[#7122FA] font-semibold">Interpeller</button></td>
                                </tr>
                            </template>
                            <template x-if="control.receivables.length === 0"><tr><td colspan="4" class="px-3 py-6 text-center text-[#71717A]">Aucune créance ouverte.</td></tr></template>
                        </tbody>
                    </table>
                </div>
                <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">Dettes fournisseurs ouvertes</div>
                    <table class="w-full text-xs">
                        <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]">
                            <tr><th class="px-3 py-2 text-left">Hôtel / Fournisseur</th><th class="px-3 py-2 text-right">Échéance</th><th class="px-3 py-2 text-right">Solde dû</th><th class="px-3 py-2 text-right">Action</th></tr>
                        </thead>
                        <tbody class="divide-y divide-[#E4E4E7]">
                            <template x-for="p in control.supplier_payables" :key="p.establishment + p.number">
                                <tr class="hover:bg-[#FAFAFA]">
                                    <td class="px-3 py-2"><span class="font-semibold text-[#121316]" x-text="p.establishment"></span> · <span x-text="p.supplier"></span> <span class="block text-[10px] text-[#71717A]" x-text="p.number + ' — ' + p.label"></span></td>
                                    <td class="px-3 py-2 text-right tabular-nums" :class="p.overdue_days > 0 ? 'text-red-600 font-semibold' : 'text-[#71717A]'" x-text="p.due_date"></td>
                                    <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold text-amber-700" x-text="fmt(p.balance_due)"></td>
                                    <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: p.tenant_id, category: 'dette', metric_label: 'Fournisseur ' + p.number, captured_amount: p.balance_due, title: 'Dette fournisseur ' + p.supplier, note: 'Échéance ' + p.due_date })" class="px-2 py-0.5 rounded bg-[#F4EEFF] text-[#7122FA] font-semibold">Interpeller</button></td>
                                </tr>
                            </template>
                            <template x-if="control.supplier_payables.length === 0"><tr><td colspan="4" class="px-3 py-6 text-center text-[#71717A]">Aucune dette fournisseur ouverte.</td></tr></template>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 4. Stocks critiques --}}
            <div x-show="subtab==='stock'" class="rounded-xl border border-[#E4E4E7] bg-white overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]">
                        <tr><th class="px-4 py-2.5 text-left">Établissement</th><th class="px-3 py-2.5 text-left">Article</th><th class="px-3 py-2.5 text-right">Stock actuel</th><th class="px-3 py-2.5 text-right">Seuil mini</th><th class="px-4 py-2.5 text-right">Action</th></tr>
                    </thead>
                    <tbody class="divide-y divide-[#E4E4E7]">
                        <template x-for="st in control.low_stock" :key="st.establishment + st.name">
                            <tr class="hover:bg-[#FAFAFA]">
                                <td class="px-4 py-2 font-semibold text-[#121316]" x-text="st.establishment"></td>
                                <td class="px-3 py-2" x-text="st.name"></td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold" :class="st.current_stock <= 0 ? 'text-red-600' : 'text-amber-600'" x-text="st.current_stock + ' ' + st.unit"></td>
                                <td class="px-3 py-2 text-right tabular-nums text-[#71717A]" x-text="st.min_stock + ' ' + st.unit"></td>
                                <td class="px-4 py-2 text-right"><button type="button" @click="interpellate({ tenant_id: st.tenant_id, category: 'stock', metric_label: st.name, title: 'Rupture / Seuil stock : ' + st.name, note: 'Stock actuel : ' + st.current_stock + ' ' + st.unit })" class="px-2 py-0.5 rounded bg-[#F4EEFF] text-[#7122FA] font-semibold">Interpeller</button></td>
                            </tr>
                        </template>
                        <template x-if="control.low_stock.length === 0"><tr><td colspan="5" class="px-4 py-8 text-center text-[#71717A]">Aucune alerte stock.</td></tr></template>
                    </tbody>
                </table>
            </div>

            {{-- 5. Journal d'audit sensible --}}
            <div x-show="subtab==='audit'" class="rounded-xl border border-[#E4E4E7] bg-white overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]">
                        <tr><th class="px-4 py-2.5 text-left">Établissement</th><th class="px-3 py-2.5 text-left">Utilisateur</th><th class="px-3 py-2.5 text-left">Module</th><th class="px-3 py-2.5 text-left">Action</th><th class="px-4 py-2.5 text-right">Date</th></tr>
                    </thead>
                    <tbody class="divide-y divide-[#E4E4E7]">
                        <template x-for="(al, idx) in control.audit_logs" :key="idx">
                            <tr class="hover:bg-[#FAFAFA]">
                                <td class="px-4 py-2 font-semibold text-[#121316]" x-text="al.establishment"></td>
                                <td class="px-3 py-2" x-text="al.user"></td>
                                <td class="px-3 py-2 text-[#71717A]" x-text="al.module"></td>
                                <td class="px-3 py-2 text-[#121316]" x-text="al.action"></td>
                                <td class="px-4 py-2 text-right text-[#71717A]" x-text="al.at"></td>
                            </tr>
                        </template>
                        <template x-if="control.audit_logs.length === 0"><tr><td colspan="5" class="px-4 py-8 text-center text-[#71717A]">Aucune action enregistrée.</td></tr></template>
                    </tbody>
                </table>
            </div>

            {{-- 6. Journal interne propriétaire --}}
            <div x-show="subtab==='journal'" class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                <div class="px-5 py-3 border-b border-[#E4E4E7] flex items-center justify-between gap-2">
                    <span class="font-semibold text-xs text-[#121316]">Journal interne propriétaire</span>
                    <div class="flex items-center gap-1 rounded-lg bg-[#F3F4F6] p-0.5 text-xs">
                        <button type="button" @click="noteFilter='open'; loadNotes()" class="px-2.5 py-1 rounded-md font-medium" :class="noteFilter==='open' ? 'bg-white text-[#121316] font-semibold shadow-xs' : 'text-[#52525B]'">Ouverts</button>
                        <button type="button" @click="noteFilter='closed'; loadNotes()" class="px-2.5 py-1 rounded-md font-medium" :class="noteFilter==='closed' ? 'bg-white text-[#121316] font-semibold shadow-xs' : 'text-[#52525B]'">Clôturés</button>
                        <button type="button" @click="noteFilter=''; loadNotes()" class="px-2.5 py-1 rounded-md font-medium" :class="noteFilter==='' ? 'bg-white text-[#121316] font-semibold shadow-xs' : 'text-[#52525B]'">Tous</button>
                    </div>
                </div>
                <div class="divide-y divide-[#E4E4E7]">
                    <template x-for="n in notes" :key="n.id">
                        <div class="p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-3 hover:bg-[#FAFAFA]">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                    <span class="px-2 py-0.5 rounded-full font-semibold text-[10px] border" :class="n.status==='open' ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'" x-text="n.status==='open' ? 'OUVERT' : 'CLÔTURÉ'"></span>
                                    <span class="font-semibold text-[#121316]" x-text="n.title"></span>
                                    <span class="text-[#71717A]">·</span>
                                    <span class="font-semibold text-[#7122FA]" x-text="n.establishment"></span>
                                    <template x-if="n.director_name"><span class="text-[#52525B]" x-text="'→ ' + n.director_name"></span></template>
                                    <template x-if="n.captured_amount !== null"><span class="font-mono tabular-nums font-semibold text-[#121316]" x-text="fmt(n.captured_amount) + ' FCFA'"></span></template>
                                </div>
                                <p class="text-xs text-[#52525B]" x-text="n.note"></p>
                                <template x-if="n.adjustment_proposal">
                                    <p class="text-[11px] text-[#7122FA]"><span class="font-semibold">Ajustement proposé :</span> <span x-text="n.adjustment_proposal"></span></p>
                                </template>
                                <template x-if="n.resolution_note">
                                    <p class="text-[11px] text-emerald-700"><span class="font-semibold">Réponse / Suite :</span> <span x-text="n.resolution_note"></span></p>
                                </template>
                                <p class="text-[10px] text-[#71717A]" x-text="n.created_at + (n.period_label ? ' · Période : ' + n.period_label : '')"></p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0 text-xs">
                                <button type="button" @click="toggleNote(n)" class="px-2.5 py-1 rounded-md border border-[#E4E4E7] bg-white font-medium text-[#121316] hover:bg-[#F3F4F6]" x-text="n.status==='open' ? 'Clôturer' : 'Rouvrir'"></button>
                                <button type="button" @click="deleteNote(n.id)" class="px-2 py-1 rounded-md text-red-600 hover:bg-red-50 font-medium">Suppr.</button>
                            </div>
                        </div>
                    </template>
                    <template x-if="notes.length === 0">
                        <div class="p-8 text-center text-xs text-[#71717A]">Aucune note dans cette vue.</div>
                    </template>
                </div>
            </div>
        </div>
    </template>
</div>
