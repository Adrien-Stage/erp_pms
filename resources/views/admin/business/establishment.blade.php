@php
    $tabMenus = [
        'finance' => ['label' => 'Situation & Audit'],
        'info'    => ['label' => 'Informations'],
        'users'   => ['label' => 'Utilisateurs'],
    ];
    $section = $section ?? request('section', 'finance');
    $dockerBadge = match($tenant->docker_status) {
        'running'  => ['label' => 'En ligne',   'classes' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500'],
        'creating' => ['label' => 'Démarrage…', 'classes' => 'bg-amber-50 text-amber-700 border-amber-200',     'dot' => 'bg-amber-500 animate-pulse'],
        'error'    => ['label' => 'Erreur',     'classes' => 'bg-red-50 text-red-700 border-red-200',           'dot' => 'bg-red-500'],
        default    => ['label' => 'Hors ligne', 'classes' => 'bg-[#F3F4F6] text-[#52525B] border-[#E4E4E7]',   'dot' => 'bg-[#71717A]'],
    };
@endphp

<x-erp-shell
    activeTab="establishments"
    :title="$tenant->name . ' — Espace business'"
    :breadcrumb="$tenant->name"
    :backUrl="route('business.dashboard', ['tab' => 'establishments'])"
    backLabel="Mes Établissements"
>
    <x-slot:topbarActions>
        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-medium border {{ $dockerBadge['classes'] }}">
            <span class="h-1.5 w-1.5 rounded-full {{ $dockerBadge['dot'] }}"></span>
            {{ $dockerBadge['label'] }}
        </span>
    </x-slot:topbarActions>

    {{-- En-tête fiche établissement + onglets soulignés façon Stripe --}}
    <div class="mb-6 border-b border-[#E4E4E7]">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-3">
            <div class="flex items-center gap-3">
                @if(!empty($tenant->settings['logo']))
                    <img src="{{ asset('storage/' . $tenant->settings['logo']) }}" alt="{{ $tenant->name }}" class="h-9 w-9 rounded-lg border border-[#E4E4E7] bg-white object-contain p-1">
                @else
                    <div class="h-9 w-9 rounded-lg border border-[#E4E4E7] bg-[#F4EEFF] flex items-center justify-center text-[#7122FA] font-bold text-xs">
                        {{ strtoupper(mb_substr($tenant->name, 0, 2)) }}
                    </div>
                @endif
                <div>
                    <h1 class="text-lg font-bold tracking-tight text-[#121316] leading-tight">{{ $tenant->name }}</h1>
                    <p class="text-[11px] text-[#71717A] font-mono">{{ $tenant->slug }}</p>
                </div>
            </div>
        </div>
        <nav class="flex items-center gap-1 -mb-px overflow-x-auto" aria-label="Sections établissement">
            @foreach($tabMenus as $key => $menu)
                <a href="{{ route('business.establishments.show', ['tenant' => $tenant, 'section' => $key]) }}"
                   class="relative px-3.5 py-2.5 text-xs font-medium whitespace-nowrap border-b-2 transition
                          {{ $section === $key ? 'text-[#121316] font-semibold border-[#121316]' : 'text-[#71717A] border-transparent hover:text-[#121316]' }}">
                    {{ $menu['label'] }}
                </a>
            @endforeach
        </nav>
    </div>

    @if($section === 'info')
        <div class="mb-4"><h2 class="text-base font-semibold text-[#121316]">Fiche d'identité · {{ $tenant->name }}</h2></div>
        <div class="rounded-xl border border-[#E4E4E7] bg-white p-6 mb-5">
            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-x-6 gap-y-4 text-sm">
                <div><dt class="text-[11px] font-medium text-[#71717A]">Nom</dt><dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->name }}</dd></div>
                <div><dt class="text-[11px] font-medium text-[#71717A]">Pays / Ville</dt><dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->settings['country'] ?? 'N/A' }}{{ !empty($tenant->settings['city']) ? ', ' . $tenant->settings['city'] : '' }}</dd></div>
                <div><dt class="text-[11px] font-medium text-[#71717A]">Devise</dt><dd class="mt-1 font-semibold font-mono text-[#7122FA]">{{ $tenant->currency }}</dd></div>
                <div><dt class="text-[11px] font-medium text-[#71717A]">Adresse</dt><dd class="mt-1 font-medium text-[#121316]">{{ $tenant->address ?? 'N/A' }}</dd></div>
                <div><dt class="text-[11px] font-medium text-[#71717A]">Téléphone</dt><dd class="mt-1 font-medium text-[#121316]">{{ $tenant->phone ?? 'N/A' }}</dd></div>
                <div><dt class="text-[11px] font-medium text-[#71717A]">Email</dt><dd class="mt-1 font-medium text-[#121316]">{{ $tenant->email ?? 'N/A' }}</dd></div>
            </dl>
        </div>

        <div class="rounded-xl border border-[#E4E4E7] bg-white p-6 space-y-4">
            <div>
                <dt class="text-[11px] font-medium text-[#71717A] mb-2">Modules actifs</dt>
                <div class="flex flex-wrap gap-1.5">
                    @forelse($tenant->modules ?? [] as $m)
                        <span class="text-[11px] font-medium px-2.5 py-0.5 rounded-full bg-[#F4EEFF] text-[#7122FA] border border-[#E5D4FF]">{{ ucfirst($m) }}</span>
                    @empty
                        <span class="text-xs text-[#71717A]">Aucun module optionnel.</span>
                    @endforelse
                </div>
            </div>
            @if($tenant->docker_status === 'running' && $tenant->app_port)
                <div>
                    <dt class="text-[11px] font-medium text-[#71717A] mb-1">Application</dt>
                    <a href="{{ \App\Support\PublicUrl::origin() }}:{{ $tenant->app_port }}" target="_blank" class="text-xs font-mono text-[#7122FA] hover:underline">{{ \App\Support\PublicUrl::origin() }}:{{ $tenant->app_port }}</a>
                </div>
            @endif
            @if($tenant->hasGrc())
                <div>
                    <dt class="text-[11px] font-medium text-[#71717A] mb-1">Portail GRC</dt>
                    <a href="{{ $tenant->grcUrl() }}" target="_blank" class="text-xs font-mono text-[#7122FA] hover:underline">{{ $tenant->grcUrl() }}</a>
                </div>
            @endif
        </div>

    @elseif($section === 'users')
        <div class="mb-4 flex items-center justify-between">
            <h2 class="text-base font-semibold text-[#121316]">Personnel ({{ $tenantUsers->count() }})</h2>
            <a href="{{ route('business.establishments.permissions', $tenant) }}" class="rounded-lg bg-[#121316] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#7122FA] transition">Matrice des droits</a>
        </div>
        <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-[#FAFAFA] border-b border-[#E4E4E7] text-[11px] font-semibold text-[#71717A]">
                    <tr><th class="px-5 py-2.5 text-left">Nom</th><th class="px-4 py-2.5 text-left">Email</th><th class="px-4 py-2.5 text-left">Rôles</th><th class="px-5 py-2.5 text-center">Statut</th></tr>
                </thead>
                <tbody class="divide-y divide-[#E4E4E7]">
                    @forelse($tenantUsers as $u)
                        @php $u = (object) $u; $roles = collect($u->roles ?? [])->map(fn ($r) => (array) $r)->all(); @endphp
                        <tr class="hover:bg-[#FAFAFA]">
                            <td class="px-5 py-2.5 font-semibold text-[#121316]">{{ $u->name }}</td>
                            <td class="px-4 py-2.5 text-[#52525B]">{{ $u->email }}</td>
                            <td class="px-4 py-2.5">
                                @forelse($roles as $r)
                                    <span class="px-2 py-0.5 rounded-full border border-[#E4E4E7] bg-[#F3F4F6] text-[11px] font-medium text-[#121316]">{{ $r['name'] }}</span>
                                @empty
                                    <span class="px-2 py-0.5 rounded-full border border-[#E4E4E7] bg-[#F3F4F6] text-[11px] font-medium text-[#121316]">{{ $u->role }}</span>
                                @endforelse
                            </td>
                            <td class="px-5 py-2.5 text-center font-semibold {{ $u->is_active ? 'text-emerald-600' : 'text-red-600' }}">{{ $u->is_active ? 'Actif' : 'Inactif' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-8 text-center text-[#71717A]">Aucun utilisateur.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    @elseif($section === 'finance')
        <div x-data="{
                period: 'month',
                customFrom: '{{ now()->startOfMonth()->toDateString() }}',
                customTo: '{{ now()->toDateString() }}',
                subtab: 'overview',
                loading: true,
                data: null,
                notes: [],
                periods: { today:'Aujourd\'hui', week:'Semaine', month:'Mois', year:'Année' },
                fmt(c) {
                    const v = (c || 0) / 100;
                    const dec = Math.abs((c || 0) % 100) > 0 ? 2 : 0;
                    return new Intl.NumberFormat('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: 2 }).format(v);
                },
                async load() {
                    this.loading = true;
                    try {
                        const url = new URL('{{ route('business.establishments.finance-data', $tenant) }}', window.location.origin);
                        url.searchParams.set('period', this.period);
                        if (this.period === 'custom') {
                            url.searchParams.set('from', this.customFrom);
                            url.searchParams.set('to', this.customTo);
                        }
                        const r = await fetch(url, { headers: { 'Accept':'application/json' } });
                        this.data = await r.json();
                    } catch(e) { this.data = null; }
                    this.loading = false;
                    await this.loadNotes();
                },
                async loadNotes() {
                    try {
                        const r = await fetch('{{ route('business.interpellations.index', ['tenant_id' => $tenant->id]) }}', { headers: { 'Accept':'application/json' } });
                        const j = await r.json();
                        this.notes = j.items || [];
                    } catch(e) { this.notes = []; }
                },
                interpellate(payload) {
                    window.openInterpellationModal({
                        tenant_id: {{ $tenant->id }},
                        period_label: this.data?.summary?.range_label || this.period,
                        ...payload,
                    });
                },
                line(vals, w, h) {
                    if (!vals || !vals.length) return '';
                    const max = Math.max(...vals, 1); const sx = vals.length>1 ? w/(vals.length-1) : 0;
                    return vals.map((v,i)=>`${i===0?'M':'L'} ${(i*sx).toFixed(1)} ${(h-(v/max)*h).toFixed(1)}`).join(' ');
                },
                area(vals, w, h) {
                    if (!vals || !vals.length) return '';
                    return this.line(vals,w,h) + ` L ${w} ${h} L 0 ${h} Z`;
                },
                get totals() {
                    if (!this.data || !this.data.series) return [];
                    const s = this.data.series, n = (s.labels||[]).length, out = [];
                    for (let i=0;i<n;i++) out.push((s.hotel[i]||0)+(s.restaurant[i]||0)+(s.shop[i]||0)+(s.banquet?.[i]||0));
                    return out;
                }
             }"
             @interpellation-created.window="loadNotes(); subtab = 'notes'"
             x-init="load()">

            {{-- En-tête compact + filtres --}}
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 mb-5">
                <div class="flex items-center gap-3">
                    <h2 class="text-base font-semibold text-[#121316]">{{ $tenant->name }} — Situation exacte</h2>
                    <button type="button" @click="interpellate({ title: '', category: 'general' })"
                            class="rounded-lg bg-[#121316] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#7122FA] transition">
                        + Interpeller le directeur
                    </button>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-lg border border-[#E4E4E7] bg-[#F3F4F6] p-0.5">
                        <template x-for="(label,key) in periods" :key="key">
                            <button type="button" @click="period=key; load()" class="px-2.5 py-1 text-xs font-medium rounded-md transition" :class="period===key ? 'bg-white text-[#121316] font-semibold shadow-xs' : 'text-[#52525B] hover:text-[#121316]'" x-text="label"></button>
                        </template>
                    </div>
                    <div class="flex items-center gap-1 bg-white border border-[#E4E4E7] rounded-lg px-2 py-1 text-xs">
                        <input type="date" x-model="customFrom" class="border-0 p-0 text-xs focus:ring-0">
                        <span class="text-[#71717A]">→</span>
                        <input type="date" x-model="customTo" class="border-0 p-0 text-xs focus:ring-0">
                        <button type="button" @click="period='custom'; load()" class="px-2 py-0.5 rounded bg-[#121316] hover:bg-[#7122FA] text-white font-semibold transition">OK</button>
                    </div>
                </div>
            </div>

            <div x-show="loading && !data" class="grid grid-cols-2 sm:grid-cols-6 gap-3 mb-5"><template x-for="i in 6" :key="i"><div class="h-20 rounded-xl bg-[#F3F4F6] animate-pulse"></div></template></div>

            <template x-if="data && !data.reachable">
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-6 text-center text-xs font-semibold text-amber-800">
                    Établissement hors ligne ou injoignable.
                </div>
            </template>

            <template x-if="data && data.reachable">
                <div>
                    {{-- Bandeau KPI minimaliste (filets 1px) --}}
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 border border-[#E4E4E7] rounded-xl bg-white divide-y sm:divide-y-0 sm:divide-x divide-[#E4E4E7] mb-5">
                        <div class="p-4">
                            <p class="text-[11px] font-medium text-[#71717A]">CA exact</p>
                            <p class="text-lg font-bold tabular-nums font-mono text-[#7122FA] mt-1" x-text="fmt(data.summary.revenue.total)"></p>
                            <p class="text-[11px] text-[#71717A] mt-0.5" x-text="data.summary.currency"></p>
                        </div>
                        <div class="p-4">
                            <p class="text-[11px] font-medium text-[#71717A]">Dépenses / Achats</p>
                            <p class="text-lg font-bold tabular-nums font-mono text-[#121316] mt-1" x-text="fmt(data.summary.expenses_total)"></p>
                            <p class="text-[11px] text-[#71717A] mt-0.5">Net : <span class="font-semibold text-[#121316]" x-text="fmt(data.summary.net)"></span></p>
                        </div>
                        <div class="p-4">
                            <p class="text-[11px] font-medium text-[#71717A]">
                                Trésorerie
                                <x-kpi-legend label="Trésorerie comptable" description="Somme des soldes des comptes de classe 5 (Banque, Caisse, Mobile Money)." />
                            </p>
                            <p class="text-lg font-bold tabular-nums font-mono text-emerald-700 mt-1" x-text="fmt(data.summary.treasury_total)"></p>
                            <p class="text-[11px] text-[#71717A] mt-0.5">Soldes classe 5</p>
                        </div>
                        <div class="p-4">
                            <p class="text-[11px] font-medium text-[#71717A]">
                                TO / RevPAR
                                <x-kpi-legend label="TO, ADR & RevPAR" description="TO = % nuitées vendues. ADR = prix moyen chambre vendue. RevPAR = CA hébergement / chambres vendables." />
                            </p>
                            <p class="text-lg font-bold tabular-nums text-[#121316] mt-1"><span x-text="data.summary.occupancy.period_rate ?? data.summary.occupancy.rate"></span>%</p>
                            <p class="text-[11px] text-[#71717A] mt-0.5">RevPAR : <span class="font-mono font-semibold text-[#121316]" x-text="fmt(data.summary.occupancy.revpar)"></span></p>
                        </div>
                        <div class="p-4">
                            <p class="text-[11px] font-medium text-[#71717A]">Créances / Dettes</p>
                            <p class="text-sm font-bold tabular-nums font-mono text-red-600 mt-1" x-text="fmt(data.summary.receivables_due) + ' dû'"></p>
                            <p class="text-[11px] font-mono tabular-nums text-amber-700 mt-0.5" x-text="fmt(data.summary.payables_due) + ' fourn.'"></p>
                        </div>
                        <div class="p-4">
                            <p class="text-[11px] font-medium text-[#71717A]">Écart caisse</p>
                            <p class="text-lg font-bold tabular-nums font-mono mt-1" :class="data.summary.cash.total_discrepancy < 0 ? 'text-red-600' : (data.summary.cash.total_discrepancy > 0 ? 'text-amber-600' : 'text-emerald-600')" x-text="fmt(data.summary.cash.total_discrepancy)"></p>
                            <p class="text-[11px] text-[#71717A] mt-0.5"><span x-text="data.summary.cash.sessions_with_gap"></span> caisse(s) en écart</p>
                        </div>
                    </div>

                    {{-- Sous-navigation drill-down --}}
                    <div class="flex flex-wrap gap-1 border-b border-[#E4E4E7] mb-5">
                        <button type="button" @click="subtab='overview'" class="px-3.5 py-2 text-xs font-medium border-b-2 -mb-px transition" :class="subtab==='overview' ? 'border-[#121316] text-[#121316] font-semibold' : 'border-transparent text-[#71717A] hover:text-[#121316]'">Synthèse & Graphe</button>
                        <button type="button" @click="subtab='cash'" class="px-3.5 py-2 text-xs font-medium border-b-2 -mb-px transition" :class="subtab==='cash' ? 'border-[#121316] text-[#121316] font-semibold' : 'border-transparent text-[#71717A] hover:text-[#121316]'">Caisses & Dépenses</button>
                        <button type="button" @click="subtab='debts'" class="px-3.5 py-2 text-xs font-medium border-b-2 -mb-px transition" :class="subtab==='debts' ? 'border-[#121316] text-[#121316] font-semibold' : 'border-transparent text-[#71717A] hover:text-[#121316]'">Créances & Dettes</button>
                        <button type="button" @click="subtab='control'" class="px-3.5 py-2 text-xs font-medium border-b-2 -mb-px transition" :class="subtab==='control' ? 'border-[#121316] text-[#121316] font-semibold' : 'border-transparent text-[#71717A] hover:text-[#121316]'">Anomalies & AuditLog</button>
                        <button type="button" @click="subtab='notes'" class="px-3.5 py-2 text-xs font-medium border-b-2 -mb-px transition" :class="subtab==='notes' ? 'border-[#121316] text-[#121316] font-semibold' : 'border-transparent text-[#71717A] hover:text-[#121316]'">Journal (<span x-text="notes.length"></span>)</button>
                    </div>

                    {{-- Sous-onglet 1 : Synthèse & Graphe --}}
                    <div x-show="subtab==='overview'" class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                        <div class="lg:col-span-2 rounded-xl border border-[#E4E4E7] bg-white p-5">
                            <h3 class="text-xs font-semibold text-[#121316] mb-3">Évolution CA</h3>
                            <template x-if="data.series && totals.some(v=>v>0)">
                                <div>
                                    <svg viewBox="0 0 600 170" class="w-full h-40" preserveAspectRatio="none">
                                        <defs><linearGradient id="finGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#7122FA" stop-opacity="0.16"/><stop offset="100%" stop-color="#7122FA" stop-opacity="0"/></linearGradient></defs>
                                        <path :d="area(totals,600,170)" fill="url(#finGrad)"></path>
                                        <path :d="line(totals,600,170)" fill="none" stroke="#7122FA" stroke-width="2.2"></path>
                                    </svg>
                                    <div class="flex justify-between text-[11px] text-[#71717A] mt-1"><span x-text="data.series.labels[0] ?? ''"></span><span x-text="data.series.labels[data.series.labels.length-1] ?? ''"></span></div>
                                </div>
                            </template>
                            <template x-if="!data.series || !totals.some(v=>v>0)"><div class="h-40 flex items-center justify-center text-xs text-[#71717A]">Aucun revenu.</div></template>
                        </div>
                        <div class="rounded-xl border border-[#E4E4E7] bg-white p-5 space-y-2.5 text-xs">
                            <h3 class="text-xs font-semibold text-[#121316] mb-2">Détail par pôle</h3>
                            <div class="flex justify-between"><span class="text-[#52525B]">Hébergement</span><span class="font-mono tabular-nums font-semibold text-[#121316]" x-text="fmt(data.summary.revenue.hotel)"></span></div>
                            <div class="flex justify-between"><span class="text-[#52525B]">Restaurant</span><span class="font-mono tabular-nums font-semibold text-[#121316]" x-text="fmt(data.summary.revenue.restaurant)"></span></div>
                            <div class="flex justify-between"><span class="text-[#52525B]">Boutique</span><span class="font-mono tabular-nums font-semibold text-[#121316]" x-text="fmt(data.summary.revenue.shop)"></span></div>
                            <div class="flex justify-between border-b border-[#E4E4E7] pb-2.5"><span class="text-[#52525B]">Banquets</span><span class="font-mono tabular-nums font-semibold text-[#121316]" x-text="fmt(data.summary.revenue.banquet || 0)"></span></div>
                            <div class="flex justify-between pt-1"><span class="text-[#52525B]">ADR</span><span class="font-mono tabular-nums font-semibold" x-text="fmt(data.summary.occupancy.adr)"></span></div>
                            <div class="flex justify-between"><span class="text-[#52525B]">TRevPAR</span><span class="font-mono tabular-nums font-semibold" x-text="fmt(data.summary.occupancy.trevpar)"></span></div>
                            <div class="flex justify-between"><span class="text-[#52525B]">DMS</span><span class="font-mono tabular-nums font-semibold" x-text="(data.summary.occupancy.avg_stay || 0) + ' n.'"></span></div>
                        </div>
                    </div>

                    {{-- Sous-onglet 2 : Caisses & Dépenses --}}
                    <div x-show="subtab==='cash'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                            <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">Sessions de caisse</div>
                            <table class="w-full text-xs">
                                <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]"><tr><th class="px-3 py-2 text-left">Caissier / Module</th><th class="px-3 py-2 text-right">Théorique</th><th class="px-3 py-2 text-right">Déclaré</th><th class="px-3 py-2 text-right">Écart</th><th class="px-3 py-2 text-right">Action</th></tr></thead>
                                <tbody class="divide-y divide-[#E4E4E7]">
                                    <template x-for="cs in (data.finance?.cash_sessions || [])" :key="cs.id">
                                        <tr class="hover:bg-[#FAFAFA]">
                                            <td class="px-3 py-2"><span class="font-semibold text-[#121316]" x-text="cs.user"></span> (<span class="text-[#71717A]" x-text="cs.module"></span>)</td>
                                            <td class="px-3 py-2 text-right font-mono tabular-nums" x-text="fmt(cs.theoretical)"></td>
                                            <td class="px-3 py-2 text-right font-mono tabular-nums" x-text="fmt(cs.declared)"></td>
                                            <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold" :class="cs.discrepancy < 0 ? 'text-red-600' : (cs.discrepancy > 0 ? 'text-amber-600' : 'text-emerald-600')" x-text="fmt(cs.discrepancy)"></td>
                                            <td class="px-3 py-2 text-right"><button x-show="cs.discrepancy !== 0" type="button" @click="interpellate({ director_name: cs.user, category: 'caisse', metric_label: 'Caisse ' + cs.module, captured_amount: cs.discrepancy, title: 'Écart caisse ' + cs.module })" class="px-2 py-0.5 rounded bg-[#F4EEFF] text-[#7122FA] font-semibold">Interpeller</button></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                            <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">Dépenses & Achats</div>
                            <table class="w-full text-xs">
                                <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]"><tr><th class="px-3 py-2 text-left">Source / Motif</th><th class="px-3 py-2 text-right">Montant</th><th class="px-3 py-2 text-right">Date</th></tr></thead>
                                <tbody class="divide-y divide-[#E4E4E7]">
                                    <template x-for="(ex, i) in (data.finance?.expenses?.items || [])" :key="i">
                                        <tr class="hover:bg-[#FAFAFA]">
                                            <td class="px-3 py-2"><span class="font-semibold text-[#121316]" x-text="ex.source"></span> · <span class="text-[#52525B]" x-text="ex.reason"></span></td>
                                            <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold text-amber-700" x-text="fmt(ex.amount)"></td>
                                            <td class="px-3 py-2 text-right text-[#71717A]" x-text="ex.at"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Sous-onglet 3 : Créances & Dettes --}}
                    <div x-show="subtab==='debts'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                            <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">Créances clients</div>
                            <table class="w-full text-xs">
                                <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]"><tr><th class="px-3 py-2 text-left">Facture / Client</th><th class="px-3 py-2 text-right">Dû</th><th class="px-3 py-2 text-right">Action</th></tr></thead>
                                <tbody class="divide-y divide-[#E4E4E7]">
                                    <template x-for="r in (data.finance?.receivables?.items || [])" :key="r.number">
                                        <tr class="hover:bg-[#FAFAFA]">
                                            <td class="px-3 py-2"><span class="font-semibold text-[#121316]" x-text="r.number"></span> · <span x-text="r.customer"></span> (<span x-text="r.days_open + ' j'"></span>)</td>
                                            <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold text-red-600" x-text="fmt(r.due)"></td>
                                            <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ category: 'creance', metric_label: r.number, captured_amount: r.due, title: 'Impayé ' + r.number })" class="px-2 py-0.5 rounded bg-[#F4EEFF] text-[#7122FA] font-semibold">Interpeller</button></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                            <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">Dettes fournisseurs</div>
                            <table class="w-full text-xs">
                                <thead class="bg-[#FAFAFA] text-[11px] font-semibold text-[#71717A] border-b border-[#E4E4E7]"><tr><th class="px-3 py-2 text-left">Fournisseur</th><th class="px-3 py-2 text-right">Solde dû</th><th class="px-3 py-2 text-right">Échéance</th></tr></thead>
                                <tbody class="divide-y divide-[#E4E4E7]">
                                    <template x-for="p in (data.finance?.supplier_payables?.items || [])" :key="p.number">
                                        <tr class="hover:bg-[#FAFAFA]">
                                            <td class="px-3 py-2"><span class="font-semibold text-[#121316]" x-text="p.supplier"></span> · <span x-text="p.number"></span></td>
                                            <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold text-amber-700" x-text="fmt(p.balance_due)"></td>
                                            <td class="px-3 py-2 text-right text-[#71717A]" x-text="p.due_date"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Sous-onglet 4 : Anomalies & AuditLog --}}
                    <div x-show="subtab==='control'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                            <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">Alertes & Anomalies</div>
                            <div class="divide-y divide-[#E4E4E7]">
                                <template x-for="(a, i) in data.alerts" :key="i">
                                    <div class="p-3 flex items-start justify-between gap-2 text-xs">
                                        <div>
                                            <p class="font-semibold text-[#121316]" x-text="a.title"></p>
                                            <p class="text-[11px] text-[#52525B]" x-text="a.message"></p>
                                        </div>
                                        <button type="button" @click="interpellate({ category: a.category || 'general', director_name: a.director || '', captured_amount: a.amount ?? null, title: a.title, note: a.message })" class="shrink-0 px-2 py-0.5 rounded bg-[#F4EEFF] text-[#7122FA] font-semibold">Interpeller</button>
                                    </div>
                                </template>
                                <template x-if="data.alerts.length === 0"><div class="p-6 text-center text-xs text-[#71717A]">Aucune anomalie.</div></template>
                            </div>
                        </div>
                        <div class="rounded-xl border border-[#E4E4E7] bg-white overflow-hidden">
                            <div class="px-4 py-3 border-b border-[#E4E4E7] font-semibold text-xs text-[#121316]">AuditLog récent</div>
                            <div class="divide-y divide-[#E4E4E7] max-h-80 overflow-y-auto">
                                <template x-for="(al, i) in (data.control?.audit_logs || [])" :key="i">
                                    <div class="p-3 text-xs flex justify-between gap-2">
                                        <div><span class="font-semibold text-[#121316]" x-text="al.user"></span> · <span class="text-[#52525B]" x-text="al.action"></span></div>
                                        <span class="text-[11px] text-[#71717A] shrink-0" x-text="al.at"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Sous-onglet 5 : Notes / Interpellations de cet établissement --}}
                    <div x-show="subtab==='notes'" class="rounded-xl border border-[#E4E4E7] bg-white divide-y divide-[#E4E4E7]">
                        <template x-for="n in notes" :key="n.id">
                            <div class="p-4 text-xs">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-full font-semibold text-[10px] border" :class="n.status==='open' ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'" x-text="n.status==='open' ? 'OUVERT' : 'CLÔTURÉ'"></span>
                                    <span class="font-semibold text-[#121316]" x-text="n.title"></span>
                                    <template x-if="n.captured_amount !== null"><span class="font-mono tabular-nums font-semibold text-[#121316]" x-text="fmt(n.captured_amount) + ' FCFA'"></span></template>
                                </div>
                                <p class="text-[#52525B] mt-1" x-text="n.note"></p>
                                <template x-if="n.adjustment_proposal"><p class="text-[#7122FA] mt-0.5"><span class="font-semibold">Ajustement :</span> <span x-text="n.adjustment_proposal"></span></p></template>
                            </div>
                        </template>
                        <template x-if="notes.length === 0"><div class="p-8 text-center text-xs text-[#71717A]">Aucune interpellation enregistrée pour cet établissement.</div></template>
                    </div>
                </div>
            </template>
        </div>
    @endif

    <x-slot:scripts>
        @include('admin.business.partials.interpellation-modal', ['tenants' => collect([$tenant])])
    </x-slot:scripts>
</x-erp-shell>
