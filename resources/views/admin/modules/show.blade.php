{{--
    Fiche d'un module de l'application établissement.

    Attend : $module (entrée de ModuleCatalog + « slug »), $equipped
             (établissements équipés), $total (établissements).

    Page à part entière, comme le registre des propriétaires : le guide est
    long et son adresse est partageable telle quelle.
--}}
@php
    $accents = [
        'indigo'  => 'bg-[#F4EEFF] text-[#7122FA]',
        'sky'     => 'bg-sky-50 text-sky-600',
        'emerald' => 'bg-emerald-50 text-emerald-600',
        'amber'   => 'bg-amber-50 text-amber-600',
        'violet'  => 'bg-violet-50 text-violet-600',
        'blue'    => 'bg-blue-50 text-blue-600',
        'rose'    => 'bg-rose-50 text-rose-600',
        'cyan'    => 'bg-cyan-50 text-cyan-600',
        'fuchsia' => 'bg-fuchsia-50 text-fuchsia-600',
        'slate'   => 'bg-slate-100 text-slate-600',
    ];
    $typeBadges = [
        'core'      => ['label' => 'Module cœur', 'classes' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]'],
        'optionnel' => ['label' => 'Module optionnel', 'classes' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'derive'    => ['label' => 'Module dérivé', 'classes' => 'bg-slate-50 text-slate-600 border-slate-200'],
        'config'    => ['label' => 'Sur configuration', 'classes' => 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200'],
    ];
    $accent = $accents[$module['accent']] ?? $accents['slate'];
    $badge  = $typeBadges[$module['type']] ?? $typeBadges['core'];
@endphp

<x-erp-shell activeTab="modules" :title="$module['label'] . ' — Modules'" :breadcrumb="$module['label']" :backUrl="route('tech.dashboard', ['tab' => 'modules'])" backLabel="Modules">


        {{-- ==================== EN-TÊTE DU MODULE ==================== --}}
        <div class="rounded-xl border border-[#E4E4E7] bg-white p-6">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
                <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl {{ $accent }}">
                    <i data-lucide="{{ $module['icon'] }}" class="h-7 w-7"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class=" text-2xl font-bold text-[#121316]">{{ $module['label'] }}</h2>
                        <span class="rounded border px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider {{ $badge['classes'] }}">
                            {{ $badge['label'] }}
                        </span>
                    </div>
                    <p class="mt-2 text-sm leading-relaxed text-[#52525B]">{{ $module['tagline'] }}</p>
                    <div class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-[#52525B]">
                        <span class="inline-flex items-center gap-1.5">
                            <i data-lucide="log-in" class="h-3.5 w-3.5 text-[#71717A]"></i>
                            {{ $module['entry'] }}
                        </span>
                        @if($module['key'])
                            <span class="inline-flex items-center gap-1.5">
                                <i data-lucide="key-round" class="h-3.5 w-3.5 text-[#71717A]"></i>
                                <span class="font-mono text-[11px] text-[#52525B]">{{ $module['key'] }}</span>
                            </span>
                        @endif
                        @if(!empty($module['depends']))
                            <span class="inline-flex items-center gap-1.5 text-amber-700">
                                <i data-lucide="triangle-alert" class="h-3.5 w-3.5"></i>
                                {{ $module['depends'] }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">

            {{-- ==================== COLONNE PRINCIPALE ==================== --}}
            <div class="space-y-6 lg:col-span-2">

                {{-- Guide d'utilisation --}}
                <section id="guide" class="scroll-mt-20 rounded-xl border border-[#E4E4E7] bg-white">
                    <div class="border-b border-[#E4E4E7] px-6 py-4">
                        <h3 class="text-sm font-bold text-[#121316]">Guide d'utilisation</h3>
                        <p class="mt-0.5 text-[10px] text-[#71717A]">
                            Les gestes du module dans l'ordre où on les fait, tel qu'il fonctionne dans l'application.
                        </p>
                    </div>
                    <ol class="divide-y divide-[#E4E4E7]">
                        @foreach($module['guide'] as $index => $step)
                            <li class="flex gap-4 px-6 py-5">
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#F4EEFF] text-xs font-bold text-[#7122FA]">
                                    {{ $index + 1 }}
                                </span>
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-[#121316]">{{ $step['title'] }}</p>
                                    <p class="mt-1.5 text-xs leading-relaxed text-[#52525B]">{{ $step['body'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>

                {{-- Écrans du module --}}
                <section id="ecrans" class="scroll-mt-20 overflow-hidden rounded-xl border border-[#E4E4E7] bg-white">
                    <div class="border-b border-[#E4E4E7] px-6 py-4">
                        <h3 class="text-sm font-bold text-[#121316]">Écrans du module</h3>
                        <p class="mt-0.5 text-[10px] text-[#71717A]">
                            Chemins relatifs à l'adresse de l'établissement — utiles pour guider un manager au téléphone.
                        </p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs">
                            <thead>
                                <tr class="border-b border-[#E4E4E7] text-left text-[10px] font-bold uppercase tracking-wider text-[#71717A]">
                                    <th class="px-6 py-3">Écran</th>
                                    <th class="px-3 py-3">Chemin</th>
                                    <th class="px-6 py-3">Rôle de l'écran</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E4E4E7]">
                                @foreach($module['screens'] as $screen)
                                    <tr class="align-top">
                                        <td class="px-6 py-3 font-bold text-[#121316] whitespace-nowrap">{{ $screen['label'] }}</td>
                                        <td class="px-3 py-3 font-mono text-[10px] text-[#52525B] whitespace-nowrap">{{ $screen['path'] }}</td>
                                        <td class="px-6 py-3 leading-relaxed text-[#52525B]">{{ $screen['desc'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- Points de vigilance --}}
                @if(!empty($module['tips']))
                    <section class="rounded-xl border border-[#E4E4E7] bg-white">
                        <div class="border-b border-[#E4E4E7] px-6 py-4">
                            <h3 class="text-sm font-bold text-[#121316]">À savoir</h3>
                        </div>
                        <ul class="space-y-3 px-6 py-5">
                            @foreach($module['tips'] as $tip)
                                <li class="flex gap-3">
                                    <i data-lucide="lightbulb" class="mt-0.5 h-4 w-4 shrink-0 text-amber-500"></i>
                                    <span class="text-xs leading-relaxed text-[#52525B]">{{ $tip }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>

            {{-- ==================== COLONNE LATÉRALE ==================== --}}
            <div class="space-y-6">

                {{-- Activation --}}
                <section class="rounded-xl border border-[#E4E4E7] bg-white p-5">
                    <h3 class="text-sm font-bold text-[#121316]">Activation</h3>
                    <p class="mt-2 text-xs leading-relaxed text-[#52525B]">
                        @if($module['type'] === 'core')
                            Livré avec toute application établissement. Ce module n'a pas de clé : il ne peut être ni
                            activé ni désactivé depuis l'ERP.
                        @elseif($module['type'] === 'derive')
                            Pas d'activation propre : il suit le module qui le porte, et disparaît avec lui.
                        @elseif($module['type'] === 'config')
                            Ne dépend pas du sélecteur de modules mais d'un réglage technique dans l'environnement du
                            container de l'établissement.
                        @else
                            Se coche depuis la fiche d'un établissement, onglet <span class="font-semibold">Modules</span>.
                            Appliquer recrée le container applicatif — quelques secondes d'interruption, base de données intacte.
                        @endif
                    </p>
                    @if($module['type'] === 'optionnel')
                        <a href="{{ route('tech.dashboard', ['tab' => 'tenants']) }}"
                           class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-[#121316] px-4 py-2.5 text-xs font-bold text-white transition hover:bg-[#7122FA]">
                            <i data-lucide="building-2" class="h-3.5 w-3.5"></i>
                            Choisir un établissement
                        </a>
                    @endif
                </section>

                {{-- Fiche technique --}}
                <section class="rounded-xl border border-[#E4E4E7] bg-white">
                    <div class="border-b border-[#E4E4E7] px-5 py-4">
                        <h3 class="text-sm font-bold text-[#121316]">Fiche technique</h3>
                    </div>
                    <dl class="divide-y divide-[#E4E4E7] text-xs">
                        <div class="flex items-center justify-between gap-4 px-5 py-3">
                            <dt class="text-[#52525B]">Identifiant</dt>
                            <dd class="font-mono text-[11px] text-slate-700">{{ $module['slug'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-5 py-3">
                            <dt class="text-[#52525B]">Clé TENANT_MODULES</dt>
                            <dd class="font-mono text-[11px] text-slate-700">{{ $module['key'] ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-5 py-3">
                            <dt class="text-[#52525B]">Nature</dt>
                            <dd class="font-semibold text-slate-700">{{ $badge['label'] }}</dd>
                        </div>
                        <div class="px-5 py-3">
                            <dt class="text-[#52525B]">Rôles concernés</dt>
                            <dd class="mt-2 flex flex-wrap gap-1.5">
                                @foreach($module['roles'] as $role)
                                    <span class="rounded border border-[#E4E4E7] bg-[#FAFAFA] px-1.5 py-0.5 font-mono text-[10px] text-[#52525B]">{{ $role }}</span>
                                @endforeach
                            </dd>
                        </div>
                    </dl>
                </section>

                {{-- Établissements équipés --}}
                <section id="etablissements" class="scroll-mt-20 rounded-xl border border-[#E4E4E7] bg-white">
                    <div class="flex items-baseline justify-between gap-2 border-b border-[#E4E4E7] px-5 py-4">
                        <h3 class="text-sm font-bold text-[#121316]">Établissements équipés</h3>
                        @if($module['type'] !== 'config')
                            <span class="text-xs font-extrabold text-[#121316]">{{ count($equipped) }}<span class="font-semibold text-[#71717A]">/{{ $total }}</span></span>
                        @endif
                    </div>
                    @if($module['type'] === 'config')
                        <p class="px-5 py-6 text-xs leading-relaxed text-[#52525B]">
                            L'activation réelle dépend d'un réglage de l'environnement du container, que l'ERP ne lit pas :
                            cette liste ne peut pas être établie ici.
                        </p>
                    @elseif(count($equipped) === 0)
                        <p class="px-5 py-6 text-center text-xs text-[#52525B]">
                            Aucun établissement n'a ce module actif.
                        </p>
                    @else
                        <ul class="divide-y divide-[#E4E4E7]">
                            @foreach($equipped as $tenant)
                                <li class="flex items-center justify-between gap-3 px-5 py-3 transition hover:bg-[#FAFAFA]">
                                    <a href="{{ route('tech.establishments.show', ['tenant' => $tenant, 'section' => 'modules']) }}"
                                       class="min-w-0 flex-1">
                                        <span class="block truncate text-xs font-bold text-[#121316]">{{ $tenant->name }}</span>
                                        <span class="block font-mono text-[10px] text-[#71717A]">{{ $tenant->slug }}</span>
                                    </a>
                                    <div class="flex items-center gap-3 shrink-0">
                                        @if(($module['key'] ?? null) === 'grc' && $tenant->hasGrc())
                                            <a href="{{ $tenant->grcUrl() }}" target="_blank"
                                               class="inline-flex items-center gap-1 rounded bg-teal-50 px-2 py-0.5 text-[10px] font-bold font-mono text-teal-700 hover:bg-teal-100 border border-teal-200"
                                               title="Ouvrir le portail GRC">
                                                <span>Ouvrir GRC ↗</span>
                                            </a>
                                        @elseif(($module['key'] ?? null) === 'website' && $tenant->websiteUrl())
                                            <a href="{{ $tenant->websiteUrl() }}" target="_blank"
                                               class="inline-flex items-center gap-1 rounded bg-rose-50 px-2 py-0.5 text-[10px] font-bold font-mono text-rose-700 hover:bg-rose-100 border border-rose-200"
                                               title="Ouvrir le site vitrine">
                                                <span>Site Web ↗</span>
                                            </a>
                                        @endif
                                        <a href="{{ route('tech.establishments.show', ['tenant' => $tenant, 'section' => 'modules']) }}" class="text-slate-300 hover:text-[#7122FA]">
                                            <i data-lucide="chevron-right" class="h-4 w-4"></i>
                                        </a>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>
        </div>

</x-erp-shell>
