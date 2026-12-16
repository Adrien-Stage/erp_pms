@php
    $tabMenus = [
        'finance' => ['label' => 'Situation & Audit', 'icon' => 'chart'],
        'info'    => ['label' => 'Informations', 'icon' => 'building'],
        'users'   => ['label' => 'Utilisateurs', 'icon' => 'users'],
    ];
    $section = $section ?? request('section', 'finance');
@endphp

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-favicon />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $tenant->name }} — Espace business</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:ital,wght@0,400;0,600;0,700;1,400&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased font-body">

    <!-- Top bar -->
    <header class="sticky top-0 z-30 w-full bg-[#0f172a] border-b border-slate-800 text-white shadow-md">
        <div class="mx-auto px-5 lg:px-8 flex items-center justify-between h-14">
            <div class="flex items-center gap-4">
                <a href="{{ route(auth()->user()?->isTechAdmin() ? 'tech.dashboard' : 'business.dashboard') }}"
                   class="shrink-0" title="Wetchah ERP">
                    <x-brand variant="mark" class="h-7" />
                </a>
                <div class="h-5 w-px bg-slate-700"></div>
                <a href="{{ route('business.dashboard', ['tab' => 'establishments']) }}" class="flex items-center gap-2 text-slate-400 hover:text-white transition text-xs font-semibold">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" /></svg>
                    Mes établissements
                </a>
                <div class="h-5 w-px bg-slate-700"></div>
                <div class="flex items-center gap-3">
                    @if(!empty($tenant->settings['logo']))
                        <img src="{{ asset('storage/' . $tenant->settings['logo']) }}" alt="{{ $tenant->name }}" class="h-7 object-contain">
                    @else
                        <div class="h-7 w-7 rounded bg-indigo-600/20 flex items-center justify-center text-indigo-300 font-bold text-xs">
                            {{ strtoupper(mb_substr($tenant->name, 0, 1)) }}
                        </div>
                    @endif
                    <div>
                        <h1 class="text-sm font-bold text-white leading-none">{{ $tenant->name }}</h1>
                        <p class="text-[10px] text-slate-400 font-mono">{{ $tenant->slug }}</p>
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-3">
                @php
                    $dockerBadge = match($tenant->docker_status) {
                        'running'  => ['label' => 'En ligne', 'classes' => 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30', 'dot' => 'bg-emerald-400'],
                        'creating' => ['label' => 'Démarrage…', 'classes' => 'bg-amber-500/10 text-amber-400 border-amber-500/30', 'dot' => 'bg-amber-400 animate-pulse'],
                        'error'    => ['label' => 'Erreur', 'classes' => 'bg-red-500/10 text-red-400 border-red-500/30', 'dot' => 'bg-red-400'],
                        default    => ['label' => 'Hors ligne', 'classes' => 'bg-slate-500/10 text-slate-400 border-slate-500/30', 'dot' => 'bg-slate-400'],
                    };
                @endphp
                <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[10px] font-bold border {{ $dockerBadge['classes'] }}">
                    <span class="h-1.5 w-1.5 rounded-full {{ $dockerBadge['dot'] }}"></span>
                    {{ $dockerBadge['label'] }}
                </span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-md border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-bold text-slate-300 hover:bg-slate-700 hover:text-white transition">Déconnexion</button>
                </form>
            </div>
        </div>
    </header>

    {{-- Onglets horizontaux --}}
    <div class="sticky top-14 z-20 bg-white border-b border-slate-200 shadow-sm">
        <nav class="mx-auto px-5 lg:px-8 flex items-center gap-1">
            @foreach($tabMenus as $key => $menu)
                <a href="{{ route('business.establishments.show', ['tenant' => $tenant, 'section' => $key]) }}"
                   class="inline-flex items-center gap-2 px-4 py-3 text-xs font-bold border-b-2 -mb-px transition {{ $section === $key ? 'text-indigo-700 border-indigo-600' : 'text-slate-500 border-transparent hover:text-slate-800 hover:border-slate-300' }}">
                    {{ $menu['label'] }}
                </a>
            @endforeach
        </nav>
    </div>

    <div class="min-h-[calc(100vh-6.5rem)]">
        <main class="mx-auto px-5 lg:px-8 py-6">
            @if(session('success'))
                <div class="mb-5 rounded-lg bg-green-50 border border-green-200 p-3 text-xs font-bold text-green-800">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="mb-5 rounded-lg bg-red-50 border border-red-200 p-3 text-xs font-bold text-red-800">{{ session('error') }}</div>
            @endif

            @if($section === 'info')
                <div class="mb-4"><h2 class="text-lg font-extrabold text-slate-800">Fiche d'identité · {{ $tenant->name }}</h2></div>
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 mb-5">
                    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-x-6 gap-y-4 text-sm">
                        <div><dt class="text-[10px] font-bold text-slate-400 uppercase">Nom</dt><dd class="mt-1 font-semibold">{{ $tenant->name }}</dd></div>
                        <div><dt class="text-[10px] font-bold text-slate-400 uppercase">Pays / Ville</dt><dd class="mt-1 font-semibold">{{ $tenant->settings['country'] ?? 'N/A' }}{{ !empty($tenant->settings['city']) ? ', ' . $tenant->settings['city'] : '' }}</dd></div>
                        <div><dt class="text-[10px] font-bold text-slate-400 uppercase">Devise</dt><dd class="mt-1 font-semibold">{{ $tenant->currency }}</dd></div>
                        <div><dt class="text-[10px] font-bold text-slate-400 uppercase">Adresse</dt><dd class="mt-1 font-semibold">{{ $tenant->address ?? 'N/A' }}</dd></div>
                        <div><dt class="text-[10px] font-bold text-slate-400 uppercase">Téléphone</dt><dd class="mt-1 font-semibold">{{ $tenant->phone ?? 'N/A' }}</dd></div>
                        <div><dt class="text-[10px] font-bold text-slate-400 uppercase">Email</dt><dd class="mt-1 font-semibold">{{ $tenant->email ?? 'N/A' }}</dd></div>
                    </dl>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-4">
                    <div>
                        <dt class="text-[10px] font-bold text-slate-400 uppercase mb-2">Modules actifs</dt>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse($tenant->modules ?? [] as $m)
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-100">{{ ucfirst($m) }}</span>
                            @empty
                                <span class="text-xs text-slate-400">Aucun module optionnel.</span>
                            @endforelse
                        </div>
                    </div>
                    @if($tenant->docker_status === 'running' && $tenant->app_port)
                    <div>
                        <dt class="text-[10px] font-bold text-slate-400 uppercase mb-1">Application</dt>
                        <a href="{{ \App\Support\PublicUrl::origin() }}:{{ $tenant->app_port }}" target="_blank" class="text-xs font-mono text-indigo-600 hover:underline">{{ \App\Support\PublicUrl::origin() }}:{{ $tenant->app_port }}</a>
                    </div>
                    @endif
                    @if($tenant->hasGrc())
                    <div>
                        <dt class="text-[10px] font-bold text-slate-400 uppercase mb-1">Portail GRC</dt>
                        <a href="{{ $tenant->grcUrl() }}" target="_blank" class="text-xs font-mono text-teal-600 hover:underline">{{ $tenant->grcUrl() }}</a>
                    </div>
                    @endif
                </div>

            @elseif($section === 'users')
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-extrabold text-slate-800">Personnel ({{ $tenantUsers->count() }})</h2>
                    <a href="{{ route('business.establishments.permissions', $tenant) }}" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-indigo-700">Matrice des droits</a>
                </div>
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-[10px] uppercase text-slate-500">
                            <tr><th class="px-5 py-2.5 text-left">Nom</th><th class="px-4 py-2.5 text-left">Email</th><th class="px-4 py-2.5 text-left">Rôles</th><th class="px-5 py-2.5 text-center">Statut</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($tenantUsers as $u)
                                @php $u = (object) $u; $roles = collect($u->roles ?? [])->map(fn ($r) => (array) $r)->all(); @endphp
                                <tr>
                                    <td class="px-5 py-2.5 font-bold">{{ $u->name }}</td>
                                    <td class="px-4 py-2.5 text-slate-600">{{ $u->email }}</td>
                                    <td class="px-4 py-2.5">
                                        @forelse($roles as $r)
                                            <span class="px-2 py-0.5 rounded bg-slate-100 text-[10px] font-bold">{{ $r['name'] }}</span>
                                        @empty
                                            <span class="px-2 py-0.5 rounded bg-slate-100 text-[10px] font-bold">{{ $u->role }}</span>
                                        @endforelse
                                    </td>
                                    <td class="px-5 py-2.5 text-center font-bold {{ $u->is_active ? 'text-emerald-600' : 'text-red-500' }}">{{ $u->is_active ? 'Actif' : 'Inactif' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-5 py-8 text-center text-slate-400">Aucun utilisateur.</td></tr>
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
                            <h2 class="text-lg font-extrabold text-slate-800">{{ $tenant->name }} — Situation exacte</h2>
                            <button type="button" @click="interpellate({ title: '', category: 'general' })"
                                    class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-indigo-700">
                                + Interpeller le directeur
                            </button>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5">
                                <template x-for="(label,key) in periods" :key="key">
                                    <button type="button" @click="period=key; load()" class="px-2.5 py-1 text-xs font-semibold rounded-md transition" :class="period===key ? 'bg-indigo-600 text-white' : 'text-slate-500 hover:text-slate-800'" x-text="label"></button>
                                </template>
                            </div>
                            <div class="flex items-center gap-1 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs">
                                <input type="date" x-model="customFrom" class="border-0 p-0 text-xs focus:ring-0">
                                <span class="text-slate-400">→</span>
                                <input type="date" x-model="customTo" class="border-0 p-0 text-xs focus:ring-0">
                                <button type="button" @click="period='custom'; load()" class="px-2 py-0.5 rounded bg-slate-800 text-white font-semibold">OK</button>
                            </div>
                        </div>
                    </div>

                    <div x-show="loading && !data" class="grid grid-cols-2 sm:grid-cols-6 gap-3 mb-5"><template x-for="i in 6" :key="i"><div class="h-20 rounded-xl bg-white animate-pulse"></div></template></div>

                    <template x-if="data && !data.reachable">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-6 text-center text-xs font-bold text-amber-800">
                            Établissement hors ligne ou injoignable.
                        </div>
                    </template>

                    <template x-if="data && data.reachable">
                        <div>
                            {{-- 6 KPIs exacts --}}
                            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-5">
                                <div class="rounded-xl bg-indigo-600 text-white p-4">
                                    <p class="text-[10px] font-bold uppercase text-indigo-100">CA exact</p>
                                    <p class="text-xl font-extrabold font-mono mt-1" x-text="fmt(data.summary.revenue.total)"></p>
                                    <p class="text-[10px] text-indigo-200 mt-1" x-text="data.summary.currency"></p>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-white p-4">
                                    <p class="text-[10px] font-bold uppercase text-slate-400">Dépenses / Achats</p>
                                    <p class="text-xl font-extrabold font-mono text-amber-600 mt-1" x-text="fmt(data.summary.expenses_total)"></p>
                                    <p class="text-[10px] text-slate-400 mt-1">Net : <span class="font-bold text-slate-700" x-text="fmt(data.summary.net)"></span></p>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-white p-4">
                                    <p class="text-[10px] font-bold uppercase text-slate-400">
                                        Trésorerie
                                        <x-kpi-legend label="Trésorerie comptable" description="Somme des soldes des comptes de classe 5 (Banque, Caisse, Mobile Money)." />
                                    </p>
                                    <p class="text-xl font-extrabold font-mono text-emerald-700 mt-1" x-text="fmt(data.summary.treasury_total)"></p>
                                    <p class="text-[10px] text-slate-400 mt-1">Soldes classe 5</p>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-white p-4">
                                    <p class="text-[10px] font-bold uppercase text-slate-400">
                                        TO / RevPAR
                                        <x-kpi-legend label="TO, ADR & RevPAR" description="TO = % nuitées vendues. ADR = prix moyen chambre vendue. RevPAR = CA hébergement / chambres vendables." />
                                    </p>
                                    <p class="text-xl font-extrabold text-slate-800 mt-1"><span x-text="data.summary.occupancy.period_rate ?? data.summary.occupancy.rate"></span>%</p>
                                    <p class="text-[10px] text-slate-500 mt-1">RevPAR : <span class="font-mono font-bold" x-text="fmt(data.summary.occupancy.revpar)"></span></p>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-white p-4">
                                    <p class="text-[10px] font-bold uppercase text-slate-400">Créances / Dettes</p>
                                    <p class="text-sm font-extrabold font-mono text-red-600 mt-1" x-text="fmt(data.summary.receivables_due) + ' dû'"></p>
                                    <p class="text-[11px] font-mono text-amber-700 mt-1" x-text="fmt(data.summary.payables_due) + ' fourn.'"></p>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-white p-4">
                                    <p class="text-[10px] font-bold uppercase text-slate-400">Écart caisse</p>
                                    <p class="text-xl font-extrabold font-mono mt-1" :class="data.summary.cash.total_discrepancy < 0 ? 'text-red-600' : (data.summary.cash.total_discrepancy > 0 ? 'text-amber-600' : 'text-emerald-600')" x-text="fmt(data.summary.cash.total_discrepancy)"></p>
                                    <p class="text-[10px] text-slate-400 mt-1"><span x-text="data.summary.cash.sessions_with_gap"></span> caisse(s) en écart</p>
                                </div>
                            </div>

                            {{-- Sous-navigation drill-down --}}
                            <div class="flex flex-wrap gap-1.5 mb-4">
                                <button type="button" @click="subtab='overview'" class="px-3 py-1.5 rounded-lg text-xs font-bold" :class="subtab==='overview' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600'">Synthèse & Graphe</button>
                                <button type="button" @click="subtab='cash'" class="px-3 py-1.5 rounded-lg text-xs font-bold" :class="subtab==='cash' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600'">Caisses & Dépenses</button>
                                <button type="button" @click="subtab='debts'" class="px-3 py-1.5 rounded-lg text-xs font-bold" :class="subtab==='debts' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600'">Créances & Dettes</button>
                                <button type="button" @click="subtab='control'" class="px-3 py-1.5 rounded-lg text-xs font-bold" :class="subtab==='control' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600'">Anomalies & AuditLog</button>
                                <button type="button" @click="subtab='notes'" class="px-3 py-1.5 rounded-lg text-xs font-bold" :class="subtab==='notes' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600'">Journal (<span x-text="notes.length"></span>)</button>
                            </div>

                            {{-- Sous-onglet 1 : Synthèse & Graphe --}}
                            <div x-show="subtab==='overview'" class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                                <div class="lg:col-span-2 rounded-xl border border-slate-200 bg-white p-5">
                                    <h3 class="text-xs font-bold uppercase text-slate-500 mb-3">Évolution CA</h3>
                                    <template x-if="data.series && totals.some(v=>v>0)">
                                        <div>
                                            <svg viewBox="0 0 600 170" class="w-full h-40" preserveAspectRatio="none">
                                                <defs><linearGradient id="finGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#6366f1" stop-opacity="0.22"/><stop offset="100%" stop-color="#6366f1" stop-opacity="0"/></linearGradient></defs>
                                                <path :d="area(totals,600,170)" fill="url(#finGrad)"></path>
                                                <path :d="line(totals,600,170)" fill="none" stroke="#6366f1" stroke-width="2.5"></path>
                                            </svg>
                                            <div class="flex justify-between text-[10px] text-slate-400 mt-1"><span x-text="data.series.labels[0] ?? ''"></span><span x-text="data.series.labels[data.series.labels.length-1] ?? ''"></span></div>
                                        </div>
                                    </template>
                                    <template x-if="!data.series || !totals.some(v=>v>0)"><div class="h-40 flex items-center justify-center text-xs text-slate-400">Aucun revenu.</div></template>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-2 text-xs">
                                    <h3 class="text-xs font-bold uppercase text-slate-500 mb-2">Détail par pôle</h3>
                                    <div class="flex justify-between"><span>Hébergement</span><span class="font-mono font-bold" x-text="fmt(data.summary.revenue.hotel)"></span></div>
                                    <div class="flex justify-between"><span>Restaurant</span><span class="font-mono font-bold" x-text="fmt(data.summary.revenue.restaurant)"></span></div>
                                    <div class="flex justify-between"><span>Boutique</span><span class="font-mono font-bold" x-text="fmt(data.summary.revenue.shop)"></span></div>
                                    <div class="flex justify-between border-b pb-2"><span>Banquets</span><span class="font-mono font-bold" x-text="fmt(data.summary.revenue.banquet || 0)"></span></div>
                                    <div class="flex justify-between pt-1"><span>ADR</span><span class="font-mono font-bold" x-text="fmt(data.summary.occupancy.adr)"></span></div>
                                    <div class="flex justify-between"><span>TRevPAR</span><span class="font-mono font-bold" x-text="fmt(data.summary.occupancy.trevpar)"></span></div>
                                    <div class="flex justify-between"><span>DMS</span><span class="font-mono font-bold" x-text="(data.summary.occupancy.avg_stay || 0) + ' n.'"></span></div>
                                </div>
                            </div>

                            {{-- Sous-onglet 2 : Caisses & Dépenses --}}
                            <div x-show="subtab==='cash'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                                    <div class="px-4 py-3 border-b font-bold text-xs">Sessions de caisse</div>
                                    <table class="w-full text-xs">
                                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500"><tr><th class="px-3 py-2 text-left">Caissier / Module</th><th class="px-3 py-2 text-right">Théorique</th><th class="px-3 py-2 text-right">Déclaré</th><th class="px-3 py-2 text-right">Écart</th><th class="px-3 py-2 text-right">Action</th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <template x-for="cs in (data.finance?.cash_sessions || [])" :key="cs.id">
                                                <tr>
                                                    <td class="px-3 py-2"><span class="font-bold" x-text="cs.user"></span> (<span x-text="cs.module"></span>)</td>
                                                    <td class="px-3 py-2 text-right font-mono" x-text="fmt(cs.theoretical)"></td>
                                                    <td class="px-3 py-2 text-right font-mono" x-text="fmt(cs.declared)"></td>
                                                    <td class="px-3 py-2 text-right font-mono font-bold" :class="cs.discrepancy < 0 ? 'text-red-600' : (cs.discrepancy > 0 ? 'text-amber-600' : 'text-emerald-600')" x-text="fmt(cs.discrepancy)"></td>
                                                    <td class="px-3 py-2 text-right"><button x-show="cs.discrepancy !== 0" type="button" @click="interpellate({ director_name: cs.user, category: 'caisse', metric_label: 'Caisse ' + cs.module, captured_amount: cs.discrepancy, title: 'Écart caisse ' + cs.module })" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold">Interpeller</button></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                                    <div class="px-4 py-3 border-b font-bold text-xs">Dépenses & Achats</div>
                                    <table class="w-full text-xs">
                                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500"><tr><th class="px-3 py-2 text-left">Source / Motif</th><th class="px-3 py-2 text-right">Montant</th><th class="px-3 py-2 text-right">Date</th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <template x-for="(ex, i) in (data.finance?.expenses?.items || [])" :key="i">
                                                <tr>
                                                    <td class="px-3 py-2"><span class="font-bold text-slate-700" x-text="ex.source"></span> · <span x-text="ex.reason"></span></td>
                                                    <td class="px-3 py-2 text-right font-mono font-bold text-amber-700" x-text="fmt(ex.amount)"></td>
                                                    <td class="px-3 py-2 text-right text-slate-400" x-text="ex.at"></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            {{-- Sous-onglet 3 : Créances & Dettes --}}
                            <div x-show="subtab==='debts'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                                    <div class="px-4 py-3 border-b font-bold text-xs">Créances clients</div>
                                    <table class="w-full text-xs">
                                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500"><tr><th class="px-3 py-2 text-left">Facture / Client</th><th class="px-3 py-2 text-right">Dû</th><th class="px-3 py-2 text-right">Action</th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <template x-for="r in (data.finance?.receivables?.items || [])" :key="r.number">
                                                <tr>
                                                    <td class="px-3 py-2"><span class="font-bold" x-text="r.number"></span> · <span x-text="r.customer"></span> (<span x-text="r.days_open + ' j'"></span>)</td>
                                                    <td class="px-3 py-2 text-right font-mono font-bold text-red-600" x-text="fmt(r.due)"></td>
                                                    <td class="px-3 py-2 text-right"><button type="button" @click="interpellate({ category: 'creance', metric_label: r.number, captured_amount: r.due, title: 'Impayé ' + r.number })" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold">Interpeller</button></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                                    <div class="px-4 py-3 border-b font-bold text-xs">Dettes fournisseurs</div>
                                    <table class="w-full text-xs">
                                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500"><tr><th class="px-3 py-2 text-left">Fournisseur</th><th class="px-3 py-2 text-right">Solde dû</th><th class="px-3 py-2 text-right">Échéance</th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <template x-for="p in (data.finance?.supplier_payables?.items || [])" :key="p.number">
                                                <tr>
                                                    <td class="px-3 py-2"><span class="font-bold" x-text="p.supplier"></span> · <span x-text="p.number"></span></td>
                                                    <td class="px-3 py-2 text-right font-mono font-bold text-amber-700" x-text="fmt(p.balance_due)"></td>
                                                    <td class="px-3 py-2 text-right text-slate-500" x-text="p.due_date"></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            {{-- Sous-onglet 4 : Anomalies & AuditLog --}}
                            <div x-show="subtab==='control'" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                                    <div class="px-4 py-3 border-b font-bold text-xs">Alertes & Anomalies</div>
                                    <div class="divide-y divide-slate-100">
                                        <template x-for="(a, i) in data.alerts" :key="i">
                                            <div class="p-3 flex items-start justify-between gap-2 text-xs">
                                                <div>
                                                    <p class="font-bold text-slate-800" x-text="a.title"></p>
                                                    <p class="text-[11px] text-slate-500" x-text="a.message"></p>
                                                </div>
                                                <button type="button" @click="interpellate({ category: a.category || 'general', director_name: a.director || '', captured_amount: a.amount ?? null, title: a.title, note: a.message })" class="shrink-0 px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold">Interpeller</button>
                                            </div>
                                        </template>
                                        <template x-if="data.alerts.length === 0"><div class="p-6 text-center text-xs text-slate-400">Aucune anomalie.</div></template>
                                    </div>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                                    <div class="px-4 py-3 border-b font-bold text-xs">AuditLog récent</div>
                                    <div class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                                        <template x-for="(al, i) in (data.control?.audit_logs || [])" :key="i">
                                            <div class="p-3 text-xs flex justify-between gap-2">
                                                <div><span class="font-bold" x-text="al.user"></span> · <span x-text="al.action"></span></div>
                                                <span class="text-[10px] text-slate-400 shrink-0" x-text="al.at"></span>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            {{-- Sous-onglet 5 : Notes / Interpellations de cet établissement --}}
                            <div x-show="subtab==='notes'" class="rounded-xl border border-slate-200 bg-white divide-y divide-slate-100">
                                <template x-for="n in notes" :key="n.id">
                                    <div class="p-4 text-xs">
                                        <div class="flex items-center gap-2">
                                            <span class="px-2 py-0.5 rounded font-bold text-[10px]" :class="n.status==='open' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700'" x-text="n.status==='open' ? 'OUVERT' : 'CLÔTURÉ'"></span>
                                            <span class="font-bold text-slate-900" x-text="n.title"></span>
                                            <template x-if="n.captured_amount !== null"><span class="font-mono font-bold text-slate-700" x-text="fmt(n.captured_amount) + ' FCFA'"></span></template>
                                        </div>
                                        <p class="text-slate-700 mt-1" x-text="n.note"></p>
                                        <template x-if="n.adjustment_proposal"><p class="text-indigo-700 mt-0.5"><span class="font-bold">Ajustement :</span> <span x-text="n.adjustment_proposal"></span></p></template>
                                    </div>
                                </template>
                                <template x-if="notes.length === 0"><div class="p-8 text-center text-xs text-slate-400">Aucune interpellation enregistrée pour cet établissement.</div></template>
                            </div>
                        </div>
                    </template>
                </div>
            @endif
        </main>
    </div>

    @include('admin.business.partials.interpellation-modal', ['tenants' => collect([$tenant])])
</body>
</html>
