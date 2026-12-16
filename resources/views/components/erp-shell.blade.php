@props([
    'activeTab' => 'dashboard',
    'title' => 'Wetchah ERP — Administration',
    'description' => null,
    'breadcrumb' => null,
    'backUrl' => null,
    'backLabel' => null,
    'maxWidth' => 'max-w-[1400px]',
])
@php
    $authUser = auth()->user();
    $isTech   = $authUser?->isTechAdmin() ?? false;
    $isOwner  = $authUser?->isOwner() ?? false;

    if ($isTech) {
        $navGroups = [
            'Supervision & Parc' => [
                'dashboard' => ['label' => 'Supervision',    'icon' => 'grid'],
                'tenants'   => ['label' => 'Etablissements', 'icon' => 'building'],
                'owners'    => ['label' => 'Proprietaires',  'icon' => 'users', 'url' => route('tech.owners.index')],
            ],
            'Plateforme' => [
                'roles'   => ['label' => 'Roles',         'icon' => 'shield'],
                'modules' => ['label' => 'Modules',       'icon' => 'layers'],
                'support' => ['label' => 'Support',       'icon' => 'life-buoy'],
            ],
            'Système & Licences' => [
                'settings' => ['label' => 'Configuration', 'icon' => 'sliders'],
                'billing'  => ['label' => 'Licences',      'icon' => 'key'],
                'imports'  => ['label' => 'Import/Export', 'icon' => 'archive'],
                'system'   => ['label' => 'Systeme',       'icon' => 'activity'],
            ],
        ];
    } else {
        $navGroups = [
            'Pilotage Groupe' => [
                'dashboard'      => ['label' => "Vue d'ensemble",     'icon' => 'grid'],
                'establishments' => ['label' => 'Mes Établissements', 'icon' => 'building'],
                'analytics'      => ['label' => 'Statistiques',       'icon' => 'chart'],
                'clients'        => ['label' => 'Clients',            'icon' => 'users'],
                'employees'      => ['label' => 'Employés',           'icon' => 'briefcase'],
            ],
            'Finance & Contrôle' => [
                'revenue' => ['label' => 'Rapport',                    'icon' => 'file'],
                'control' => ['label' => 'Contrôle & Interpellations', 'icon' => 'shield'],
            ],
        ];
    }

    $flatTabs = [];
    foreach ($navGroups as $grpItems) {
        foreach ($grpItems as $k => $v) {
            $flatTabs[$k] = $v;
        }
    }

    $currentLabel = $breadcrumb ?? ($flatTabs[$activeTab]['label'] ?? 'Administration');
    $initials = collect(explode(' ', trim($authUser?->name ?? 'WE')))
        ->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'WE';
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-favicon />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @if($description)
        <meta name="description" content="{{ $description }}">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $head ?? '' }}
</head>
<body class="min-h-screen bg-white text-[#121316] antialiased font-body">

<div
    x-data="{
        collapsed: localStorage.getItem('wetchah_sidebar_collapsed') === '1',
        mobileOpen: false,
        toggleSidebar() {
            this.collapsed = !this.collapsed;
            localStorage.setItem('wetchah_sidebar_collapsed', this.collapsed ? '1' : '0');
        }
    }"
    class="min-h-screen flex bg-white"
>
    {{-- Backdrop mobile --}}
    <div x-show="mobileOpen" x-cloak @click="mobileOpen = false"
         class="fixed inset-0 z-40 bg-[#121316]/35 backdrop-blur-[1px] lg:hidden"></div>

    {{-- Sidebar minimaliste (#FAFAFA / #E4E4E7) --}}
    <aside
        :class="[
            collapsed ? 'lg:w-[66px]' : 'lg:w-[244px]',
            mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
        ]"
        class="fixed inset-y-0 left-0 z-50 w-[244px] shrink-0 bg-[#FAFAFA] border-r border-[#E4E4E7] flex flex-col transition-all duration-150 lg:sticky lg:top-0 lg:h-screen"
        aria-label="Navigation principale"
    >
        {{-- Brand row --}}
        <div class="h-[52px] px-3 flex items-center justify-between gap-2 border-b border-[#E4E4E7]">
            <a href="{{ route($isTech ? 'tech.dashboard' : 'business.dashboard') }}"
               class="flex items-center gap-2.5 min-w-0 px-1" title="Wetchah ERP">
                {{-- Marque seule (exigée par BrandingTest sur les écrans admin) --}}
                <x-brand variant="mark" class="h-6 w-auto shrink-0" />
                <span x-show="!collapsed" class="truncate text-[13px] font-bold tracking-tight text-[#121316]">
                    Wetchah <span class="text-[#7122FA]">ERP</span>
                </span>
            </a>
            <button type="button" @click="toggleSidebar()"
                    class="hidden lg:inline-flex h-7 w-7 items-center justify-center rounded-md text-[#71717A] hover:bg-[#F3F4F6] hover:text-[#121316] transition"
                    title="Réduire / Étendre la barre latérale" aria-label="Basculer le menu">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/>
                </svg>
            </button>
            <button type="button" @click="mobileOpen = false"
                    class="lg:hidden inline-flex h-7 w-7 items-center justify-center rounded-md text-[#71717A] hover:bg-[#F3F4F6]"
                    aria-label="Fermer le menu">✕</button>
        </div>

        {{-- Badge d'espace (Business vs Tech) --}}
        <div x-show="!collapsed" class="px-3 pt-3 pb-1">
            <div class="flex items-center justify-between rounded-lg border border-[#E4E4E7] bg-white px-2.5 py-1.5">
                <span class="text-[11px] font-semibold text-[#52525B]">Espace actif</span>
                @if($isTech)
                    <span class="rounded-full bg-[#121316] px-2 py-0.5 text-[10px] font-bold tracking-wider text-white">TECH</span>
                @else
                    <span class="rounded-full bg-[#F4EEFF] border border-[#E5D4FF] px-2 py-0.5 text-[10px] font-bold tracking-wider text-[#7122FA]">BUSINESS</span>
                @endif
            </div>
        </div>

        {{-- Navigation par groupes --}}
        <nav class="flex-1 overflow-y-auto px-2.5 py-3 space-y-4" aria-label="Navigation administration">
            @foreach($navGroups as $groupLabel => $items)
                <div>
                    <p x-show="!collapsed" class="px-2.5 pb-1.5 text-[10px] font-semibold uppercase tracking-wider text-[#71717A]">
                        {{ $groupLabel }}
                    </p>
                    <div class="space-y-0.5">
                        @foreach($items as $key => $tab)
                            @php
                                $href     = $tab['url'] ?? route($isTech ? 'tech.dashboard' : 'business.dashboard', ['tab' => $key]);
                                $isActive = $activeTab === $key;
                            @endphp
                            <a href="{{ $href }}"
                               title="{{ $tab['label'] }}"
                               class="group flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-[12.5px] transition
                                      {{ $isActive
                                            ? 'bg-white text-[#121316] font-semibold ring-1 ring-[#E4E4E7] shadow-[0_1px_2px_rgba(18,19,22,0.04)]'
                                            : 'text-[#52525B] font-medium hover:bg-[#F3F4F6] hover:text-[#121316]' }}"
                               :class="collapsed ? 'justify-center px-0' : ''">
                                <span class="shrink-0 {{ $isActive ? 'text-[#7122FA]' : 'text-[#71717A] group-hover:text-[#121316]' }}">
                                    @switch($tab['icon'])
                                        @case('grid')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
                                            @break
                                        @case('building')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-4h6v4"/></svg>
                                            @break
                                        @case('chart')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M7 15l4-4 4 3 5-6"/></svg>
                                            @break
                                        @case('users')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M23 21v-2a4 4 0 0 0-3-3.87"/></svg>
                                            @break
                                        @case('briefcase')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>
                                            @break
                                        @case('file')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                                            @break
                                        @case('shield')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                            @break
                                        @case('layers')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
                                            @break
                                        @case('life-buoy')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><line x1="4.93" y1="4.93" x2="9.17" y2="9.17"/><line x1="14.83" y1="14.83" x2="19.07" y2="19.07"/><line x1="14.83" y1="9.17" x2="19.07" y2="4.93"/><line x1="4.93" y1="19.07" x2="9.17" y2="14.83"/></svg>
                                            @break
                                        @case('sliders')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>
                                            @break
                                        @case('key')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
                                            @break
                                        @case('archive')
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                            @break
                                        @default
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                                    @endswitch
                                </span>
                                <span x-show="!collapsed" class="truncate">{{ $tab['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>

        {{-- Utilisateur connecté en pied de sidebar --}}
        <div class="border-t border-[#E4E4E7] p-3 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="h-7 w-7 shrink-0 rounded-full bg-[#121316] text-white text-[11px] font-bold flex items-center justify-center">
                    {{ $initials }}
                </div>
                <div x-show="!collapsed" class="min-w-0">
                    <p class="truncate text-[12px] font-semibold text-[#121316]">{{ $authUser?->name ?? 'Compte' }}</p>
                    <p class="truncate text-[10.5px] text-[#71717A]">{{ $isTech ? 'Admin Technique' : 'Propriétaire' }}</p>
                </div>
            </div>
        </div>
    </aside>

    {{-- Colonne principale --}}
    <div class="flex-1 min-w-0 flex flex-col bg-white">
        {{-- Sticky Compact Topbar (52px) --}}
        <header class="sticky top-0 z-30 h-[52px] border-b border-[#E4E4E7] bg-white/90 backdrop-blur-md">
            <div class="mx-auto {{ $maxWidth }} h-full px-5 lg:px-8 flex items-center justify-between gap-4">
                <div class="flex items-center gap-2.5 min-w-0">
                    <button type="button" @click="mobileOpen = true"
                            class="lg:hidden inline-flex h-8 w-8 items-center justify-center rounded-md border border-[#E4E4E7] bg-white text-[#121316]"
                            aria-label="Ouvrir le menu">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
                        </svg>
                    </button>

                    <nav class="flex items-center gap-2 text-[12.5px] text-[#71717A] min-w-0" aria-label="Fil d'Ariane">
                        <a href="{{ route($isTech ? 'tech.dashboard' : 'business.dashboard') }}"
                           class="hover:text-[#121316] transition font-medium shrink-0">
                            {{ $isTech ? 'Tech Admin' : 'Business' }}
                        </a>
                        @if($backUrl && $backLabel)
                            <span aria-hidden="true">/</span>
                            <a href="{{ $backUrl }}" class="hover:text-[#121316] transition truncate">{{ $backLabel }}</a>
                        @endif
                        <span aria-hidden="true">/</span>
                        <span class="font-semibold text-[#121316] truncate">{{ $currentLabel }}</span>
                    </nav>
                </div>

                <div class="flex items-center gap-2.5 shrink-0">
                    {{ $topbarActions ?? '' }}

                    @if($isTech)
                        {{-- Cloche tickets support remontés par les établissements --}}
                        <div class="relative"
                             x-data="{
                                open: false,
                                nouveaux: 0,
                                derniers: [],
                                indisponible: false,
                                marquerCommeLu() {
                                    const maxTs = Math.max(0, ...this.derniers.map(t => t.ts || 0), Math.floor(Date.now() / 1000));
                                    localStorage.setItem('wetchah_support_tickets_last_seen', maxTs);
                                    this.nouveaux = 0;
                                },
                                async releve() {
                                    try {
                                        const r = await fetch('{{ route('tech.support.tickets') }}', { headers: { 'Accept': 'application/json' } });
                                        const d = await r.json();
                                        const tickets = d.tickets ?? [];
                                        const lastSeen = parseInt(localStorage.getItem('wetchah_support_tickets_last_seen') || '0', 10);
                                        const params = new URLSearchParams(window.location.search);
                                        const surPageTickets = (params.get('tab') === 'support' && (params.get('sub') === 'justification' || !params.get('sub')));

                                        if (surPageTickets) {
                                            const maxTs = Math.max(0, ...tickets.map(t => t.ts || 0), Math.floor(Date.now() / 1000));
                                            localStorage.setItem('wetchah_support_tickets_last_seen', maxTs);
                                            this.nouveaux = 0;
                                        } else {
                                            const unread = tickets.filter(t => t.status === 'nouveau' && (!lastSeen || (t.ts && t.ts > lastSeen)));
                                            this.nouveaux = unread.length;
                                        }
                                        this.derniers = tickets.filter(t => t.status === 'nouveau').slice(0, 6);
                                        this.indisponible = false;
                                    } catch (e) { this.indisponible = true; }
                                }
                             }"
                             x-init="releve(); setInterval(() => releve(), 120000); window.addEventListener('tickets-vus', (e) => {
                                 const maxTs = e.detail?.maxTs || Math.floor(Date.now() / 1000);
                                 localStorage.setItem('wetchah_support_tickets_last_seen', maxTs);
                                 nouveaux = 0;
                             })">

                            <button type="button" @click="open = !open" @click.outside="open = false"
                                    class="relative inline-flex h-8 w-8 items-center justify-center rounded-md border border-[#E4E4E7] bg-white text-[#52525B] transition hover:bg-[#F3F4F6] hover:text-[#121316]"
                                    :aria-expanded="open" aria-label="Tickets remontés par les établissements">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                                </svg>
                                <span x-show="nouveaux > 0" x-cloak
                                      class="absolute -top-1.5 -right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-[#7122FA] px-1 text-[9px] font-bold text-white"
                                      x-text="nouveaux > 99 ? '99+' : nouveaux"></span>
                            </button>

                            <div x-show="open" x-cloak x-transition.opacity.duration.100ms
                                 class="absolute right-0 z-40 mt-2 w-80 overflow-hidden rounded-lg border border-[#E4E4E7] bg-white text-[#121316] shadow-lg">
                                <div class="flex items-center justify-between gap-2 border-b border-[#E4E4E7] px-4 py-2.5">
                                    <span class="text-xs font-semibold text-[#121316]">Tickets à traiter</span>
                                    <div class="flex items-center gap-2">
                                        <button x-show="nouveaux > 0" x-cloak type="button" @click="marquerCommeLu()"
                                                class="text-[11px] font-semibold text-[#7122FA] hover:underline cursor-pointer">
                                            Tout marquer comme lu
                                        </button>
                                        <span class="rounded-full bg-[#F3F4F6] px-2 py-0.5 text-[10px] font-semibold text-[#52525B]" x-text="nouveaux"></span>
                                    </div>
                                </div>

                                <div class="max-h-72 overflow-y-auto">
                                    <p x-show="indisponible" x-cloak class="px-4 py-6 text-center text-[11px] text-red-600">
                                        Les tickets n'ont pas pu être relevés.
                                    </p>
                                    <p x-show="!indisponible && derniers.length === 0" x-cloak class="px-4 py-6 text-center text-[11px] text-[#71717A]">
                                        Aucun ticket en attente.
                                    </p>
                                    <template x-for="t in derniers" :key="t.slug + '-' + t.id">
                                        <a href="{{ route('tech.dashboard', ['tab' => 'support', 'sub' => 'justification']) }}"
                                           @click="marquerCommeLu()"
                                           class="flex flex-col gap-0.5 border-b border-[#F3F4F6] px-4 py-2.5 transition hover:bg-[#FAFAFA]">
                                            <span class="flex items-center justify-between gap-2">
                                                <span class="truncate text-[11.5px] font-semibold text-[#121316]" x-text="t.subject"></span>
                                                <span class="shrink-0 rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                                                      :class="t.type === 'probleme' ? 'bg-red-50 text-red-700' : 'bg-[#F4EEFF] text-[#7122FA]'"
                                                      x-text="t.type === 'probleme' ? 'Problème' : 'Idée'"></span>
                                            </span>
                                            <span class="truncate text-[10.5px] text-[#52525B]" x-text="t.author + ' · ' + t.tenant"></span>
                                            <span class="text-[10px] text-[#71717A]" x-text="t.ago"></span>
                                        </a>
                                    </template>
                                </div>

                                <a href="{{ route('tech.dashboard', ['tab' => 'support', 'sub' => 'justification']) }}"
                                   @click="marquerCommeLu()"
                                   class="block border-t border-[#E4E4E7] bg-[#FAFAFA] px-4 py-2.5 text-center text-[11px] font-semibold text-[#7122FA] transition hover:bg-[#F3F4F6]">
                                    Ouvrir le kanban des tickets →
                                </a>
                            </div>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                                class="rounded-md border border-[#E4E4E7] bg-white px-3 py-1.5 text-[12px] font-medium text-[#52525B] transition hover:bg-[#F3F4F6] hover:text-[#121316]">
                            Déconnexion
                        </button>
                    </form>
                </div>
            </div>
        </header>

        {{-- Contenu principal --}}
        <main class="mx-auto w-full {{ $maxWidth }} flex-1 px-5 py-6 lg:px-8">
            @if(session('success'))
                <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50/70 px-4 py-3 text-xs font-medium text-emerald-900 flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full bg-emerald-600 shrink-0"></span>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50/80 px-4 py-3 text-xs font-medium text-red-900 flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full bg-red-600 shrink-0"></span>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50/80 px-4 py-3 text-xs text-red-800">
                    <ul class="list-inside list-disc space-y-0.5">
                        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            @endif

            @if(session('temp_password_info'))
                <div class="mb-6 rounded-lg border border-emerald-300 bg-emerald-50/60 p-4">
                    <h3 class="text-xs font-bold text-emerald-950 uppercase tracking-wide">Mot de passe temporaire généré</h3>
                    <p class="mt-1 text-xs text-emerald-800">
                        Un nouveau mot de passe a été généré pour <strong>{{ session('temp_password_info')['name'] }}</strong> ({{ session('temp_password_info')['email'] }}).
                    </p>
                    <div class="mt-3 flex items-center gap-2">
                        <span class="text-xs font-semibold text-emerald-900">Mot de passe :</span>
                        <input type="text" readonly value="{{ session('temp_password_info')['password'] }}"
                               class="font-mono text-xs border border-emerald-300 bg-white px-3 py-1 rounded text-emerald-950 select-all font-semibold outline-none">
                    </div>
                </div>
            @endif

            {{ $slot }}
        </main>
    </div>
</div>

{{ $scripts ?? '' }}
</body>
</html>
