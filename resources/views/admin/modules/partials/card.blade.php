{{--
    Carte d'un module du répertoire.

    Attend : $module (entrée de ModuleCatalog enrichie de « slug »),
             $count (établissements équipés), $total (établissements).

    Toute la carte est cliquable via le lien étiré (span absolute inset-0) :
    le menu contextuel passe au-dessus grâce à son z-index, sans quoi ses
    clics seraient captés par le lien.
--}}
@php
    // Classes écrites en toutes lettres : Tailwind ne scanne que resources/,
    // et ne détecte pas une classe recomposée à l'exécution.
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
        'slate'   => 'bg-[#F3F4F6] text-[#52525B]',
    ];
    $typeBadges = [
        'core'      => ['label' => 'Cœur',   'classes' => 'bg-[#F4EEFF] text-[#7122FA] border-[#E5D4FF]'],
        'optionnel' => ['label' => 'Optionnel', 'classes' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'derive'    => ['label' => 'Dérivé', 'classes' => 'bg-[#FAFAFA] text-[#52525B] border-[#E4E4E7]'],
        'config'    => ['label' => 'Sur configuration', 'classes' => 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200'],
    ];
    $accent = $accents[$module['accent']] ?? $accents['slate'];
    $badge  = $typeBadges[$module['type']] ?? $typeBadges['core'];
    $url    = route('tech.modules.show', $module['slug']);
@endphp

<div class="relative flex flex-col rounded-xl border border-[#E4E4E7] bg-white p-5 transition hover:border-[#D4D4D8] hover:shadow-md">

    <div class="flex items-start justify-between gap-3">
        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg {{ $accent }}">
            <i data-lucide="{{ $module['icon'] }}" class="h-5 w-5"></i>
        </div>

        {{-- Menu contextuel (trois points) --}}
        <div x-data="{ open: false, copied: false }" @keydown.escape.window="open = false"
             class="relative z-20 -mr-1.5 -mt-1.5 inline-block text-left">
            <button type="button" @click="open = !open" @click.outside="open = false"
                    class="rounded-md p-1.5 text-[#71717A] transition hover:bg-[#F3F4F6] hover:text-slate-700"
                    :aria-expanded="open" aria-haspopup="true"
                    aria-label="Actions pour le module {{ $module['label'] }}">
                <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M10 6a1.75 1.75 0 110-3.5A1.75 1.75 0 0110 6zM10 11.75a1.75 1.75 0 110-3.5 1.75 1.75 0 010 3.5zM10 17.5a1.75 1.75 0 110-3.5 1.75 1.75 0 010 3.5z" />
                </svg>
            </button>

            <div x-show="open" x-cloak x-transition.opacity.duration.100ms
                 class="absolute right-0 z-30 mt-1 w-60 origin-top-right overflow-hidden rounded-lg border border-[#E4E4E7] bg-white shadow-lg"
                 role="menu">

                <a href="{{ $url }}" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-slate-700 transition hover:bg-[#FAFAFA]" role="menuitem">
                    <i data-lucide="eye" class="h-4 w-4 text-[#71717A]"></i>
                    Ouvrir la fiche
                </a>

                <a href="{{ $url }}#guide" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-slate-700 transition hover:bg-[#FAFAFA]" role="menuitem">
                    <i data-lucide="book-open" class="h-4 w-4 text-[#71717A]"></i>
                    Guide d'utilisation
                </a>

                <a href="{{ $url }}#ecrans" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-slate-700 transition hover:bg-[#FAFAFA]" role="menuitem">
                    <i data-lucide="layout-list" class="h-4 w-4 text-[#71717A]"></i>
                    Écrans du module
                </a>

                <div class="border-t border-[#E4E4E7]"></div>

                @if($module['type'] !== 'config')
                    <a href="{{ $url }}#etablissements" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-slate-700 transition hover:bg-[#FAFAFA]" role="menuitem">
                        <i data-lucide="building-2" class="h-4 w-4 text-[#71717A]"></i>
                        Établissements équipés ({{ $count }})
                    </a>
                @endif

                <a href="{{ route('tech.dashboard', ['tab' => 'roles']) }}" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-slate-700 transition hover:bg-[#FAFAFA]" role="menuitem">
                    <i data-lucide="shield-check" class="h-4 w-4 text-[#71717A]"></i>
                    Rôles et permissions
                </a>

                @if($module['key'])
                    <div class="border-t border-[#E4E4E7]"></div>

                    <button type="button"
                            @click="navigator.clipboard.writeText('{{ $module['key'] }}'); copied = true; setTimeout(() => { copied = false; open = false }, 900)"
                            class="flex w-full items-center gap-2.5 px-4 py-2.5 text-left text-sm text-slate-700 transition hover:bg-[#FAFAFA]"
                            role="menuitem">
                        <i data-lucide="clipboard-copy" class="h-4 w-4 text-[#71717A]"></i>
                        <span x-show="!copied">Copier la clé « {{ $module['key'] }} »</span>
                        <span x-show="copied" x-cloak class="font-semibold text-emerald-700">Clé copiée</span>
                    </button>
                @endif
            </div>
        </div>
    </div>

    <a href="{{ $url }}" class="mt-4 block focus:outline-none">
        {{-- Lien étiré : rend toute la carte cliquable --}}
        <span class="absolute inset-0" aria-hidden="true"></span>
        <p class="text-sm font-bold text-[#121316]">{{ $module['label'] }}</p>
        <p class="mt-0.5 font-mono text-[10px] text-[#71717A]">{{ $module['key'] ?? $module['slug'] }}</p>
        <p class="mt-2 text-[11px] leading-relaxed text-[#52525B]">{{ $module['tagline'] }}</p>
    </a>

    <div class="mt-4 flex items-center justify-between gap-2 border-t border-[#E4E4E7] pt-3">
        <span class="rounded border px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider {{ $badge['classes'] }}">
            {{ $badge['label'] }}
        </span>
        @if($module['type'] === 'core')
            <span class="text-[10px] font-semibold text-[#71717A]">Toujours actif</span>
        @elseif($module['key'])
            <span class="text-[10px] font-semibold text-[#52525B]">{{ $count }}/{{ $total }} établissement{{ $count > 1 ? 's' : '' }}</span>
        @else
            <span class="text-[10px] font-semibold text-[#71717A]">Selon configuration</span>
        @endif
    </div>
</div>
