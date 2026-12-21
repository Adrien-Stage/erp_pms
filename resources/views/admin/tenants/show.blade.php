@php
    $sidebarMenus = [
        'overview' => ['label' => 'Vue d\'ensemble', 'icon' => 'chart'],
        'info' => ['label' => 'Informations', 'icon' => 'building'],
        'departments' => ['label' => 'Départements', 'icon' => 'briefcase'],
        'users' => ['label' => 'Utilisateurs', 'icon' => 'users'],
        'theme' => ['label' => 'Thème & Couleurs', 'icon' => 'palette'],
        'modules' => ['label' => 'Modules & Services', 'icon' => 'puzzle'],
        'permissions' => ['label' => 'Droits & rôles', 'icon' => 'shield'],
    ];
    // Onglet visible uniquement si le module "website" est actif — sinon rien
    // à configurer (aucun container "web" provisionné pour cet établissement).
    if (in_array('website', $tenant->modules ?? [])) {
        $sidebarMenus['site-content'] = ['label' => 'Contenu du site', 'icon' => 'globe'];
    }
    // Ce que les employés ont effacé : l'administrateur TECH seul le voit.
    $sidebarMenus['corbeille'] = ['label' => 'Corbeille', 'icon' => 'trash'];
    $sidebarMenus['settings'] = ['label' => 'Paramètres', 'icon' => 'cog'];
    $section = request('section', 'overview');
@endphp

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <x-favicon />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $tenant->name }} — Administration</title>
    <meta name="description" content="Espace de gestion de l'établissement {{ $tenant->name }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:ital,wght@0,400;0,600;0,700;1,400&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
    /**
     * Ajoute ou actualise sur place une ligne du journal SSE.
     * Pour les battements de progression (ex: téléchargement de l'image Docker),
     * la ligne existante est mise à jour sur place pour éviter d'empiler des dizaines de lignes.
     */
    function appendOrUpdateStreamLine(container, data) {
        if (!container) return null;

        const isProgress = Boolean(
            data.progress === true ||
            data.step === 'image_progress' ||
            (data.step && data.step.includes('progress')) ||
            (data.message && data.message.startsWith('⏳ Téléchargement en cours'))
        );

        // Recherche d'une ligne de progression active dans ce conteneur
        let activeProgressLine = container.querySelector('[data-progress-line="true"]');

        if (isProgress && activeProgressLine) {
            const timeSpan = activeProgressLine.querySelector('.log-time');
            const msgSpan = activeProgressLine.querySelector('.log-msg');
            if (timeSpan) {
                timeSpan.textContent = `[${data.time}]`;
            }
            if (msgSpan) {
                msgSpan.textContent = data.message;
                const levelClass = {
                    'success': 'text-emerald-400 font-semibold',
                    'error':   'text-red-400 font-semibold',
                    'warning': 'text-amber-400',
                    'info':    'text-slate-300',
                }[data.level] || 'text-slate-300';
                msgSpan.className = 'log-msg ' + levelClass;
            }
            container.scrollTop = container.scrollHeight;
            return activeProgressLine;
        }

        // Si on passe d'une progression à une étape normale, figer la ligne de progression
        if (!isProgress && activeProgressLine) {
            activeProgressLine.removeAttribute('data-progress-line');
        }

        const line = document.createElement('div');
        line.className = 'flex gap-2.5 items-start py-0.5 border-b border-slate-900/10';
        if (isProgress) {
            line.setAttribute('data-progress-line', 'true');
        }

        const timeSpan = document.createElement('span');
        timeSpan.className = 'log-time text-[#52525B] shrink-0 font-semibold select-none';
        timeSpan.textContent = `[${data.time}]`;

        const msgSpan = document.createElement('span');
        const levelClass = {
            'success': 'text-emerald-400 font-semibold',
            'error':   'text-red-400 font-semibold',
            'warning': 'text-amber-400',
            'info':    'text-slate-300',
        }[data.level] || 'text-slate-300';
        msgSpan.className = 'log-msg ' + levelClass;
        msgSpan.textContent = data.message;

        line.appendChild(timeSpan);
        line.appendChild(msgSpan);
        container.appendChild(line);
        container.scrollTop = container.scrollHeight;

        return line;
    }
    </script>
</head>
<body class="min-h-screen bg-white text-[#121316] antialiased font-body">

    <!-- Top Navigation Bar (Minimaliste) -->
    <header class="sticky top-0 z-30 w-full bg-white/90 backdrop-blur-md border-b border-[#E4E4E7] text-[#121316]">
        <div class="mx-auto px-5 lg:px-8 flex items-center justify-between h-[52px]">
            <div class="flex items-center gap-4">
                <a href="{{ route(auth()->user()?->isTechAdmin() ? 'tech.dashboard' : 'business.dashboard') }}"
                   class="shrink-0" title="Wetchah ERP">
                    <x-brand variant="mark" class="h-7" />
                </a>
                <div class="h-4 w-px bg-[#E4E4E7]"></div>
                <a href="{{ route('tech.dashboard', ['tab' => 'tenants']) }}" class="flex items-center gap-2 text-[#52525B] hover:text-[#121316] transition text-xs font-medium">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                    </svg>
                    Établissements
                </a>
                <div class="h-4 w-px bg-[#E4E4E7]"></div>
                <div class="flex items-center gap-3">
                    @if(!empty($tenant->settings['logo']))
                        <img src="{{ asset('storage/' . $tenant->settings['logo']) }}" alt="{{ $tenant->name }}" class="h-7 object-contain">
                    @else
                        <div class="h-7 w-7 rounded bg-[#121316]/20 flex items-center justify-center">
                            <svg class="h-4 w-4 text-[#A142FF]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0012 9.75c-2.551 0-5.053.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75z" />
                            </svg>
                        </div>
                    @endif
                    <div>
                        <h1 class="text-sm font-semibold text-[#121316] leading-none">{{ $tenant->name }}</h1>
                        <p class="text-[10px] text-[#71717A] font-mono">{{ $tenant->slug }}</p>
                    </div>
                </div>
            </div>
            
            <div class="flex items-center gap-3">
                @php
                    $dockerBadge = match($tenant->docker_status) {
                        'running'  => ['label' => 'Conteneurs actifs',  'classes' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-400'],
                        'creating' => ['label' => 'Provisioning…',      'classes' => 'bg-amber-50 text-amber-700 border-amber-200',       'dot' => 'bg-amber-400 animate-pulse'],
                        'error'    => ['label' => 'Erreur conteneurs',  'classes' => 'bg-red-50 text-red-700 border-red-200',             'dot' => 'bg-red-400'],
                        default    => ['label' => 'Conteneurs arrêtés', 'classes' => 'bg-[#F3F4F6] text-[#52525B] border-[#E4E4E7]',       'dot' => 'bg-slate-400'],
                    };
                @endphp
                <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[10px] font-bold border {{ $dockerBadge['classes'] }}">
                    <span class="h-1.5 w-1.5 rounded-full {{ $dockerBadge['dot'] }}"></span>
                    {{ $dockerBadge['label'] }}
                </span>
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold border {{ $tenant->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-red-50 text-red-700 border-red-200' }}">
                    {{ $tenant->is_active ? 'Actif' : 'Inactif' }}
                </span>

                {{-- Liens d'accès directs --}}
                @if($tenant->hasGrc())
                    <a href="{{ $tenant->grcUrl() }}" target="_blank"
                       class="inline-flex items-center gap-1.5 rounded-md bg-teal-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-teal-500 transition border border-teal-400/30"
                       title="Ouvrir la plateforme Wetchah_GRC (Contrôle de Gestion & Audit)">
                        <svg class="h-3.5 w-3.5 text-teal-200" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                        </svg>
                        <span>Ouvrir GRC</span>
                        <svg class="h-3 w-3 text-teal-200 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                        </svg>
                    </a>
                @endif
                @if($tenant->appUrl())
                    <a href="{{ $tenant->appUrl() }}" target="_blank"
                       class="inline-flex items-center gap-1.5 rounded-md bg-[#121316] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#7122FA] transition border border-indigo-400/30"
                       title="Ouvrir l'application PMS de l'établissement">
                        <span>Ouvrir App</span>
                        <svg class="h-3 w-3 text-indigo-200 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                        </svg>
                    </a>
                @endif

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-md border border-slate-700 bg-white px-3 py-1.5 text-xs font-medium text-[#52525B] border-[#E4E4E7] hover:bg-[#F3F4F6] hover:text-[#121316] transition">
                        Déconnexion
                    </button>
                </form>
            </div>
        </div>
    </header>

    <div class="flex min-h-[calc(100vh-3.5rem)]">
        <!-- ======= SIDEBAR ======= -->
        <aside class="fixed top-[52px] left-0 bottom-0 w-60 overflow-y-auto bg-[#FAFAFA] border-r border-[#E4E4E7]">
            <nav class="p-4 space-y-1">
                @foreach($sidebarMenus as $key => $menu)
                    <a 
                        {{-- La matrice des droits a son propre écran : elle interroge
                             l'établissement, ce qu'on ne fait pas à chaque onglet. --}}
                        href="{{ match ($key) {
                            'permissions' => route('tech.establishments.permissions', ['tenant' => $tenant]),
                            'corbeille'   => route('tech.establishments.corbeille', ['tenant' => $tenant]),
                            default       => route('tech.establishments.show', ['tenant' => $tenant, 'section' => $key]),
                        } }}"
                        class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-xs font-semibold transition {{ $section === $key ? 'bg-[#F4EEFF] text-[#7122FA] border border-[#E5D4FF]' : 'text-[#52525B] hover:bg-[#FAFAFA] hover:text-[#121316] border border-transparent' }}"
                    >
                        @if($menu['icon'] === 'chart')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                            </svg>
                        @elseif($menu['icon'] === 'building')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0012 9.75c-2.551 0-5.053.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75z" />
                            </svg>
                        @elseif($menu['icon'] === 'briefcase')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 00.75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 00-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0112 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 01-.673-.38m0 0A2.18 2.18 0 013 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 013.413-.387m7.5 0V5.25A2.25 2.25 0 0013.5 3h-3a2.25 2.25 0 00-2.25 2.25v.894m7.5 0a48.667 48.667 0 00-7.5 0M12 12.75h.008v.008H12v-.008z" />
                            </svg>
                        @elseif($menu['icon'] === 'shield')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                            </svg>
                        @elseif($menu['icon'] === 'users')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                            </svg>
                        @elseif($menu['icon'] === 'palette')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.098 19.902a3.75 3.75 0 005.304 0l6.401-6.402M6.75 21A3.75 3.75 0 013 17.25V4.125C3 3.504 3.504 3 4.125 3h5.25c.621 0 1.125.504 1.125 1.125v4.072M6.75 21a3.75 3.75 0 003.75-3.75V8.197M6.75 21h13.125c.621 0 1.125-.504 1.125-1.125v-5.25c0-.621-.504-1.125-1.125-1.125h-4.072M10.5 8.197l2.88-2.88c.438-.439 1.15-.439 1.59 0l3.712 3.713c.44.44.44 1.152 0 1.59l-2.879 2.88M6.75 17.25h.008v.008H6.75v-.008z" />
                            </svg>
                        @elseif($menu['icon'] === 'puzzle')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.25 6.087c0-.355.186-.676.401-.959.221-.29.349-.634.349-1.003 0-1.036-1.007-1.875-2.25-1.875s-2.25.84-2.25 1.875c0 .369.128.713.349 1.003.215.283.401.604.401.959v0a.64.64 0 01-.657.643 48.421 48.421 0 01-4.163-.3c.186 1.613.66 3.129 1.41 4.483l.278.483a.798.798 0 00.984.332 48.027 48.027 0 005.15-.87.634.634 0 00.387-.88c-.55-1.15-.894-2.418-1.012-3.77a.637.637 0 01.594-.673h.055c.353 0 .673.186.959.401.29.221.634.349 1.003.349 1.035 0 1.875-1.007 1.875-2.25s-.84-2.25-1.875-2.25c-.37 0-.713.128-1.003.349-.286.215-.606.401-.96.401v0a.64.64 0 01-.643-.657 48.421 48.421 0 01.3-4.163c-1.613.186-3.129.66-4.483 1.41l-.483.278a.798.798 0 00-.332.984c.38.807.686 1.658.914 2.545" />
                            </svg>
                        @elseif($menu['icon'] === 'cog')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 010 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 010-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        @elseif($menu['icon'] === 'trash')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                            </svg>
                        @elseif($menu['icon'] === 'globe')
                            <svg class="h-4 w-4 shrink-0 {{ $section === $key ? 'text-[#7122FA]' : 'text-[#71717A]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9 9 0 100-18 9 9 0 000 18z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.6 9h16.8M3.6 15h16.8M11.5 3a17 17 0 000 18M12.5 3a17 17 0 010 18" />
                            </svg>
                        @endif
                        {{ $menu['label'] }}
                    </a>
                @endforeach
            </nav>

            <!-- Accès Directs aux Portails -->
            <div class="border-t border-[#E4E4E7] p-4 mt-2">
                <p class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider mb-2">Accès Directs</p>
                <div class="space-y-1.5">
                    @if($tenant->appUrl())
                        <a href="{{ $tenant->appUrl() }}" target="_blank"
                           class="flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs font-semibold text-[#7122FA] bg-[#F4EEFF]/70 hover:bg-[#F4EEFF]/70 border border-[#E5D4FF] transition">
                            <span class="flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full {{ $tenant->docker_status === 'running' ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                                <span>Application PMS</span>
                            </span>
                            <span class="font-mono text-[10px] text-[#7122FA]">:{{ $tenant->app_port }} ↗</span>
                        </a>
                    @endif

                    @if($tenant->hasGrc())
                        <a href="{{ $tenant->grcUrl() }}" target="_blank"
                           class="flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs font-semibold text-teal-700 bg-teal-50/70 hover:bg-teal-100/70 border border-teal-200/80 transition"
                           title="Ouvrir la plateforme de Contrôle de Gestion & GRC (Wetchah_GRC)">
                            <span class="flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full {{ $tenant->docker_grc_container ? 'bg-teal-500' : 'bg-slate-300' }}"></span>
                                <span>Wetchah_GRC</span>
                            </span>
                            <span class="font-mono text-[10px] text-teal-600">:{{ $tenant->resolvedGrcPort() }} ↗</span>
                        </a>
                    @endif

                    @if($tenant->websiteUrl())
                        <a href="{{ $tenant->websiteUrl() }}" target="_blank"
                           class="flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-700 bg-rose-50/70 hover:bg-rose-100/70 border border-rose-100 transition">
                            <span class="flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full {{ $tenant->docker_web_container ? 'bg-rose-500' : 'bg-slate-300' }}"></span>
                                <span>Site Web</span>
                            </span>
                            <span class="font-mono text-[10px] text-rose-500">↗</span>
                        </a>
                    @endif
                </div>
            </div>

            <!-- Sidebar Footer -->
            <div class="border-t border-[#E4E4E7] p-4 mt-4">
                <div class="rounded-lg bg-[#FAFAFA] border border-[#E4E4E7] p-3">
                    <p class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider mb-2">Statistiques</p>
                    <div class="space-y-1.5 text-xs text-[#52525B]">
                        <div class="flex justify-between">
                            <span>Utilisateurs</span>
                            <span class="font-bold text-[#121316]">{{ $tenant->users_count }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span>Chambres</span>
                            <span class="font-bold text-[#121316]">{{ $tenant->rooms_count ?? '—' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span>Réservations</span>
                            <span class="font-bold text-[#121316]">{{ $tenant->bookings_count ?? '—' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </aside>

        <!-- ======= MAIN CONTENT ======= -->
        <main class="flex-1 ml-60 p-8">
            <!-- Flash Messages -->
            @if(session('success'))
                <div class="mb-6 rounded-lg bg-green-50 border border-green-200 p-4 text-xs font-bold text-green-800 flex items-center gap-2">
                    <svg class="h-4 w-4 text-green-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if(session('warning'))
                <div class="mb-6 rounded-lg bg-amber-50 border border-amber-200 p-4 text-xs font-bold text-amber-900 flex items-center gap-2" role="alert">
                    <svg class="h-4 w-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" /></svg>
                    <span>{{ session('warning') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="mb-6 rounded-lg bg-red-50 border border-red-200 p-4">
                    <ul class="list-disc list-inside text-xs text-red-700 space-y-0.5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- ==================== ÉCHEC DE PROVISIONING : RELANCE ==================== --}}
            @if($tenant->docker_status === 'error' && !session('start_provisioning'))
                <div class="mb-6 rounded-lg bg-red-50 border border-red-200 p-4 flex items-center justify-between gap-4">
                    <div class="flex items-center gap-2 text-xs font-bold text-red-800">
                        <svg class="h-4 w-4 text-red-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                        <span>Le provisioning Docker a échoué pour cet établissement.</span>
                    </div>
                    <form action="{{ route('tech.establishments.provision', $tenant) }}" method="POST">
                        @csrf
                        <button type="submit" class="shrink-0 rounded-lg bg-red-600 px-4 py-2 text-xs font-bold text-white hover:bg-red-700 transition cursor-pointer">
                            Relancer le provisioning
                        </button>
                    </form>
                </div>
            @endif

            {{-- ==================== LOGS DE PROVISIONING (SSE) ==================== --}}
            @if(session('start_provisioning') || $tenant->docker_status === 'creating')
                <div class="mb-8 bg-[#121316] rounded-xl border border-slate-800 shadow-2xl overflow-hidden" id="provisioning-log-widget">
                    <div class="bg-slate-950 px-6 py-4 flex items-center justify-between border-b border-slate-850">
                        <div class="flex items-center gap-3">
                            <span class="flex h-2.5 w-2.5 relative">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#A142FF] opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-[#7122FA]"></span>
                            </span>
                            <div>
                                <h3 class="text-xs font-bold text-white uppercase tracking-wider">Provisioning Docker en cours…</h3>
                                <p class="text-[10px] text-[#71717A]">Configuration de l'instance et exécution des migrations en direct</p>
                            </div>
                        </div>
                        <span class="text-[10px] font-mono text-[#A142FF] bg-indigo-950/50 border border-indigo-900/30 rounded px-2 py-0.5" id="provisioning-status">EN COURS</span>
                    </div>
                    <div class="p-6">
                        <div id="log-output" class="font-mono text-xs text-slate-300 space-y-1.5 bg-slate-950/70 rounded-lg p-5 border border-slate-850 overflow-y-auto h-72 scrollbar-thin scrollbar-thumb-slate-800" style="word-break: break-word; overflow-wrap: break-word;">
                            <div class="text-[#52525B] italic">[Connexion au flux de logs...]</div>
                        </div>
                        <div class="mt-4 flex items-center justify-between text-[10px] text-[#71717A]">
                            <span>Veuillez ne pas fermer cette page pendant l'opération.</span>
                            <div class="flex items-center gap-3">
                                <button type="button" onclick="copyLogText('log-output', this)"
                                        class="rounded border border-slate-700 bg-[#121316] px-2.5 py-1 text-[10px] font-bold text-slate-300 hover:bg-slate-700 hover:text-white transition cursor-pointer">
                                    Copier les logs
                                </button>
                                <span class="font-mono" id="log-time-elapsed">Durée : 0s</span>
                            </div>
                        </div>
                    </div>
                </div>

                <script>
                document.addEventListener('DOMContentLoaded', function () {
                    const logOutput = document.getElementById('log-output');
                    const statusBadge = document.getElementById('provisioning-status');
                    const timeElapsedSpan = document.getElementById('log-time-elapsed');
                    const streamUrl = '{{ route("tech.establishments.provision.stream", $tenant) }}';
                    
                    let secondsElapsed = 0;
                    const timer = setInterval(() => {
                        secondsElapsed++;
                        timeElapsedSpan.textContent = `Durée : ${secondsElapsed}s`;
                    }, 1000);

                    // Clear placeholder log
                    logOutput.innerHTML = '';

                    const evtSource = new EventSource(streamUrl);

                    evtSource.onmessage = function (event) {
                        try {
                            const data = JSON.parse(event.data);
                            appendOrUpdateStreamLine(logOutput, data);

                            if (data.step === 'done' || data.step === 'finished') {
                                clearInterval(timer);
                                statusBadge.textContent = 'TERMINÉ';
                                statusBadge.className = 'text-[10px] font-mono text-emerald-400 bg-emerald-950/50 border border-emerald-900/30 rounded px-2 py-0.5';
                                evtSource.close();
                                setTimeout(() => location.reload(), 2000);
                            }
                            
                            if (data.level === 'error' || data.step === 'error') {
                                clearInterval(timer);
                                statusBadge.textContent = 'ÉCHEC';
                                statusBadge.className = 'text-[10px] font-mono text-red-400 bg-red-950/50 border border-red-900/30 rounded px-2 py-0.5';
                                evtSource.close();
                            }
                        } catch (e) {
                            console.error("Error parsing event stream payload:", e);
                        }
                    };

                    evtSource.onerror = function () {
                        clearInterval(timer);
                        evtSource.close();
                    };
                });
                </script>
            @endif

            {{-- ==================== VUE D'ENSEMBLE ==================== --}}
            @if($section === 'overview')
                <div class="mb-6">
                    <h2 class="text-xl font-extrabold text-[#121316] tracking-tight">Vue d'ensemble</h2>
                    <p class="text-xs text-[#52525B] mt-1">Tableau de bord de l'établissement {{ $tenant->name }}</p>
                </div>

                <!-- KPI Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
                    <div class="bg-white rounded-xl border border-[#E4E4E7] p-5">
                        <div class="flex items-center gap-3">
                            <div class="rounded-lg bg-[#F4EEFF] p-2.5">
                                <svg class="h-5 w-5 text-[#7122FA]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                                </svg>
                            </div>
                            <div>
                                <p class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Utilisateurs</p>
                                <p class="text-2xl font-extrabold text-[#121316]">{{ $tenant->users_count }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white rounded-xl border border-[#E4E4E7] p-5">
                        <div class="flex items-center gap-3">
                            <div class="rounded-lg bg-emerald-100 p-2.5">
                                <svg class="h-5 w-5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 0h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z" />
                                </svg>
                            </div>
                            <div>
                                <p class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Chambres</p>
                                <p class="text-2xl font-extrabold text-[#121316]">{{ $tenant->rooms_count ?? '—' }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white rounded-xl border border-[#E4E4E7] p-5">
                        <div class="flex items-center gap-3">
                            <div class="rounded-lg bg-amber-100 p-2.5">
                                <svg class="h-5 w-5 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                                </svg>
                            </div>
                            <div>
                                <p class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Réservations</p>
                                <p class="text-2xl font-extrabold text-[#121316]">{{ $tenant->bookings_count ?? '—' }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white rounded-xl border border-[#E4E4E7] p-5">
                        <div class="flex items-center gap-3">
                            <div class="rounded-lg bg-violet-100 p-2.5">
                                <svg class="h-5 w-5 text-violet-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                                </svg>
                            </div>
                            <div>
                                <p class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Devise</p>
                                <p class="text-2xl font-extrabold text-[#121316]">{{ $tenant->currency }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Portails & Accès Opérationnels -->
                <div class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden mb-6">
                    <div class="px-6 py-4 border-b border-[#E4E4E7] flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <svg class="h-4 w-4 text-[#52525B]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                            </svg>
                            <h3 class="text-sm font-bold text-[#121316]">Accès directs aux services de l'établissement</h3>
                        </div>
                        <span class="text-[10px] text-[#71717A]">Liens directs d'exploitation</span>
                    </div>
                    <div class="p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        <!-- Application PMS -->
                        <div class="rounded-xl border border-[#E4E4E7] p-4 bg-[#FAFAFA]/50 flex flex-col justify-between gap-3">
                            <div>
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-[#121316]">Application PMS</span>
                                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[9px] font-bold {{ $tenant->docker_status === 'running' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-[#52525B]' }}">
                                        {{ $tenant->docker_status === 'running' ? 'En ligne' : 'Arrêté' }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-[#52525B] mt-1">Hébergement, réservations, caisse et restauration.</p>
                            </div>
                            @if($tenant->appUrl())
                                <a href="{{ $tenant->appUrl() }}" target="_blank"
                                   class="inline-flex items-center justify-center gap-1.5 w-full rounded-lg bg-[#121316] px-3 py-2 text-xs font-bold text-white hover:bg-[#7122FA] transition">
                                    <span>Ouvrir l'application</span>
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
                                </a>
                            @endif
                        </div>

                        <!-- Contrôle de Gestion & GRC -->
                        <div class="rounded-xl border p-4 flex flex-col justify-between gap-3 {{ $tenant->hasGrc() ? 'border-teal-200 bg-teal-50/30' : 'border-[#E4E4E7] bg-[#FAFAFA]/20 opacity-60' }}">
                            <div>
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-xs font-bold text-[#121316]">Wetchah_GRC</span>
                                        <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-teal-100 text-teal-800 uppercase">Module 4</span>
                                    </div>
                                    @if($tenant->hasGrc())
                                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[9px] font-bold bg-emerald-100 text-emerald-700">
                                            Actif (:{{ $tenant->resolvedGrcPort() }})
                                        </span>
                                    @else
                                        <span class="text-[9px] text-[#71717A] font-semibold">Non activé</span>
                                    @endif
                                </div>
                                <p class="text-[11px] text-[#52525B] mt-1">Gouvernance, risques 5x5, conformité, audits et contrôle de gestion.</p>
                            </div>
                            @if($tenant->hasGrc())
                                <a href="{{ $tenant->grcUrl() }}" target="_blank"
                                   class="inline-flex items-center justify-center gap-1.5 w-full rounded-lg bg-teal-600 px-3 py-2 text-xs font-bold text-white hover:bg-teal-700 transition">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                                    </svg>
                                    <span>Ouvrir Wetchah_GRC</span>
                                    <svg class="h-3.5 w-3.5 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
                                </a>
                            @else
                                <a href="{{ route('tech.establishments.show', ['tenant' => $tenant, 'section' => 'modules']) }}"
                                   class="inline-flex items-center justify-center gap-1 w-full rounded-lg border border-[#D4D4D8] bg-white px-3 py-2 text-xs font-semibold text-[#52525B] hover:bg-[#FAFAFA] transition">
                                    <span>Activer le module GRC →</span>
                                </a>
                            @endif
                        </div>

                        <!-- Site Vitrine (Public) -->
                        @php
                            $isWebActive = in_array('website', $tenant->modules ?? [], true);
                        @endphp
                        <div class="rounded-xl border p-4 flex flex-col justify-between gap-3 {{ $isWebActive ? 'border-rose-200 bg-rose-50/30' : 'border-[#E4E4E7] bg-[#FAFAFA]/20 opacity-60' }}">
                            <div>
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-xs font-bold text-[#121316]">Site Web Vitrine</span>
                                        <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-rose-100 text-rose-800 uppercase">Module 3</span>
                                    </div>
                                    @if($isWebActive)
                                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[9px] font-bold bg-emerald-100 text-emerald-700">
                                            Actif
                                        </span>
                                    @else
                                        <span class="text-[9px] text-[#71717A] font-semibold">Non activé</span>
                                    @endif
                                </div>
                                <p class="text-[11px] text-[#52525B] mt-1">Site vitrine public, catalogue et réservations en ligne.</p>
                            </div>
                            @if($isWebActive && $tenant->websiteUrl())
                                <a href="{{ $tenant->websiteUrl() }}" target="_blank"
                                   class="inline-flex items-center justify-center gap-1.5 w-full rounded-lg bg-rose-600 px-3 py-2 text-xs font-bold text-white hover:bg-rose-700 transition">
                                    <span>Ouvrir le Site Web</span>
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
                                </a>
                            @else
                                <a href="{{ route('tech.establishments.show', ['tenant' => $tenant, 'section' => 'modules']) }}"
                                   class="inline-flex items-center justify-center gap-1 w-full rounded-lg border border-[#D4D4D8] bg-white px-3 py-2 text-xs font-semibold text-[#52525B] hover:bg-[#FAFAFA] transition">
                                    <span>Activer le module Web →</span>
                                </a>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Info Summary -->
                <div class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden">
                    <div class="px-6 py-4 border-b border-[#E4E4E7]">
                        <h3 class="text-sm font-bold text-[#121316]">Informations générales</h3>
                    </div>
                    <div class="p-6">
                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-4 text-sm">
                            <div>
                                <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Nom</dt>
                                <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->name }}</dd>
                            </div>
                            <div>
                                <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Slug</dt>
                                <dd class="mt-1 font-mono text-[#52525B]">{{ $tenant->slug }}</dd>
                            </div>
                            <div>
                                <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Pays</dt>
                                <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->settings['country'] ?? 'N/A' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Adresse</dt>
                                <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->address ?? 'N/A' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Téléphone</dt>
                                <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->phone ?? 'N/A' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Email</dt>
                                <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->email ?? 'N/A' }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <!-- Propriétaire (owner / compte business) -->
                <div class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden mt-6">
                    <div class="px-6 py-4 border-b border-[#E4E4E7] flex items-center gap-2">
                        <svg class="h-4 w-4 text-[#71717A]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                        </svg>
                        <h3 class="text-sm font-bold text-[#121316]">Propriétaire (compte business)</h3>
                    </div>
                    @if($tenant->owner)
                        <div class="p-6">
                            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-4 text-sm">
                                <div>
                                    <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Nom</dt>
                                    <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->owner->name }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Entreprise</dt>
                                    <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->owner->company_name ?? 'N/A' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Email</dt>
                                    <dd class="mt-1 font-semibold text-[#121316]">
                                        @if($tenant->owner->email)
                                            <a href="mailto:{{ $tenant->owner->email }}" class="text-[#7122FA] hover:text-indigo-800 hover:underline">{{ $tenant->owner->email }}</a>
                                        @else N/A @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Téléphone</dt>
                                    <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->owner->phone ?? 'N/A' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Nationalité</dt>
                                    <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->owner->nationality ?? 'N/A' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Statut du compte</dt>
                                    <dd class="mt-1">
                                        <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[10px] font-bold border {{ $tenant->owner->is_active ? 'bg-green-50 text-green-700 border-green-200' : 'bg-red-50 text-red-700 border-red-200' }}">
                                            <span class="h-1.5 w-1.5 rounded-full {{ $tenant->owner->is_active ? 'bg-green-500' : 'bg-red-500' }}"></span>
                                            {{ $tenant->owner->is_active ? 'Actif' : 'Inactif' }}
                                        </span>
                                    </dd>
                                </div>
                                @if($tenant->owner->last_login_at)
                                    <div>
                                        <dt class="text-[10px] font-bold text-[#71717A] uppercase tracking-wider">Dernière connexion</dt>
                                        <dd class="mt-1 font-semibold text-[#121316]">{{ $tenant->owner->last_login_at->format('d/m/Y à H:i') }}</dd>
                                    </div>
                                @endif
                            </dl>
                        </div>
                    @else
                        <div class="p-6 text-sm text-[#71717A] italic">Aucun propriétaire rattaché à cet établissement.</div>
                    @endif
                </div>

            {{-- ==================== INFORMATIONS ==================== --}}
            @elseif($section === 'info')
                <div class="mb-6">
                    <h2 class="text-xl font-extrabold text-[#121316] tracking-tight">Informations de l'Établissement</h2>
                    <p class="text-xs text-[#52525B] mt-1">Modifier le nom, l'adresse et les coordonnées</p>
                </div>

                <form action="{{ route('tech.establishments.update', $tenant) }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden">
                    @csrf
                    <div class="p-6 space-y-5">
                        <!-- Logo -->
                        <div x-data="{ logoPreview: '{{ !empty($tenant->settings['logo']) ? asset('storage/' . $tenant->settings['logo']) : '' }}' }">
                            <label class="block text-[10px] font-bold tracking-wider text-[#71717A] uppercase mb-2">Logo</label>
                            <div class="flex items-center gap-5">
                                <div class="h-16 w-24 bg-slate-950 border border-slate-700 rounded-lg flex items-center justify-center overflow-hidden">
                                    <template x-if="logoPreview"><img :src="logoPreview" class="h-14 object-contain"></template>
                                    <template x-if="!logoPreview">
                                        <svg class="h-6 w-6 text-[#52525B]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" /></svg>
                                    </template>
                                </div>
                                <input type="file" name="logo" accept="image/*" @change="logoPreview = URL.createObjectURL($event.target.files[0])" class="text-xs text-[#52525B] file:mr-3 file:rounded-lg file:border-0 file:bg-[#F4EEFF] file:px-3 file:py-2 file:text-xs file:font-semibold file:text-[#7122FA]">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Nom <span class="text-red-400">*</span></label>
                                <input type="text" name="name" value="{{ old('name', $tenant->name) }}" required class="mt-1.5 block w-full rounded-lg border border-[#E4E4E7] bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/20">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Slug <span class="text-red-400">*</span></label>
                                <input type="text" name="slug" value="{{ old('slug', $tenant->slug) }}" required class="mt-1.5 block w-full rounded-lg border border-[#E4E4E7] bg-white px-3.5 py-2.5 text-sm text-slate-700 font-mono outline-none focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/20">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Pays</label>
                                <input type="text" name="country" value="{{ old('country', $tenant->settings['country'] ?? 'Cameroun') }}" class="mt-1.5 block w-full rounded-lg border border-[#E4E4E7] bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/20">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Devise <span class="text-red-400">*</span></label>
                                <input type="text" name="currency" value="{{ old('currency', $tenant->currency) }}" required maxlength="3" class="mt-1.5 block w-full rounded-lg border border-[#E4E4E7] bg-white px-3.5 py-2.5 text-sm text-slate-700 font-mono uppercase outline-none focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/20">
                            </div>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Adresse</label>
                            <input type="text" name="address" value="{{ old('address', $tenant->address) }}" class="mt-1.5 block w-full rounded-lg border border-[#E4E4E7] bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/20">
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Téléphone</label>
                                <input type="text" name="phone" value="{{ old('phone', $tenant->phone) }}" class="mt-1.5 block w-full rounded-lg border border-[#E4E4E7] bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/20">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Email</label>
                                <input type="email" name="email" value="{{ old('email', $tenant->email) }}" class="mt-1.5 block w-full rounded-lg border border-[#E4E4E7] bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/20">
                            </div>
                        </div>
                    </div>
                    <div class="bg-[#FAFAFA] px-6 py-4 border-t border-[#E4E4E7] flex justify-end">
                        <button type="submit" class="rounded-lg bg-[#121316] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7122FA] transition">
                            Enregistrer les modifications
                        </button>
                    </div>
                </form>

            {{-- ==================== DÉPARTEMENTS ==================== --}}
            @elseif($section === 'departments')
                @include('admin.tenants.partials.departments-section', [
                    'tenant'            => $tenant,
                    'tenantDepartments' => $tenantDepartments ?? collect(),
                    'tenantUsers'       => $tenantUsers ?? collect(),
                ])

            {{-- ==================== UTILISATEURS ==================== --}}
            @elseif($section === 'users')
                <div class="mb-6 flex flex-wrap items-baseline justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-extrabold text-[#121316] tracking-tight">Utilisateurs</h2>
                        <p class="text-xs text-[#52525B] mt-1">{{ $tenantUsers->count() }} utilisateur(s) rattaché(s) à {{ $tenant->name }}</p>
                    </div>
                    <a href="{{ route('tech.establishments.permissions', ['tenant' => $tenant, 'onglet' => 'administrateurs']) }}"
                       class="inline-flex items-center gap-2 rounded-lg bg-[#121316] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#121316] transition">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                        </svg>
                        Comptes administrateurs
                    </a>
                </div>

                {{-- La console ne crée plus de comptes dans la base de
                     l'établissement : l'administrateur — son service
                     informatique — les crée dans l'application. --}}
                <div class="mb-5 rounded-lg border border-[#E5D4FF] bg-[#F4EEFF] px-4 py-3 text-xs leading-relaxed text-indigo-900">
                    <p class="font-semibold">Les comptes du personnel se gèrent dans l'application de l'établissement.</p>
                    <p class="mt-1">
                        Son administrateur — le service informatique de l'hôtel — crée, modifie et désactive les comptes,
                        managers compris. La console crée les comptes administrateurs (Droits &amp; rôles) et donne
                        l'accès au portail GRC d'un contrôleur de gestion, depuis sa fiche.
                    </p>
                </div>

                <div x-data="{ selectedDept: 'all' }" class="space-y-4">
                    {{-- Barre de filtre par département --}}
                    @if(isset($tenantDepartments) && $tenantDepartments->isNotEmpty())
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[10px] font-bold tracking-wider text-[#71717A] uppercase mr-1">Filtrer par département :</span>
                            <button type="button" @click="selectedDept = 'all'"
                                    :class="selectedDept === 'all' ? 'bg-[#121316] text-white ring-1 ring-indigo-600' : 'bg-white text-[#52525B] border border-[#E4E4E7] hover:bg-[#FAFAFA]'"
                                    class="rounded-full px-3 py-1 text-xs font-semibold transition cursor-pointer">
                                Tous ({{ $tenantUsers->count() }})
                            </button>
                            @foreach($tenantDepartments as $dept)
                                @php
                                    $countInDept = $tenantUsers->where('department_id', $dept->id)->count();
                                @endphp
                                <button type="button" @click="selectedDept = '{{ $dept->id }}'"
                                        :class="selectedDept === '{{ $dept->id }}' ? 'bg-[#121316] text-white ring-1 ring-indigo-600' : 'bg-white text-[#52525B] border border-[#E4E4E7] hover:bg-[#FAFAFA]'"
                                        class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold transition cursor-pointer">
                                    <i data-lucide="{{ $dept->icon ?? 'briefcase' }}" class="h-3.5 w-3.5"></i>
                                    <span>{{ $dept->name }}</span>
                                    <span class="text-[10px] opacity-75">({{ $countInDept }})</span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <div class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#FAFAFA] border-b border-[#E4E4E7]">
                                <tr>
                                    <th class="px-5 py-3 text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Nom</th>
                                    <th class="px-5 py-3 text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Email</th>
                                    <th class="px-5 py-3 text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Département</th>
                                    <th class="px-5 py-3 text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Accès</th>
                                    <th class="px-5 py-3 text-[10px] font-bold tracking-wider text-[#71717A] uppercase">Statut</th>
                                    <th class="px-5 py-3"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E4E4E7]">
                                @forelse($tenantUsers as $user)
                                    <tr class="hover:bg-[#FAFAFA] transition" x-show="selectedDept === 'all' || selectedDept === '{{ $user->department_id ?? '' }}'">
                                        <td class="px-5 py-3">
                                            <a href="{{ route('tech.establishments.users.show', ['tenant' => $tenant, 'user' => $user->id]) }}"
                                               class="font-semibold text-[#121316] hover:text-[#7122FA] hover:underline">
                                                {{ $user->name }}
                                            </a>
                                        </td>
                                        <td class="px-5 py-3 text-[#52525B] font-mono">{{ $user->email }}</td>
                                        <td class="px-5 py-3">
                                            @if(!empty($user->department_name))
                                                <span class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-[11px] font-semibold bg-[#FAFAFA] border border-[#E4E4E7] text-slate-700">
                                                    <i data-lucide="{{ $user->department_icon ?? 'briefcase' }}" class="h-3.5 w-3.5 text-[#7122FA]"></i>
                                                    <span>{{ $user->department_name }}</span>
                                                    <span class="text-[9px] font-mono px-1 py-0.2 bg-slate-200/70 text-[#52525B] rounded">{{ $user->department_code ?? '' }}</span>
                                                </span>
                                            @else
                                                <span class="text-[#71717A] text-xs italic">Non affecté</span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3">
                                            <div class="flex flex-wrap gap-1">
                                                {{-- Les affectations font foi ; la colonne héritée
                                                     ne compte que pour un compte qui n'en a pas. --}}
                                                @if(empty($user->roles) && $user->role)
                                                    <span class="inline-flex items-center rounded-full bg-[#F4EEFF] border border-[#E5D4FF] px-2 py-0.5 text-[10px] font-bold text-[#7122FA]">
                                                        {{ $user->role }}
                                                    </span>
                                                @endif
                                                @foreach($user->roles ?? [] as $r)
                                                    <span class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-medium
                                                        {{ $r['level'] === 'read' ? 'border-[#E4E4E7] bg-[#FAFAFA] text-[#52525B]' : 'border-emerald-200 bg-emerald-50 text-emerald-700' }}"
                                                        title="{{ $r['module'] }} — {{ $r['level'] === 'read' ? 'lecture seule' : 'lecture/écriture' }}">
                                                        {{ $r['name'] }}
                                                        <span class="opacity-60">{{ $r['level'] === 'read' ? 'L' : 'L/É' }}</span>
                                                    </span>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td class="px-5 py-3">
                                            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold {{ $user->is_active ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200' }}">
                                                <span class="h-1.5 w-1.5 rounded-full {{ $user->is_active ? 'bg-green-500' : 'bg-red-500' }}"></span>
                                                {{ $user->is_active ? 'Actif' : 'Inactif' }}
                                            </span>
                                        </td>
                                        <td class="px-5 py-3 text-right">
                                            <a href="{{ route('tech.establishments.users.show', ['tenant' => $tenant, 'user' => $user->id]) }}"
                                               class="text-xs font-semibold text-[#7122FA] hover:text-indigo-800 hover:underline">Fiche &rarr;</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-5 py-8 text-center text-sm text-[#71717A]">
                                            Aucun utilisateur rattaché à cet établissement.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>


            {{-- ==================== THÈME ==================== --}}
            @elseif($section === 'theme')
                <div class="mb-6">
                    <h2 class="text-xl font-extrabold text-[#121316] tracking-tight">Thème & Couleurs</h2>
                    <p class="text-xs text-[#52525B] mt-1">Personnalisez l'apparence de l'interface de {{ $tenant->name }}</p>
                </div>

                <form action="{{ route('tech.establishments.update', $tenant) }}" method="POST" class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden" x-data="{
                    p: '{{ $tenant->settings['theme']['primary'] ?? '#391F0E' }}',
                    s: '{{ $tenant->settings['theme']['secondary'] ?? '#CCAB87' }}',
                    a: '{{ $tenant->settings['theme']['accent'] ?? '#EED4A3' }}',
                    d: '{{ $tenant->settings['theme']['dark'] ?? '#0F0201' }}',
                    sd: '{{ $tenant->settings['theme']['surface_dark'] ?? '#2C1810' }}',
                    tl: '{{ $tenant->settings['theme']['text_on_light'] ?? '#391F0E' }}',
                    td: '{{ $tenant->settings['theme']['text_on_dark'] ?? '#CCAB87' }}'
                }">
                    @csrf
                    <!-- Hidden fields to keep existing data -->
                    <input type="hidden" name="name" value="{{ $tenant->name }}">
                    <input type="hidden" name="slug" value="{{ $tenant->slug }}">
                    <input type="hidden" name="currency" value="{{ $tenant->currency }}">

                    <div class="p-6 space-y-6">
                        <!-- Live Preview -->
                        <div class="rounded-xl border border-[#E4E4E7] overflow-hidden">
                            <div class="px-4 py-3 text-[10px] font-bold tracking-wider text-[#71717A] uppercase bg-[#FAFAFA] border-b border-[#E4E4E7]">Aperçu en temps réel</div>
                            <div class="p-4 flex items-center gap-4">
                                <div class="rounded-lg overflow-hidden border border-[#E4E4E7] w-52 shrink-0">
                                    <div class="h-12 flex items-center justify-center" :style="'background-color:' + p">
                                        <span class="text-[10px] font-bold tracking-widest uppercase" :style="'color:' + td">{{ $tenant->name }}</span>
                                    </div>
                                    <div class="h-7 flex items-center justify-center" :style="'background-color:' + s">
                                        <span class="text-[9px] font-semibold" :style="'color:' + tl">Navigation</span>
                                    </div>
                                    <div class="h-12 bg-white flex items-center justify-center">
                                        <span class="text-[9px] text-[#71717A]">Contenu principal</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Color Pickers -->
                        <div class="grid grid-cols-2 gap-5">
                            <div>
                                <label class="block text-[10px] text-[#71717A] mb-1.5 font-semibold">Couleur Primaire</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="p" class="h-8 w-8 rounded-lg cursor-pointer border border-[#E4E4E7] shrink-0">
                                    <input type="text" name="theme[primary]" x-model="p" class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-3 py-2 text-xs text-slate-700 font-mono outline-none focus:border-[#7122FA] uppercase">
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] text-[#71717A] mb-1.5 font-semibold">Couleur Secondaire</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="s" class="h-8 w-8 rounded-lg cursor-pointer border border-[#E4E4E7] shrink-0">
                                    <input type="text" name="theme[secondary]" x-model="s" class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-3 py-2 text-xs text-slate-700 font-mono outline-none focus:border-[#7122FA] uppercase">
                                </div>
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-4">
                            <div>
                                <label class="block text-[10px] text-[#71717A] mb-1.5 font-semibold">Accent</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="a" class="h-7 w-7 rounded cursor-pointer border border-[#E4E4E7] shrink-0">
                                    <input type="text" name="theme[accent]" x-model="a" class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-2 py-1.5 text-[11px] text-slate-700 font-mono outline-none uppercase">
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] text-[#71717A] mb-1.5 font-semibold">Fond Sombre</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="d" class="h-7 w-7 rounded cursor-pointer border border-[#E4E4E7] shrink-0">
                                    <input type="text" name="theme[dark]" x-model="d" class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-2 py-1.5 text-[11px] text-slate-700 font-mono outline-none uppercase">
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] text-[#71717A] mb-1.5 font-semibold">Surface Sombre</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="sd" class="h-7 w-7 rounded cursor-pointer border border-[#E4E4E7] shrink-0">
                                    <input type="text" name="theme[surface_dark]" x-model="sd" class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-2 py-1.5 text-[11px] text-slate-700 font-mono outline-none uppercase">
                                </div>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-5">
                            <div>
                                <label class="block text-[10px] text-[#71717A] mb-1.5 font-semibold">Texte sur Fond Clair</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="tl" class="h-8 w-8 rounded-lg cursor-pointer border border-[#E4E4E7] shrink-0">
                                    <input type="text" name="theme[text_on_light]" x-model="tl" class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-3 py-2 text-xs text-slate-700 font-mono outline-none uppercase">
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] text-[#71717A] mb-1.5 font-semibold">Texte sur Fond Sombre</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="td" class="h-8 w-8 rounded-lg cursor-pointer border border-[#E4E4E7] shrink-0">
                                    <input type="text" name="theme[text_on_dark]" x-model="td" class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-3 py-2 text-xs text-slate-700 font-mono outline-none uppercase">
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-[#FAFAFA] px-6 py-4 border-t border-[#E4E4E7] flex justify-end">
                        <button type="submit" class="rounded-lg bg-[#121316] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7122FA] transition">
                            Enregistrer le thème
                        </button>
                    </div>
                </form>

            {{-- ==================== MODULES ==================== --}}
            {{-- ==================== SERVICES & MODULES ==================== --}}
            @elseif($section === 'modules')
                @php
                    $moduleDefs = [
                        'analytics'    => [
                            'label' => 'Analytics & Tour de Contrôle',
                            'desc' => 'Tableaux de bord consolidés, KPIs de performance et statistiques de rentabilité.',
                            'icon' => 'chart-column',
                            'dept' => 'Direction Générale',
                            'service' => 'Application PMS',
                            'service_badge' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]',
                        ],
                        'ledger'       => [
                            'label' => 'Comptabilité avancée (SYSCOHADA)',
                            'desc' => 'Grand livre SYSCOHADA : plan de comptes, journaux, balance, clôture, lettrage, factures tiers. La comptabilité de caisse reste active sans ce module.',
                            'icon' => 'book-open',
                            'dept' => 'Comptabilité & Finance',
                            'service' => 'Application PMS',
                            'service_badge' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]',
                        ],
                        'restaurant'   => [
                            'label' => 'Restauration (F&B)',
                            'desc' => 'Gestion de salle, commandes, cuisine, facturation restaurant, portail QR et garde-manger.',
                            'icon' => 'utensils',
                            'dept' => 'Restauration (F&B)',
                            'service' => 'Application PMS',
                            'service_badge' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]',
                        ],
                        'housekeeping' => [
                            'label' => 'Housekeeping & Entretien',
                            'desc' => 'Planification du nettoyage des chambres, fiches techniques et suivi des étages.',
                            'icon' => 'brush-cleaning',
                            'dept' => 'Hébergement / Housekeeping',
                            'service' => 'Application PMS',
                            'service_badge' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]',
                        ],
                        'technique'    => [
                            'label' => 'Technique & Maintenance',
                            'desc' => 'Demandes d\'intervention de tout l\'hôtel (plomberie, CFO, CFA, froid, climatisation…), affectation aux techniciens, pièces du dépôt technique.',
                            'icon' => 'wrench',
                            'dept' => 'Technique / Maintenance',
                            'service' => 'Application PMS',
                            'service_badge' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]',
                        ],
                        'shop'         => [
                            'label' => 'Boutique & Point de Vente',
                            'desc' => 'Catalogue articles, encaissement au comptoir, caisse boutique et stocks dédiés.',
                            'icon' => 'store',
                            'dept' => 'Boutique & Commerce',
                            'service' => 'Application PMS',
                            'service_badge' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]',
                        ],
                        'grc'          => [
                            'label' => 'Plateforme Contrôle de Gestion & GRC',
                            'desc' => 'Gouvernance, Risques & Conformité (Wetchah_GRC) — provisionne un 4ᵉ conteneur dédié. Nécessite l\'API d\'intégration.',
                            'icon' => 'shield-check',
                            'dept' => 'Qualité & Contrôle de Gestion',
                            'service' => 'Plateforme GRC',
                            'service_badge' => 'bg-teal-50 text-teal-700 border-teal-200',
                        ],
                        'website'      => [
                            'label' => 'Site Web Vitrine & Réservation',
                            'desc' => 'Portail public responsive (chambres, menus, réservations en ligne, CMS) — provisionne un 3ᵉ conteneur dédié. Nécessite l\'API.',
                            'icon' => 'globe',
                            'dept' => 'Réception / Front Office',
                            'service' => 'Site Web',
                            'service_badge' => 'bg-rose-50 text-rose-700 border-rose-200',
                        ],
                        'api'          => [
                            'label' => 'API d\'intégration & Passerelles',
                            'desc' => 'Expose des endpoints sécurisés alimentant le Site Web, le portail GRC et les intégrations tierces.',
                            'icon' => 'plug',
                            'dept' => 'Informatique & IT',
                            'service' => 'Application PMS',
                            'service_badge' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]',
                        ],
                        'discussions'  => [
                            'label' => 'Discussions & Messagerie',
                            'desc' => 'Canaux de communication instantanée et échanges sécurisés entre employés.',
                            'icon' => 'message-circle',
                            'dept' => 'Transversal / Inter-départements',
                            'service' => 'Application PMS',
                            'service_badge' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]',
                        ],
                    ];
                    $tenantModules = $tenant->modules ?? [];
                    $legacyAllEnabled = empty(array_intersect(array_keys($moduleDefs), $tenantModules));
                @endphp

                <div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-extrabold text-[#121316] tracking-tight">Services & Modules Métier</h2>
                        <p class="text-xs text-[#52525B] mt-1">
                            Cartographie des services d'infrastructure déployés et des modules métier activés pour {{ $tenant->name }}.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-[#F4EEFF] border border-[#E5D4FF] text-[#7122FA]">
                            <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            <span>3 Services &bull; 9 Départements</span>
                        </span>
                    </div>
                </div>

                {{-- ==================== BLOC 1 : SERVICES D'INFRASTRUCTURE DÉPLOYÉS ==================== --}}
                <div class="mb-8">
                    <div class="mb-3 flex items-center gap-2">
                        <span class="text-[11px] font-bold text-[#71717A] uppercase tracking-wider">1. Services d'infrastructure déployés</span>
                        <span class="text-[10px] text-[#71717A] font-normal">(Conteneurs applicatifs autonomes hébergeant les modules métier)</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        {{-- Service 1 : Application PMS (Cœur) --}}
                        <div class="rounded-xl border border-[#E4E4E7] bg-white p-5 relative overflow-hidden flex flex-col justify-between">
                            <div class="absolute top-0 right-0 w-24 h-24 bg-[#7122FA]/5 rounded-full blur-2xl pointer-events-none"></div>
                            <div>
                                <div class="flex items-start justify-between gap-3 mb-3">
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#F4EEFF] border border-[#E5D4FF] text-[#7122FA]">
                                        <i data-lucide="server" class="h-5 w-5"></i>
                                    </div>
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $tenant->docker_status === 'running' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-[#F3F4F6] text-[#52525B] border border-[#E4E4E7]' }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $tenant->docker_status === 'running' ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        {{ $tenant->docker_status === 'running' ? 'Actif' : 'Inactif' }}
                                    </span>
                                </div>
                                <h3 class="text-sm font-bold text-[#121316]">Application PMS</h3>
                                <p class="text-[10px] text-[#7122FA] font-semibold mb-2">Service Cœur d'Exploitation</p>
                                <p class="text-xs text-[#52525B] leading-relaxed mb-4">
                                    Moteur opérationnel de l'établissement : hébergement, réservations, caisses, comptabilité et modules métier.
                                </p>
                            </div>
                            <div class="pt-3 border-t border-[#E4E4E7] flex items-center justify-between">
                                <div class="font-mono text-[10px] text-[#71717A]">
                                    Port <span class="font-bold text-slate-700">:{{ $tenant->app_port }}</span>
                                </div>
                                @if($tenant->appUrl())
                                    <a href="{{ $tenant->appUrl() }}" target="_blank"
                                       class="inline-flex items-center gap-1.5 text-xs font-bold text-[#7122FA] hover:text-indigo-800 hover:underline">
                                        <span>Accéder au PMS</span>
                                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
                                    </a>
                                @endif
                            </div>
                        </div>

                        {{-- Service 2 : Site Web Vitrine & Réservation --}}
                        <div class="rounded-xl border border-[#E4E4E7] bg-white p-5 relative overflow-hidden flex flex-col justify-between">
                            <div class="absolute top-0 right-0 w-24 h-24 bg-rose-500/5 rounded-full blur-2xl pointer-events-none"></div>
                            <div>
                                <div class="flex items-start justify-between gap-3 mb-3">
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 border border-rose-100 text-rose-600">
                                        <i data-lucide="globe" class="h-5 w-5"></i>
                                    </div>
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $tenant->docker_web_container ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-[#F3F4F6] text-[#52525B] border border-[#E4E4E7]' }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $tenant->docker_web_container ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                                        {{ $tenant->docker_web_container ? 'Déployé' : 'Non activé' }}
                                    </span>
                                </div>
                                <h3 class="text-sm font-bold text-[#121316]">Site Web Vitrine</h3>
                                <p class="text-[10px] text-rose-600 font-semibold mb-2">Service Web Public (SvelteKit)</p>
                                <p class="text-xs text-[#52525B] leading-relaxed mb-4">
                                    Présentation de l'hôtel, catalogue interactif des chambres, réservation directe et CMS de contenu.
                                </p>
                            </div>
                            <div class="pt-3 border-t border-[#E4E4E7] flex items-center justify-between">
                                <div class="font-mono text-[10px] text-[#71717A]">
                                    Port <span class="font-bold text-slate-700">:{{ $tenant->web_port ?? ($tenant->app_port + 1000) }}</span>
                                </div>
                                @if($tenant->websiteUrl())
                                    <a href="{{ $tenant->websiteUrl() }}" target="_blank"
                                       class="inline-flex items-center gap-1.5 text-xs font-bold text-rose-600 hover:text-rose-800 hover:underline">
                                        <span>Ouvrir le Site</span>
                                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
                                    </a>
                                @else
                                    <span class="text-[10px] text-[#71717A] italic">Activer le module ci-dessous</span>
                                @endif
                            </div>
                        </div>

                        {{-- Service 3 : Plateforme Contrôle de Gestion & GRC --}}
                        <div class="rounded-xl border border-[#E4E4E7] bg-white p-5 relative overflow-hidden flex flex-col justify-between">
                            <div class="absolute top-0 right-0 w-24 h-24 bg-teal-500/5 rounded-full blur-2xl pointer-events-none"></div>
                            <div>
                                <div class="flex items-start justify-between gap-3 mb-3">
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-teal-50 border border-teal-100 text-teal-600">
                                        <i data-lucide="shield-check" class="h-5 w-5"></i>
                                    </div>
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $tenant->hasGrc() ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-[#F3F4F6] text-[#52525B] border border-[#E4E4E7]' }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $tenant->hasGrc() ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                                        {{ $tenant->hasGrc() ? 'Déployé' : 'Non activé' }}
                                    </span>
                                </div>
                                <h3 class="text-sm font-bold text-[#121316]">Wetchah_GRC</h3>
                                <p class="text-[10px] text-teal-600 font-semibold mb-2">Service Contrôle de Gestion & Audit</p>
                                <p class="text-xs text-[#52525B] leading-relaxed mb-4">
                                    Plateforme dédiée aux contrôleurs : cartographie des risques 5x5, audits internes, conformité et alertes.
                                </p>
                            </div>
                            <div class="pt-3 border-t border-[#E4E4E7] flex items-center justify-between">
                                <div class="font-mono text-[10px] text-[#71717A]">
                                    Port <span class="font-bold text-slate-700">:{{ $tenant->resolvedGrcPort() }}</span>
                                </div>
                                @if($tenant->hasGrc())
                                    <a href="{{ $tenant->grcUrl() }}" target="_blank"
                                       class="inline-flex items-center gap-1.5 text-xs font-bold text-teal-600 hover:text-teal-800 hover:underline">
                                        <span>Ouvrir le GRC</span>
                                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
                                    </a>
                                @else
                                    <span class="text-[10px] text-[#71717A] italic">Activer le module ci-dessous</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ==================== BLOC 2 : ACTIVATION DES MODULES PAR DÉPARTEMENT ==================== --}}
                <div>
                    <div class="mb-3 flex items-center justify-between">
                        <div>
                            <span class="text-[11px] font-bold text-[#71717A] uppercase tracking-wider">2. Activation des modules métier</span>
                            <p class="text-xs text-[#52525B]">Chaque module est rattaché à son département de référence et hébergé sur son service respectif.</p>
                        </div>
                    </div>

                    {{-- Modules Cœur toujours actifs --}}
                    <div class="mb-4 rounded-xl border border-[#E5D4FF] bg-[#F4EEFF]/50 p-4">
                        <div class="flex items-center gap-2 text-xs font-bold text-indigo-900 mb-1">
                            <i data-lucide="check-circle-2" class="h-4 w-4 text-[#7122FA]"></i>
                            <span>Modules Cœur (Toujours actifs sur le Service PMS) :</span>
                        </div>
                        <p class="text-[11px] text-[#7122FA]/80">
                            Chambres & Hébergement &bull; Réservations & Séjours &bull; Fichier Clients & CRM &bull; Gestion des Utilisateurs & Rôles &bull; Paramètres généraux
                        </p>
                    </div>

                    <form action="{{ route('tech.establishments.modules', $tenant) }}" method="POST" class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden"
                        x-data="{
                            modules: {
                                @foreach($moduleDefs as $key => $def)
                                {{ $key }}: {{ ($legacyAllEnabled || in_array($key, $tenantModules)) ? 'true' : 'false' }},
                                @endforeach
                            },
                            toggleModuleDependency(name) {
                                if ((name === 'website' && this.modules.website) || (name === 'grc' && this.modules.grc)) {
                                    this.modules.api = true;
                                }
                                if (name === 'api' && !this.modules.api) {
                                    this.modules.website = false;
                                    this.modules.grc = false;
                                }
                            }
                        }">
                        @csrf
                        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            @foreach($moduleDefs as $key => $def)
                                <label class="relative flex flex-col justify-between gap-3 rounded-xl border p-4 cursor-pointer select-none transition hover:bg-[#FAFAFA]"
                                       :class="modules.{{ $key }} ? 'border-indigo-600 ring-2 ring-indigo-50 bg-[#F4EEFF]/10' : 'border-[#E4E4E7]'">
                                    <input type="checkbox" hidden
                                           x-model="modules.{{ $key }}"
                                           @if(in_array($key, ['api', 'website', 'grc'], true)) @change="toggleModuleDependency('{{ $key }}')" @endif>
                                    <template x-if="modules.{{ $key }}">
                                        <input type="hidden" name="modules[]" value="{{ $key }}">
                                    </template>

                                    <div>
                                        <div class="flex items-start justify-between gap-2 mb-3">
                                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg transition"
                                                 :class="modules.{{ $key }} ? 'bg-[#121316] text-white' : 'bg-[#F3F4F6] text-[#71717A]'">
                                                <i data-lucide="{{ $def['icon'] }}" class="h-5 w-5"></i>
                                            </div>
                                            <div class="mt-1.5 h-5 w-9 shrink-0 rounded-full transition-colors"
                                                 :class="modules.{{ $key }} ? 'bg-[#121316]' : 'bg-slate-200'">
                                                <div class="h-4 w-4 mt-0.5 rounded-full bg-white shadow transition-transform"
                                                     :class="modules.{{ $key }} ? 'translate-x-[18px]' : 'translate-x-0.5'"></div>
                                            </div>
                                        </div>

                                        <div class="space-y-1">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="text-xs font-bold text-[#121316]">{{ $def['label'] }}</span>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-1 my-1">
                                                <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[9px] font-semibold border {{ $def['service_badge'] }}">
                                                    {{ $def['service'] }}
                                                </span>
                                                <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[9px] font-medium bg-[#F3F4F6] text-[#52525B]">
                                                    {{ $def['dept'] }}
                                                </span>
                                            </div>
                                            <p class="text-[10px] text-[#52525B] leading-relaxed">{{ $def['desc'] }}</p>
                                        </div>
                                    </div>

                                    <div>
                                        @if($key === 'grc')
                                            <template x-if="modules.grc">
                                                <div class="pt-2" @click.stop>
                                                    <a href="{{ $tenant->grcUrl() }}" target="_blank"
                                                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-teal-50 border border-teal-200 text-[10px] font-bold text-teal-700 hover:bg-teal-100 transition shadow-2xs">
                                                        <svg class="h-3 w-3 text-teal-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
                                                        <span>Portail GRC (:{{ $tenant->resolvedGrcPort() }}) ↗</span>
                                                    </a>
                                                </div>
                                            </template>
                                        @elseif($key === 'website' && $tenant->websiteUrl())
                                            <template x-if="modules.website">
                                                <div class="pt-2" @click.stop>
                                                    <a href="{{ $tenant->websiteUrl() }}" target="_blank"
                                                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-rose-50 border border-rose-200 text-[10px] font-bold text-rose-700 hover:bg-rose-100 transition shadow-2xs">
                                                        <svg class="h-3 w-3 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
                                                        <span>Site Web ↗</span>
                                                    </a>
                                                </div>
                                            </template>
                                        @endif
                                    </div>
                                </label>
                            @endforeach
                        </div>
                        <div class="bg-[#FAFAFA] px-6 py-4 border-t border-[#E4E4E7] flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <p class="text-[10px] text-[#71717A] leading-relaxed">
                                L'application recrée le conteneur applicatif (même version, base de données préservée).
                                Activer « Site Web » ou « GRC » pour la première fois provisionne son conteneur dédié respectif.
                            </p>
                            <button type="submit" class="shrink-0 rounded-lg bg-[#121316] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7122FA] transition cursor-pointer">
                                Appliquer les modifications
                            </button>
                        </div>
                    </form>
                </div>

            {{-- ==================== CONTENU DU SITE (CMS) ==================== --}}
            @elseif($section === 'site-content')
                @include('admin.tenants.partials.site-editors', ['tenant' => $tenant])

                @include('admin.tenants.partials.site-content-form', [
                    'tenant'    => $tenant,
                    'actionUrl' => route('tech.establishments.site-content', $tenant),
                ])


            {{-- ==================== PARAMÈTRES (SETTINGS) ==================== --}}
            @elseif($section === 'settings')
                <div class="mb-6">
                    <h2 class="text-xl font-extrabold text-[#121316] tracking-tight">Paramètres</h2>
                    <p class="text-xs text-[#52525B] mt-1">Gérer les configurations et la suppression de l'établissement {{ $tenant->name }}</p>
                </div>

                <div class="space-y-6" x-data="{
                    showDeleteModal: false, confirmSlug: '',
                    showUpdateModal: false, availableTags: [], selectedTag: '', loadingTags: false, updating: false,
                    showWebModal: false, webUpdating: false,
                    showGrcModal: false, grcUpdating: false
                }">
                    <!-- Technical details card (read-only) -->
                    <div class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden">
                        <div class="bg-[#121316] px-6 py-4 flex items-center gap-3">
                            <div class="rounded-lg bg-[#121316]/20 p-2">
                                <svg class="h-5 w-5 text-[#A142FF]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 010 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 010-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-white tracking-wide">Configuration de l'instance</h3>
                                <p class="text-[10px] text-[#71717A]">Paramètres de base et infrastructure associée</p>
                            </div>
                        </div>
                        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6 text-xs border-b border-[#E4E4E7]">
                            <div class="space-y-3">
                                <div>
                                    <span class="text-slate-450 font-semibold">Identifiant système (Slug) :</span>
                                    <span class="font-mono bg-[#FAFAFA] border border-[#E4E4E7] px-2 py-0.5 rounded ml-2">{{ $tenant->slug }}</span>
                                </div>
                                <div>
                                    <span class="text-slate-450 font-semibold">Port applicatif (Hôte) :</span>
                                    <a href="{{ \App\Support\PublicUrl::origin() }}:{{ $tenant->app_port }}" target="_blank" class="font-mono bg-[#FAFAFA] border border-[#E4E4E7] px-2 py-0.5 rounded ml-2 text-[#7122FA] hover:text-indigo-800 hover:underline">{{ $tenant->app_port }}</a>
                                </div>
                                <div>
                                    <span class="text-slate-450 font-semibold">Port PostgreSQL (Hôte) :</span>
                                    <span class="font-mono bg-[#FAFAFA] border border-[#E4E4E7] px-2 py-0.5 rounded ml-2">{{ $tenant->db_port ?? 5432 }}</span>
                                </div>
                                @if($tenant->hasGrc())
                                <div>
                                    <span class="text-slate-450 font-semibold">Port GRC (Hôte) :</span>
                                    <a href="{{ $tenant->grcUrl() }}" target="_blank" class="font-mono bg-teal-50 border border-teal-200 px-2 py-0.5 rounded ml-2 text-teal-700 hover:text-teal-900 hover:underline">{{ $tenant->resolvedGrcPort() }} (Portail GRC ↗)</a>
                                </div>
                                @endif
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <span class="text-slate-450 font-semibold">Base de données :</span>
                                    <span class="font-mono ml-2">{{ $tenant->db_name }}</span>
                                </div>
                                <div>
                                    <span class="text-slate-450 font-semibold">Utilisateur DB :</span>
                                    <span class="font-mono ml-2">{{ $tenant->db_username ?? 'pms' }}</span>
                                </div>

                            </div>
                        </div>
                    </div>

                    <!-- Version Card -->
                    <div class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden">
                        <div class="px-6 py-4 border-b border-[#E4E4E7]">
                            <h3 class="text-sm font-bold text-[#121316]">Version de l'application</h3>
                            <p class="text-[10px] text-[#52525B] mt-0.5">Image Docker (GHCR) figée pour cet établissement</p>
                        </div>
                        <div class="p-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-5">
                            <div class="text-xs">
                                <span class="text-slate-450 font-semibold">Digest actuel :</span>
                                <span class="font-mono bg-[#FAFAFA] border border-[#E4E4E7] px-2 py-0.5 rounded ml-2">
                                    {{ $tenant->docker_image_tag ? \Illuminate\Support\Str::limit($tenant->docker_image_tag, 22, '…') : 'Non résolu' }}
                                </span>
                            </div>
                            <button type="button"
                                    @click="showUpdateModal = true; loadingTags = true; fetch('{{ route('tech.establishments.versions', $tenant) }}').then(r => r.json()).then(data => { availableTags = data.tags; selectedTag = data.tags[0] ?? ''; loadingTags = false; })"
                                    class="shrink-0 rounded-lg bg-[#121316] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7122FA] transition cursor-pointer">
                                Vérifier les mises à jour
                            </button>
                        </div>
                    </div>

                    {{-- Version du site vitrine (module website uniquement) --}}
                    @if(in_array('website', $tenant->modules ?? []))
                        <div class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden">
                            <div class="px-6 py-4 border-b border-[#E4E4E7]">
                                <h3 class="text-sm font-bold text-[#121316]">Version du site vitrine</h3>
                                <p class="text-[10px] text-[#52525B] mt-0.5">Image Docker du site public, figée pour cet établissement — mise à jour vers la dernière version publiée</p>
                            </div>
                            <div class="p-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-5">
                                <div class="text-xs">
                                    <span class="text-slate-450 font-semibold">Digest actuel :</span>
                                    <span class="font-mono bg-[#FAFAFA] border border-[#E4E4E7] px-2 py-0.5 rounded ml-2">
                                        {{ $tenant->web_image_tag ? \Illuminate\Support\Str::limit($tenant->web_image_tag, 22, '…') : 'Non résolu' }}
                                    </span>
                                </div>
                                <button type="button"
                                        @click="showWebModal = true"
                                        class="shrink-0 rounded-lg bg-[#121316] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7122FA] transition cursor-pointer">
                                    Mettre à jour le site
                                </button>
                            </div>
                        </div>
                    @endif

                    {{-- Version du module GRC (module grc uniquement) --}}
                    @if(in_array('grc', $tenant->modules ?? []))
                        <div class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden">
                            <div class="px-6 py-4 border-b border-[#E4E4E7]">
                                <h3 class="text-sm font-bold text-[#121316]">Version du module GRC</h3>
                                <p class="text-[10px] text-[#52525B] mt-0.5">Image Docker du contrôle de gestion, des risques et de la conformité, figée pour cet établissement — mise à jour vers la dernière version publiée</p>
                            </div>
                            <div class="p-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-5">
                                <div class="text-xs">
                                    <span class="text-slate-450 font-semibold">Digest actuel :</span>
                                    <span class="font-mono bg-[#FAFAFA] border border-[#E4E4E7] px-2 py-0.5 rounded ml-2">
                                        {{ $tenant->grc_image_tag ? \Illuminate\Support\Str::limit($tenant->grc_image_tag, 22, '…') : 'Non résolu' }}
                                    </span>
                                </div>
                                <button type="button"
                                        @click="showGrcModal = true"
                                        class="shrink-0 rounded-lg bg-[#121316] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7122FA] transition cursor-pointer">
                                    Mettre à jour le GRC
                                </button>
                            </div>
                        </div>
                    @endif

                    {{-- Données de démonstration --}}
                    <div class="bg-white rounded-xl border border-[#E4E4E7] overflow-hidden"
                         x-data="demoConfigModal({
                             initialConfig: @js($demoConfig ?? \Demo\Config\DemoConfiguration::forTenant($tenant)),
                             profiles: @js($demoProfiles ?? \Demo\Config\DemoConfiguration::profiles()),
                             initialEstimate: @js($demoEstimate ?? []),
                             activeModules: @js($demoActiveModules ?? ['hotel']),
                             estimateUrl: @js(route('tech.establishments.demo-data.estimate', $tenant)),
                             saveUrl: @js(route('tech.establishments.demo-data.config', $tenant)),
                             installUrl: @js(route('tech.establishments.demo-data', $tenant)),
                             statusUrlTemplate: @js(route('tech.establishments.demo-data.status', [$tenant, '__RUN__'])),
                             csrf: @js(csrf_token()),
                             activeRun: @js($demoActiveRun ? [
                                 'id' => $demoActiveRun->id,
                                 'status' => $demoActiveRun->status,
                                 'progress' => $demoActiveRun->progress,
                                 'current_step' => $demoActiveRun->current_step,
                                 'logs' => $demoActiveRun->logs ?? [],
                                 'status_url' => route('tech.establishments.demo-data.status', [$tenant, $demoActiveRun]),
                             ] : null),
                         })">
                        <div class="px-6 py-4 border-b border-[#E4E4E7] flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-bold text-[#121316]">Données de démonstration</h3>
                                <p class="text-[10px] text-[#52525B] mt-0.5">
                                    Génère un jeu cohérent mois par mois depuis le 1er janvier selon la capacité saisie et les modules activés
                                </p>
                            </div>
                            @if(!empty($tenant->settings['demo_config']))
                                <span class="inline-flex items-center gap-1 rounded-full bg-[#F3F4F6] px-2.5 py-1 text-[10px] font-semibold text-[#52525B]">
                                    Profil enregistré :
                                    {{ $demoProfiles[$tenant->settings['demo_config']['profile'] ?? '']['label'] ?? 'Personnalisé' }}
                                    · Graine {{ $tenant->settings['demo_config']['seed'] ?? '—' }}
                                </span>
                            @endif
                        </div>

                        <div class="p-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-5">
                            <div class="text-xs space-y-1.5">
                                @if($demoDataInstalled)
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                                        <span class="font-semibold text-slate-700">Jeu de démonstration déjà présent</span>
                                    </div>
                                    <p class="text-[10px] text-[#52525B] leading-relaxed max-w-lg">
                                        Ouvrez la modale pour ajuster les capacités, modifier la graine ou compléter après activation d'un nouveau module.
                                    </p>
                                @else
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex h-2 w-2 rounded-full bg-slate-300"></span>
                                        <span class="font-semibold text-slate-700">Aucune donnée de démonstration</span>
                                    </div>
                                    <p class="text-[10px] text-amber-700 leading-relaxed max-w-lg font-medium">
                                        Ces données se mêlent aux données réelles : à réserver aux établissements de démonstration ou de formation. La désinstallation reste propre grâce au registre.
                                    </p>
                                @endif
                            </div>

                            @if($tenant->docker_status === 'running')
                                <div class="shrink-0 flex items-center gap-2">
                                    <button type="button" @click="openModal()"
                                            class="shrink-0 rounded-lg bg-[#121316] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7122FA] transition cursor-pointer">
                                        {{ $demoDataInstalled ? 'Régénérer / Compléter le jeu' : 'Installer le jeu de données' }}
                                    </button>

                                    @if($demoDataInstalled)
                                        <form method="POST" action="{{ route('tech.establishments.demo-data.purge', $tenant) }}"
                                              x-data="{ confirme: false, envoi: false }"
                                              @submit="envoi = true">
                                            @csrf
                                            @method('DELETE')

                                            <button type="button" x-show="!confirme" @click="confirme = true"
                                                    class="shrink-0 rounded-lg border border-red-200 bg-red-50 px-5 py-2.5 text-xs font-bold text-red-700 hover:bg-red-100 transition cursor-pointer">
                                                Purger
                                            </button>

                                            <span x-show="confirme" style="display:none;" class="flex items-center gap-2">
                                                <button type="submit" :disabled="envoi"
                                                        class="shrink-0 rounded-lg bg-red-600 px-5 py-2.5 text-xs font-bold text-white hover:bg-red-700 transition cursor-pointer">
                                                    <span x-show="!envoi">Confirmer la purge</span>
                                                    <span x-show="envoi" style="display:none;">Retrait…</span>
                                                </button>
                                                <button type="button" @click="confirme = false"
                                                        class="text-xs font-bold text-[#52525B] hover:text-slate-700 cursor-pointer">
                                                    Annuler
                                                </button>
                                            </span>
                                        </form>
                                    @endif
                                </div>
                            @else
                                <span class="shrink-0 rounded-lg bg-slate-300 px-5 py-2.5 text-xs font-bold text-[#52525B] cursor-not-allowed"
                                      title="Le container de l'établissement doit être démarré">
                                    Container arrêté
                                </span>
                            @endif
                        </div>

                        {{-- Modale de paramétrage de capacité & progression --}}
                        <div x-show="open" x-cloak style="display:none;"
                             class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 overflow-y-auto"
                             @keydown.escape.window="if (!installing) open = false">
                            <div class="bg-white rounded-2xl border border-[#E4E4E7] shadow-2xl w-full max-w-4xl max-h-[92vh] flex flex-col overflow-hidden"
                                 @click.stop>
                                <div class="px-6 py-4 border-b border-[#E4E4E7] flex items-center justify-between bg-[#FAFAFA]">
                                    <div>
                                        <h4 class="text-sm font-bold text-[#121316]">
                                            Paramétrage du jeu de démonstration — {{ $tenant->name }}
                                        </h4>
                                        <p class="text-[11px] text-[#52525B] mt-0.5">
                                            Modules actifs pris en compte :
                                            <span class="font-mono text-[#121316]">{{ implode(', ', $demoActiveModules ?? ['hotel']) }}</span>
                                        </p>
                                    </div>
                                    <button type="button" @click="if (!installing) open = false"
                                            class="text-[#52525B] hover:text-[#121316] text-xs font-bold px-2 py-1 rounded cursor-pointer">
                                        Fermer
                                    </button>
                                </div>

                                <div class="p-6 overflow-y-auto space-y-6 text-xs">
                                    {{-- Profils prédéfinis --}}
                                    <div>
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#52525B] mb-2">
                                            1. Profil prédéfini
                                        </label>
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                            <template x-for="(p, key) in profiles" :key="key">
                                                <button type="button"
                                                        @click="applyProfile(key)"
                                                        class="text-left rounded-xl border p-3 transition cursor-pointer"
                                                        :class="form.profile === key ? 'border-[#7122FA] bg-[#7122FA]/5 ring-1 ring-[#7122FA]' : 'border-[#E4E4E7] hover:border-slate-300'">
                                                    <div class="font-bold text-[#121316]" x-text="p.label"></div>
                                                    <div class="text-[10px] text-[#52525B] mt-1 leading-snug" x-text="p.description"></div>
                                                </button>
                                            </template>
                                        </div>
                                        <div x-show="form.profile === 'custom'" class="mt-2 text-[11px] font-semibold text-[#7122FA]">
                                            Profil personnalisé actif
                                        </div>
                                    </div>

                                    {{-- Capacité Chambres --}}
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <label class="text-[11px] font-bold uppercase tracking-wider text-[#52525B]">
                                                2. Capacité d'hébergement (chambres par standard)
                                            </label>
                                            <span class="text-[11px] font-mono font-bold text-[#121316]">
                                                Total : <span x-text="totalRooms()"></span> chambre(s)
                                            </span>
                                        </div>
                                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Standard</label>
                                                <input type="number" min="0" max="200" x-model.number="form.rooms_standard" @input="onFieldEdit()"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Confort</label>
                                                <input type="number" min="0" max="150" x-model.number="form.rooms_comfort" @input="onFieldEdit()"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Suite junior</label>
                                                <input type="number" min="0" max="80" x-model.number="form.rooms_junior_suite" @input="onFieldEdit()"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Suite présidentielle</label>
                                                <input type="number" min="0" max="30" x-model.number="form.rooms_presidential_suite" @input="onFieldEdit()"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono">
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Restauration, Salles & Boutique --}}
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <label class="text-[11px] font-bold uppercase tracking-wider text-[#52525B]">
                                                3. Restauration, Salles &amp; Points de vente
                                            </label>
                                            <span x-show="!hasModule('restaurant')" class="text-[10px] font-semibold text-amber-700 bg-amber-50 px-2 py-0.5 rounded">
                                                Module Restaurant inactif (aucune donnée restaurant générée)
                                            </span>
                                        </div>
                                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Restaurants</label>
                                                <input type="number" min="0" max="10" x-model.number="form.restaurants_count" @input="onFieldEdit()"
                                                       :disabled="!hasModule('restaurant')"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono disabled:bg-slate-100">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Salles de banquet</label>
                                                <input type="number" min="0" max="15" x-model.number="form.banquet_halls_count" @input="onFieldEdit()"
                                                       :disabled="!hasModule('restaurant')"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono disabled:bg-slate-100">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Bars</label>
                                                <input type="number" min="0" max="15" x-model.number="form.bars_count" @input="onFieldEdit()"
                                                       :disabled="!hasModule('restaurant')"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono disabled:bg-slate-100">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Cuisines</label>
                                                <input type="number" min="0" max="10" x-model.number="form.kitchens_count" @input="onFieldEdit()"
                                                       :disabled="!hasModule('restaurant')"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono disabled:bg-slate-100">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Salles de fêtes</label>
                                                <input type="number" min="0" max="10" x-model.number="form.event_halls_count" @input="onFieldEdit()"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Boutiques</label>
                                                <input type="number" min="0" max="5" x-model.number="form.shops_count" @input="onFieldEdit()"
                                                       :disabled="!hasModule('shop')"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono disabled:bg-slate-100">
                                            </div>
                                        </div>
                                        <p class="text-[10px] text-[#52525B] mt-1.5">
                                            Les bars, cuisines et salles de banquet sont rattachés aux restaurants ; les salles de fêtes sont créées en espaces polyvalents.
                                        </p>
                                    </div>

                                    {{-- Paramètres réalistes & Reproductibilité --}}
                                    <div>
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#52525B] mb-2">
                                            4. Période, réalisme &amp; graine
                                        </label>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Début historique</label>
                                                <input type="date" x-model="form.start_date" @change="refreshEstimate()"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Occupation cible (%)</label>
                                                <input type="number" min="10" max="95" x-model.number="form.target_occupancy" @input="onFieldEdit()"
                                                       class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs font-mono">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Standing tarifaire</label>
                                                <select x-model="form.standing" @change="refreshEstimate()"
                                                        class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs">
                                                    <option value="economic">Économique</option>
                                                    <option value="standard">Standard</option>
                                                    <option value="premium">Haut de gamme</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Cas limites</label>
                                                <select x-model="form.edge_cases" @change="refreshEstimate()"
                                                        class="w-full rounded-lg border border-[#E4E4E7] px-3 py-2 text-xs">
                                                    <option value="minimal">Minimal (≈ 5 %)</option>
                                                    <option value="realistic">Réaliste (≈ 12 %)</option>
                                                    <option value="intense">Intense (≈ 25 %)</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-[#121316] mb-1">Graine (seed)</label>
                                                <div class="flex gap-1">
                                                    <input type="number" min="1" max="2147483647" x-model.number="form.seed" @input="refreshEstimate()"
                                                           class="w-full rounded-lg border border-[#E4E4E7] px-2.5 py-2 text-xs font-mono">
                                                    <button type="button" @click="rollSeed()" title="Nouvelle graine aléatoire"
                                                            class="rounded-lg border border-[#E4E4E7] px-2.5 py-2 text-[11px] font-bold hover:bg-[#F3F4F6] cursor-pointer">
                                                        ↻
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Erreurs de validation --}}
                                    <div x-show="errors.length > 0" class="rounded-xl border border-red-200 bg-red-50 p-3 text-xs text-red-700 space-y-1">
                                        <div class="font-bold">Paramètres invalides :</div>
                                        <ul class="list-disc pl-4 space-y-0.5">
                                            <template x-for="err in errors" :key="err">
                                                <li x-text="err"></li>
                                            </template>
                                        </ul>
                                    </div>

                                    {{-- Estimation du volume avant lancement --}}
                                    <div class="rounded-xl border border-[#E4E4E7] bg-[#FAFAFA] p-4">
                                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                            <span class="text-[11px] font-bold uppercase tracking-wider text-[#121316]">
                                                Volume prévu sur la période (<span x-text="estimate.days || 0"></span> j)
                                            </span>
                                            <span class="text-xs font-mono font-bold text-[#7122FA]">
                                                ≈ <span x-text="(estimate.total_records || 0).toLocaleString('fr-FR')"></span> enregistrements
                                            </span>
                                        </div>
                                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px]">
                                            <div class="bg-white border border-[#E4E4E7] rounded-lg p-2">
                                                <div class="text-[#52525B]">Réservations / Nuitées</div>
                                                <div class="font-mono font-bold text-[#121316]" x-text="`${estimate.bookings || 0} / ${estimate.estimated_occupied_nights || 0}`"></div>
                                            </div>
                                            <div class="bg-white border border-[#E4E4E7] rounded-lg p-2">
                                                <div class="text-[#52525B]">Clients / Personnel</div>
                                                <div class="font-mono font-bold text-[#121316]" x-text="`${estimate.customers || 0} / ${estimate.staff || 0}`"></div>
                                            </div>
                                            <div class="bg-white border border-[#E4E4E7] rounded-lg p-2">
                                                <div class="text-[#52525B]">Resto &amp; Banquets / Boutique</div>
                                                <div class="font-mono font-bold text-[#121316]" x-text="`${(estimate.restaurant_orders || 0) + (estimate.banquets || 0)} / ${estimate.shop_orders || 0}`"></div>
                                            </div>
                                            <div class="bg-white border border-[#E4E4E7] rounded-lg p-2">
                                                <div class="text-[#52525B]">Caisses / Écritures GL</div>
                                                <div class="font-mono font-bold text-[#121316]" x-text="`${estimate.cash_sessions || 0} / ${estimate.ledger_entries || 0}`"></div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Suivi d'exécution en direct --}}
                                    <div x-show="runStatus !== null" class="rounded-xl border border-[#E4E4E7] bg-white p-4 space-y-3">
                                        <div class="flex items-center justify-between">
                                            <span class="font-bold text-[#121316]" x-text="runStep || 'Traitement…'"></span>
                                            <span class="font-mono font-bold text-[#7122FA]" x-text="`${runProgress}%`"></span>
                                        </div>
                                        <div class="w-full h-2.5 bg-[#F3F4F6] rounded-full overflow-hidden">
                                            <div class="h-full transition-all duration-300"
                                                 :class="runStatus === 'failed' ? 'bg-red-600' : (runStatus === 'completed' ? 'bg-emerald-500' : 'bg-[#7122FA]')"
                                                 :style="`width: ${runProgress}%`"></div>
                                        </div>
                                        <div x-show="runError" class="text-xs text-red-600 font-semibold" x-text="runError"></div>
                                        <div class="max-h-40 overflow-y-auto bg-[#121316] text-slate-200 rounded-lg p-3 font-mono text-[10px] space-y-1">
                                            <template x-for="(item, idx) in runLogs" :key="idx">
                                                <div>
                                                    <span class="text-slate-400" x-text="`[${item.at || '--:--'}]`"></span>
                                                    <span x-text="item.message"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>

                                <div class="px-6 py-4 border-t border-[#E4E4E7] bg-[#FAFAFA] flex flex-wrap items-center justify-between gap-3">
                                    <span x-show="savedNotice" class="text-[11px] font-semibold text-emerald-700" x-text="savedNotice"></span>
                                    <div class="ml-auto flex items-center gap-2">
                                        <button type="button" @click="if (!installing) open = false" :disabled="installing"
                                                class="rounded-lg border border-[#E4E4E7] bg-white px-4 py-2 text-xs font-bold text-[#121316] hover:bg-[#F3F4F6] disabled:opacity-50 cursor-pointer">
                                            Annuler
                                        </button>
                                        <button type="button" @click="saveOnly()" :disabled="installing || saving"
                                                class="rounded-lg border border-[#E4E4E7] bg-white px-4 py-2 text-xs font-bold text-[#121316] hover:bg-[#F3F4F6] disabled:opacity-50 cursor-pointer">
                                            <span x-text="saving ? 'Enregistrement…' : 'Enregistrer les paramètres'"></span>
                                        </button>
                                        <button type="button" @click="startInstall()" :disabled="installing || errors.length > 0"
                                                class="rounded-lg bg-[#121316] px-5 py-2 text-xs font-bold text-white hover:bg-[#7122FA] disabled:opacity-50 transition cursor-pointer">
                                            <span x-show="!installing">{{ $demoDataInstalled ? 'Régénérer / Compléter' : 'Lancer la génération' }}</span>
                                            <span x-show="installing">Génération en cours…</span>
                                        </button>
                                        <button type="button" x-show="runStatus === 'completed'" @click="window.location.reload()"
                                                class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700 cursor-pointer">
                                            Actualiser la fiche
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <script>
                            function demoConfigModal(cfg) {
                                return {
                                    open: false,
                                    form: { ...cfg.initialConfig },
                                    profiles: cfg.profiles || {},
                                    estimate: cfg.initialEstimate || {},
                                    activeModules: cfg.activeModules || ['hotel'],
                                    errors: [],
                                    savedNotice: '',
                                    saving: false,
                                    installing: false,
                                    runStatus: cfg.activeRun ? cfg.activeRun.status : null,
                                    runProgress: cfg.activeRun ? cfg.activeRun.progress : 0,
                                    runStep: cfg.activeRun ? cfg.activeRun.current_step : '',
                                    runLogs: cfg.activeRun ? cfg.activeRun.logs : [],
                                    runError: '',
                                    pollTimer: null,
                                    estimateTimer: null,

                                    init() {
                                        if (cfg.activeRun && ['pending', 'running'].includes(cfg.activeRun.status)) {
                                            this.open = true;
                                            this.installing = true;
                                            this.pollStatus(cfg.activeRun.status_url);
                                        }
                                    },
                                    hasModule(mod) {
                                        return this.activeModules.includes(mod);
                                    },
                                    totalRooms() {
                                        return (Number(this.form.rooms_standard) || 0)
                                            + (Number(this.form.rooms_comfort) || 0)
                                            + (Number(this.form.rooms_junior_suite) || 0)
                                            + (Number(this.form.rooms_presidential_suite) || 0);
                                    },
                                    openModal() {
                                        this.open = true;
                                        this.savedNotice = '';
                                        this.refreshEstimate();
                                    },
                                    applyProfile(key) {
                                        const p = this.profiles[key];
                                        if (!p) return;
                                        this.form.profile = key;
                                        this.form.rooms_standard = p.rooms_standard;
                                        this.form.rooms_comfort = p.rooms_comfort;
                                        this.form.rooms_junior_suite = p.rooms_junior_suite;
                                        this.form.rooms_presidential_suite = p.rooms_presidential_suite;
                                        this.form.restaurants_count = this.hasModule('restaurant') ? p.restaurants_count : 0;
                                        this.form.banquet_halls_count = this.hasModule('restaurant') ? p.banquet_halls_count : 0;
                                        this.form.bars_count = this.hasModule('restaurant') ? p.bars_count : 0;
                                        this.form.kitchens_count = this.hasModule('restaurant') ? p.kitchens_count : 0;
                                        this.form.event_halls_count = p.event_halls_count;
                                        this.form.shops_count = this.hasModule('shop') ? p.shops_count : 0;
                                        this.form.target_occupancy = p.target_occupancy;
                                        this.form.standing = p.standing;
                                        this.form.edge_cases = p.edge_cases;
                                        this.refreshEstimate();
                                    },
                                    onFieldEdit() {
                                        this.form.profile = 'custom';
                                        clearTimeout(this.estimateTimer);
                                        this.estimateTimer = setTimeout(() => this.refreshEstimate(), 250);
                                    },
                                    rollSeed() {
                                        this.form.seed = Math.floor(100000 + Math.random() * 900000);
                                        this.refreshEstimate();
                                    },
                                    async refreshEstimate() {
                                        this.errors = [];
                                        try {
                                            const res = await fetch(cfg.estimateUrl, {
                                                method: 'POST',
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'Accept': 'application/json',
                                                    'X-CSRF-TOKEN': cfg.csrf,
                                                },
                                                body: JSON.stringify(this.form),
                                            });
                                            const data = await res.json();
                                            if (!res.ok) {
                                                this.errors = Object.values(data.errors || {}).flat();
                                                return;
                                            }
                                            this.estimate = data.estimate || {};
                                        } catch (e) {
                                            this.errors = ['Erreur lors du calcul de l’estimation.'];
                                        }
                                    },
                                    async saveOnly() {
                                        this.saving = true;
                                        this.savedNotice = '';
                                        this.errors = [];
                                        try {
                                            const res = await fetch(cfg.saveUrl, {
                                                method: 'POST',
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'Accept': 'application/json',
                                                    'X-CSRF-TOKEN': cfg.csrf,
                                                },
                                                body: JSON.stringify(this.form),
                                            });
                                            const data = await res.json();
                                            if (!res.ok) {
                                                this.errors = Object.values(data.errors || {}).flat();
                                                return;
                                            }
                                            this.estimate = data.estimate || this.estimate;
                                            this.savedNotice = 'Paramètres sauvegardés.';
                                        } finally {
                                            this.saving = false;
                                        }
                                    },
                                    async startInstall() {
                                        this.installing = true;
                                        this.errors = [];
                                        this.runError = '';
                                        this.savedNotice = '';
                                        this.runStatus = 'pending';
                                        this.runProgress = 0;
                                        this.runStep = 'Initialisation…';
                                        this.runLogs = [];

                                        try {
                                            const res = await fetch(cfg.installUrl, {
                                                method: 'POST',
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'Accept': 'application/json',
                                                    'X-CSRF-TOKEN': cfg.csrf,
                                                },
                                                body: JSON.stringify(this.form),
                                            });
                                            const data = await res.json();
                                            if (!res.ok) {
                                                this.installing = false;
                                                this.runStatus = null;
                                                this.errors = data.errors ? Object.values(data.errors).flat() : [data.message || 'Erreur de lancement.'];
                                                return;
                                            }
                                            if (data.status === 'completed') {
                                                this.runStatus = 'completed';
                                                this.runProgress = 100;
                                                this.installing = false;
                                                return;
                                            }
                                            this.pollStatus(data.status_url);
                                        } catch (e) {
                                            this.installing = false;
                                            this.runStatus = 'failed';
                                            this.runError = 'Connexion interrompue pendant le lancement.';
                                        }
                                    },
                                    pollStatus(url) {
                                        clearInterval(this.pollTimer);
                                        const check = async () => {
                                            try {
                                                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                                                if (!res.ok) return;
                                                const data = await res.json();
                                                this.runStatus = data.status;
                                                this.runProgress = data.progress ?? 0;
                                                this.runStep = data.current_step ?? '';
                                                this.runLogs = data.logs || [];
                                                this.runError = data.error_message || '';
                                                if (data.status === 'completed' || data.status === 'failed') {
                                                    clearInterval(this.pollTimer);
                                                    this.installing = false;
                                                }
                                            } catch (_) {}
                                        };
                                        check();
                                        this.pollTimer = setInterval(check, 1200);
                                    },
                                };
                            }
                        </script>

                        {{-- Le personnel de démonstration et ses accès : un compte
                             par poste, pour montrer ce que chacun voit et fait. --}}
                        @if(!empty($demoComptes))
                            <div class="border-t border-[#E4E4E7] px-6 py-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <h4 class="text-xs font-bold text-[#121316]">Personnel de démonstration — {{ count($demoComptes) }} comptes</h4>
                                        <p class="text-[10px] text-[#52525B] mt-1 leading-relaxed max-w-lg">
                                            Connexion à l'application avec l'adresse de la personne et le mot de passe commun
                                            à tous ces comptes. « Compléter le jeu » le remet sur chacun ; la purge les supprime.
                                        </p>
                                    </div>
                                    @if($demoMotDePasse)
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="text-[#52525B]">Mot de passe :</span>
                                            <code class="font-mono font-bold text-[#121316] bg-[#F3F4F6] rounded-md px-2 py-1.5 select-all">{{ $demoMotDePasse }}</code>
                                        </div>
                                    @endif
                                </div>

                                <div class="overflow-x-auto rounded-lg border border-[#E4E4E7]">
                                    <table class="w-full text-left text-[11px]">
                                        <thead class="bg-[#FAFAFA] text-[10px] uppercase tracking-wide text-[#52525B]">
                                            <tr>
                                                <th class="px-3 py-2">Équipe</th>
                                                <th class="px-3 py-2">Personne</th>
                                                <th class="px-3 py-2">Identifiant</th>
                                                <th class="px-3 py-2">Rôle</th>
                                                <th class="px-3 py-2">Accès</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($demoComptes as $compte)
                                                <tr class="border-t border-[#E4E4E7] align-top">
                                                    <td class="px-3 py-2 font-semibold text-slate-700 whitespace-nowrap">{{ $compte['team'] }}</td>
                                                    <td class="px-3 py-2 text-[#121316]">
                                                        {{ $compte['name'] }}
                                                        @if($compte['title'])
                                                            <span class="block text-[10px] text-[#52525B]">{{ $compte['title'] }}</span>
                                                        @endif
                                                        @unless($compte['actif'])
                                                            <span class="block text-[10px] font-bold text-red-600">Désactivé</span>
                                                        @endunless
                                                    </td>
                                                    <td class="px-3 py-2 font-mono text-[#52525B] select-all whitespace-nowrap">{{ $compte['email'] }}</td>
                                                    <td class="px-3 py-2 text-slate-700 whitespace-nowrap">
                                                        {{ $compte['role_name'] ?? '—' }}
                                                        @if($compte['department'])
                                                            <span class="block text-[10px] text-[#52525B]">{{ $compte['department'] }}</span>
                                                        @endif
                                                    </td>
                                                    <td class="px-3 py-2 text-[#52525B] leading-relaxed">{{ $compte['acces'] ?? '—' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Danger Zone Card -->
                    <div class="bg-white rounded-xl border border-red-200 overflow-hidden">
                        <div class="bg-red-500/5 px-6 py-4 flex items-center gap-3 border-b border-red-100">
                            <div class="rounded-lg bg-red-100 p-2">
                                <svg class="h-5 w-5 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-red-850 tracking-wide ">Zone de Danger</h3>
                                <p class="text-[10px] text-red-500/80">Actions irréversibles et critiques</p>
                            </div>
                        </div>
                        <div class="p-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-5">
                            <div class="max-w-lg">
                                <h4 class="text-xs font-bold text-[#121316]">Supprimer cet établissement</h4>
                                <p class="text-[11px] text-[#52525B] mt-1 leading-relaxed">
                                    Cette opération arrêtera et supprimera définitivement les conteneurs Docker (applicatif et base de données) ainsi que toutes les données associées de l'établissement. L'enregistrement système SQLite sera également supprimé.
                                </p>
                            </div>
                            <button @click="showDeleteModal = true" type="button" class="shrink-0 rounded-lg bg-red-600 px-5 py-2.5 text-xs font-bold text-white hover:bg-red-700 transition hover:shadow-md cursor-pointer">
                                Supprimer l'établissement
                            </button>
                        </div>
                    </div>

                    <!-- Alpine.js Confirmation Modal -->
                    <div x-show="showDeleteModal" 
                         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#121316]/60 backdrop-blur-sm"
                         x-transition:enter="transition ease-out duration-300"
                         x-transition:enter-start="opacity-0"
                         x-transition:enter-end="opacity-100"
                         x-transition:leave="transition ease-in duration-200"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         x-cloak>
                        
                        <div class="bg-white rounded-2xl border border-[#E4E4E7] shadow-2xl overflow-hidden max-w-md w-full"
                             @click.away="showDeleteModal = false; confirmSlug = ''"
                             x-transition:enter="transition ease-out duration-300 transform scale-95"
                             x-transition:enter-start="opacity-0 scale-95"
                             x-transition:enter-end="opacity-100 scale-100"
                             x-transition:leave="transition ease-in duration-200 transform scale-100"
                             x-transition:leave-start="opacity-100 scale-100"
                             x-transition:leave-end="opacity-0 scale-95">
                            
                            <!-- Header -->
                            <div class="bg-slate-950 px-6 py-5 flex items-center gap-3">
                                <div class="rounded-lg bg-red-500/20 p-2">
                                    <svg class="h-5 w-5 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </div>
                                <h3 class="text-sm font-bold text-white tracking-wide">Confirmation de suppression</h3>
                            </div>

                            <!-- Form -->
                            <form action="{{ route('tech.establishments.destroy', $tenant) }}" method="POST">
                                @csrf
                                @method('DELETE')

                                <div class="p-6 space-y-4">
                                    <p class="text-xs text-[#52525B] leading-relaxed">
                                        Êtes-vous absolument sûr ? Cette action est définitive.
                                        Pour confirmer la suppression de <strong>{{ $tenant->name }}</strong>, veuillez saisir son identifiant unique <strong><span class="font-mono bg-[#FAFAFA] border border-[#E4E4E7] px-1 rounded">{{ $tenant->slug }}</span></strong> ci-dessous :
                                    </p>

                                    <div>
                                        <input type="text" x-model="confirmSlug" placeholder="Ex: {{ $tenant->slug }}"
                                               class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-3.5 py-2.5 text-xs text-slate-700 font-mono outline-none focus:border-red-500 focus:ring-2 focus:ring-red-500/20 transition uppercase">
                                    </div>
                                </div>

                                <!-- Footer Actions -->
                                <div class="bg-[#FAFAFA] px-6 py-4 border-t border-[#E4E4E7] flex items-center justify-end gap-3">
                                    <button @click="showDeleteModal = false; confirmSlug = ''" type="button" 
                                            class="rounded-lg border border-[#D4D4D8] bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-[#FAFAFA] transition cursor-pointer">
                                        Annuler
                                    </button>
                                    <button type="submit" 
                                            :disabled="confirmSlug.trim().toLowerCase() !== '{{ $tenant->slug }}'"
                                            class="rounded-lg bg-red-600 px-4 py-2 text-xs font-bold text-white hover:bg-red-700 transition disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer shadow-red-200">
                                        Confirmer la suppression
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Update Version Modal -->
                    <div x-show="showUpdateModal"
                         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#121316]/60 backdrop-blur-sm"
                         x-transition:enter="transition ease-out duration-300"
                         x-transition:enter-start="opacity-0"
                         x-transition:enter-end="opacity-100"
                         x-transition:leave="transition ease-in duration-200"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         x-cloak>

                        <div class="bg-white rounded-2xl border border-[#E4E4E7] shadow-2xl overflow-hidden max-w-lg w-full"
                             @click.away="if (!updating) { showUpdateModal = false }"
                             x-transition:enter="transition ease-out duration-300 transform scale-95"
                             x-transition:enter-start="opacity-0 scale-95"
                             x-transition:enter-end="opacity-100 scale-100"
                             x-transition:leave="transition ease-in duration-200 transform scale-100"
                             x-transition:leave-start="opacity-100 scale-100"
                             x-transition:leave-end="opacity-0 scale-95">

                            <!-- Header -->
                            <div class="bg-slate-950 px-6 py-5 flex items-center gap-3">
                                <div class="rounded-lg bg-[#7122FA]/20 p-2">
                                    <svg class="h-5 w-5 text-[#A142FF]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                                    </svg>
                                </div>
                                <h3 class="text-sm font-bold text-white tracking-wide">Mettre à jour la version</h3>
                            </div>

                            <!-- Form (avant lancement) -->
                            <div class="p-6 space-y-4" x-show="!updating">
                                <p class="text-xs text-[#52525B] leading-relaxed">
                                    Le container applicatif sera recréé avec la nouvelle image. La base de données et son volume ne sont pas affectés. Les migrations s'exécutent automatiquement au démarrage.
                                </p>

                                <div x-show="loadingTags" class="text-xs text-[#71717A] italic">Chargement des versions disponibles…</div>

                                <div x-show="!loadingTags">
                                    <label class="block text-[10px] font-bold tracking-wider text-[#71717A] uppercase mb-1.5">Version cible</label>
                                    <select x-model="selectedTag" class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-3.5 py-2.5 text-xs text-slate-700 font-mono outline-none focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/20">
                                        <template x-for="t in availableTags" :key="t">
                                            <option :value="t" x-text="t === 'latest' ? 'latest (dernière version publiée)' : t"></option>
                                        </template>
                                    </select>
                                    <p x-show="availableTags.length === 0" class="text-xs text-red-500 mt-2">Aucune version disponible sur le registre.</p>
                                </div>
                            </div>

                            <!-- Logs en direct (pendant la mise à jour) -->
                            <div x-show="updating" class="p-6">
                                <div id="update-log-output" class="font-mono text-xs text-slate-300 space-y-1.5 bg-slate-950/70 rounded-lg p-5 border border-slate-850 overflow-y-auto h-64" style="word-break: break-word; overflow-wrap: break-word;"></div>
                                <div class="mt-3 flex justify-end">
                                    <button type="button" onclick="copyLogText('update-log-output', this)"
                                            class="rounded border border-slate-700 bg-[#121316] px-2.5 py-1 text-[10px] font-bold text-slate-300 hover:bg-slate-700 hover:text-white transition cursor-pointer">
                                        Copier les logs
                                    </button>
                                </div>
                            </div>

                            <!-- Footer Actions -->
                            <div class="bg-[#FAFAFA] px-6 py-4 border-t border-[#E4E4E7] flex items-center justify-end gap-3">
                                <button @click="showUpdateModal = false" type="button" x-show="!updating"
                                        class="rounded-lg border border-[#D4D4D8] bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-[#FAFAFA] transition cursor-pointer">
                                    Annuler
                                </button>
                                <button type="button" x-show="!updating"
                                        :disabled="!selectedTag"
                                        @click="updating = true; startUpdateStream(selectedTag)"
                                        class="rounded-lg bg-[#121316] px-4 py-2 text-xs font-bold text-white hover:bg-[#7122FA] transition disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                                    Lancer la mise à jour
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Update Website Modal -->
                    <div x-show="showWebModal"
                         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#121316]/60 backdrop-blur-sm"
                         x-transition:enter="transition ease-out duration-300"
                         x-transition:enter-start="opacity-0"
                         x-transition:enter-end="opacity-100"
                         x-transition:leave="transition ease-in duration-200"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         x-cloak>

                        <div class="bg-white rounded-2xl border border-[#E4E4E7] shadow-2xl overflow-hidden max-w-lg w-full"
                             @click.away="if (!webUpdating) { showWebModal = false }"
                             x-transition:enter="transition ease-out duration-300 transform scale-95"
                             x-transition:enter-start="opacity-0 scale-95"
                             x-transition:enter-end="opacity-100 scale-100"
                             x-transition:leave="transition ease-in duration-200 transform scale-100"
                             x-transition:leave-start="opacity-100 scale-100"
                             x-transition:leave-end="opacity-0 scale-95">

                            <!-- Header -->
                            <div class="bg-slate-950 px-6 py-5 flex items-center gap-3">
                                <div class="rounded-lg bg-[#7122FA]/20 p-2">
                                    <svg class="h-5 w-5 text-[#A142FF]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418" />
                                    </svg>
                                </div>
                                <h3 class="text-sm font-bold text-white tracking-wide">Mettre à jour le site vitrine</h3>
                            </div>

                            <!-- Confirmation (avant lancement) -->
                            <div class="p-6 space-y-4" x-show="!webUpdating">
                                <p class="text-xs text-[#52525B] leading-relaxed">
                                    Le container du site public sera recréé avec la dernière image publiée sur le registre (tag « latest »). Le contenu marketing et la configuration de l'établissement ne sont pas affectés. Si le site est déjà à jour, aucune action n'est effectuée.
                                </p>
                            </div>

                            <!-- Logs en direct (pendant la mise à jour) -->
                            <div x-show="webUpdating" class="p-6">
                                <div id="web-update-log-output" class="font-mono text-xs text-slate-300 space-y-1.5 bg-slate-950/70 rounded-lg p-5 border border-slate-850 overflow-y-auto h-64" style="word-break: break-word; overflow-wrap: break-word;"></div>
                                <div class="mt-3 flex justify-end">
                                    <button type="button" onclick="copyLogText('web-update-log-output', this)"
                                            class="rounded border border-slate-700 bg-[#121316] px-2.5 py-1 text-[10px] font-bold text-slate-300 hover:bg-slate-700 hover:text-white transition cursor-pointer">
                                        Copier les logs
                                    </button>
                                </div>
                            </div>

                            <!-- Footer Actions -->
                            <div class="bg-[#FAFAFA] px-6 py-4 border-t border-[#E4E4E7] flex items-center justify-end gap-3">
                                <button @click="showWebModal = false" type="button" x-show="!webUpdating"
                                        class="rounded-lg border border-[#D4D4D8] bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-[#FAFAFA] transition cursor-pointer">
                                    Annuler
                                </button>
                                <button type="button" x-show="!webUpdating"
                                        @click="webUpdating = true; startWebsiteUpdateStream()"
                                        class="rounded-lg bg-[#121316] px-4 py-2 text-xs font-bold text-white hover:bg-[#7122FA] transition cursor-pointer">
                                    Lancer la mise à jour
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Update GRC Modal -->
                    <div x-show="showGrcModal"
                         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#121316]/60 backdrop-blur-sm"
                         x-transition:enter="transition ease-out duration-300"
                         x-transition:enter-start="opacity-0"
                         x-transition:enter-end="opacity-100"
                         x-transition:leave="transition ease-in duration-200"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         x-cloak>

                        <div class="bg-white rounded-2xl border border-[#E4E4E7] shadow-2xl overflow-hidden max-w-lg w-full"
                             @click.away="if (!grcUpdating) { showGrcModal = false }"
                             x-transition:enter="transition ease-out duration-300 transform scale-95"
                             x-transition:enter-start="opacity-0 scale-95"
                             x-transition:enter-end="opacity-100 scale-100"
                             x-transition:leave="transition ease-in duration-200 transform scale-100"
                             x-transition:leave-start="opacity-100 scale-100"
                             x-transition:leave-end="opacity-0 scale-95">

                            <!-- Header -->
                            <div class="bg-slate-950 px-6 py-5 flex items-center gap-3">
                                <div class="rounded-lg bg-[#7122FA]/20 p-2">
                                    <svg class="h-5 w-5 text-[#A142FF]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                    </svg>
                                </div>
                                <h3 class="text-sm font-bold text-white tracking-wide">Mettre à jour le module GRC</h3>
                            </div>

                            <!-- Confirmation (avant lancement) -->
                            <div class="p-6 space-y-4" x-show="!grcUpdating">
                                <p class="text-xs text-[#52525B] leading-relaxed">
                                    Le container du module GRC sera recréé avec la dernière image publiée sur le registre (tag « latest »). Les risques, missions d'audit, politiques et incidents déjà saisis sont conservés — ils vivent dans un volume distinct du container. Si le module est déjà à jour, aucune action n'est effectuée.
                                </p>
                            </div>

                            <!-- Logs en direct (pendant la mise à jour) -->
                            <div x-show="grcUpdating" class="p-6">
                                <div id="grc-update-log-output" class="font-mono text-xs text-slate-300 space-y-1.5 bg-slate-950/70 rounded-lg p-5 border border-slate-850 overflow-y-auto h-64" style="word-break: break-word; overflow-wrap: break-word;"></div>
                                <div class="mt-3 flex justify-end">
                                    <button type="button" onclick="copyLogText('grc-update-log-output', this)"
                                            class="rounded border border-slate-700 bg-[#121316] px-2.5 py-1 text-[10px] font-bold text-slate-300 hover:bg-slate-700 hover:text-white transition cursor-pointer">
                                        Copier les logs
                                    </button>
                                </div>
                            </div>

                            <!-- Footer Actions -->
                            <div class="bg-[#FAFAFA] px-6 py-4 border-t border-[#E4E4E7] flex items-center justify-end gap-3">
                                <button @click="showGrcModal = false" type="button" x-show="!grcUpdating"
                                        class="rounded-lg border border-[#D4D4D8] bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-[#FAFAFA] transition cursor-pointer">
                                    Annuler
                                </button>
                                <button type="button" x-show="!grcUpdating"
                                        @click="grcUpdating = true; startGrcUpdateStream()"
                                        class="rounded-lg bg-[#121316] px-4 py-2 text-xs font-bold text-white hover:bg-[#7122FA] transition cursor-pointer">
                                    Lancer la mise à jour
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <script>
                /**
                 * Branche un flux SSE de mise à jour sur une zone de logs.
                 * Gère la réception, l'affichage et la mise à jour en direct sur place.
                 */
                function streamUpdateLog(streamUrl, outputId, label) {
                    const logOutput = document.getElementById(outputId);
                    if (!logOutput) return;
                    logOutput.innerHTML = '';
                    const evtSource = new EventSource(streamUrl);

                    evtSource.onmessage = function (event) {
                        try {
                            const data = JSON.parse(event.data);
                            appendOrUpdateStreamLine(logOutput, data);

                            if (data.step === 'done' || data.step === 'finished') {
                                evtSource.close();
                                setTimeout(() => location.reload(), 1500);
                            }
                            if (data.level === 'error' || data.step === 'error') {
                                evtSource.close();
                            }
                        } catch (e) {
                            console.error(`Error parsing ${label} update stream payload:`, e);
                        }
                    };

                    evtSource.onerror = function () {
                        evtSource.close();
                    };
                }

                function startUpdateStream(tag) {
                    const streamUrl = '{{ route("tech.establishments.update-version.stream", $tenant) }}?tag=' + encodeURIComponent(tag);
                    streamUpdateLog(streamUrl, 'update-log-output', 'Version');
                }

                function startWebsiteUpdateStream() {
                    const streamUrl = '{{ route("tech.establishments.update-website.stream", $tenant) }}';
                    streamUpdateLog(streamUrl, 'web-update-log-output', 'Site web');
                }

                function startGrcUpdateStream() {
                    streamUpdateLog(
                        '{{ route("tech.establishments.update-grc.stream", $tenant) }}',
                        'grc-update-log-output',
                        'GRC'
                    );
                }
                </script>

            {{-- ==================== MODULES / SETTINGS (placeholder) ==================== --}}
            @else
                <div class="flex flex-col items-center justify-center py-20 text-center">
                    <div class="rounded-2xl bg-[#F3F4F6] p-6 mb-5">
                        <svg class="h-12 w-12 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17l-5.384-3.19A.745.745 0 015.65 11.6V5.98a.75.75 0 01.416-.672l5.384-3.19a.75.75 0 01.768 0l5.384 3.19c.255.151.416.42.416.672v5.62a.745.745 0 01-.378.38l-5.384 3.19a.75.75 0 01-.768 0zM12 9.75a2.25 2.25 0 100 4.5 2.25 2.25 0 000-4.5z" />
                        </svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-700">Section en cours de développement</h3>
                    <p class="text-xs text-[#71717A] mt-2 max-w-sm">Cette fonctionnalité sera disponible dans une prochaine mise à jour de la plateforme.</p>
                </div>
            @endif
        </main>
    </div>

    <script>
    function copyLogText(containerId, buttonEl) {
        const container = document.getElementById(containerId);
        if (!container) return;

        const text = Array.from(container.children)
            .map(line => line.textContent)
            .join('\n');

        navigator.clipboard.writeText(text).then(() => {
            const original = buttonEl.textContent;
            buttonEl.textContent = 'Copié !';
            setTimeout(() => { buttonEl.textContent = original; }, 1500);
        }).catch(() => {
            const original = buttonEl.textContent;
            buttonEl.textContent = 'Échec de la copie';
            setTimeout(() => { buttonEl.textContent = original; }, 1500);
        });
    }
    </script>
</body>
</html>
