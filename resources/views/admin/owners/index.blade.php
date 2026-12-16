<x-erp-shell activeTab="owners" title="Propriétaires — Administration" description="Registre des propriétaires de la plateforme" breadcrumb="Propriétaires">


        @if(session('success'))
            <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                {{ session('error') }}
            </div>
        @endif
        @if($errors->any())
            <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-0.5">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class=" text-2xl font-bold text-[#121316]">Registre des propriétaires</h2>
                <p class="mt-1 text-sm text-[#52525B]">
                    Les personnes qui détiennent les établissements de la plateforme. Ouvrez une fiche pour accéder
                    directement à l'un de leurs établissements.
                </p>
            </div>
            <form method="GET" action="{{ route('tech.owners.index') }}" class="flex items-center gap-2">
                <input type="search" name="q" value="{{ $search }}" placeholder="Nom, email ou société…"
                       class="w-64 rounded-lg border border-[#D4D4D8] bg-white px-3 py-2 text-sm outline-none focus:border-[#7122FA] focus:ring-1 focus:ring-[#7122FA]">
                <button type="submit" class="rounded-lg bg-[#121316] px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-slate-700">
                    Rechercher
                </button>
                @if($search !== '')
                    <a href="{{ route('tech.owners.index') }}" class="text-sm text-[#52525B] hover:text-[#121316]">Réinitialiser</a>
                @endif
            </form>
        </div>

        <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach([
                ['Propriétaires', $stats['total'], 'text-[#121316]'],
                ['Comptes actifs', $stats['actifs'], 'text-emerald-600'],
                ['Comptes désactivés', $stats['inactifs'], 'text-amber-600'],
                ['Établissements détenus', $stats['etablissements'], 'text-[#7122FA]'],
            ] as [$label, $valeur, $couleur])
                <div class="rounded-xl border border-[#E4E4E7] bg-white p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-[#71717A]">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-bold {{ $couleur }}">{{ $valeur }}</p>
                </div>
            @endforeach
        </div>

        <div class="overflow-hidden rounded-xl border border-[#E4E4E7] bg-white">
            @if($owners->isEmpty())
                <div class="px-6 py-16 text-center">
                    <p class="text-sm text-[#52525B]">
                        {{ $search !== '' ? 'Aucun propriétaire ne correspond à cette recherche.' : 'Aucun propriétaire enregistré pour le moment.' }}
                    </p>
                    @if($search === '')
                        <p class="mt-1 text-xs text-[#71717A]">
                            Un propriétaire est créé en même temps que son premier établissement.
                        </p>
                    @endif
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-[#E4E4E7] bg-[#FAFAFA] text-[11px] uppercase tracking-wide text-[#52525B]">
                            <tr>
                                <th class="px-5 py-3 font-semibold">Propriétaire</th>
                                <th class="px-5 py-3 font-semibold">Contact</th>
                                <th class="px-5 py-3 font-semibold">Société</th>
                                <th class="px-5 py-3 font-semibold text-center">Établissements</th>
                                <th class="px-5 py-3 font-semibold">Statut</th>
                                <th class="px-5 py-3 font-semibold">Dernière connexion</th>
                                <th class="px-5 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E4E4E7]">
                            @foreach($owners as $owner)
                                <tr class="transition hover:bg-[#FAFAFA]">
                                    <td class="px-5 py-3.5">
                                        <a href="{{ route('tech.owners.show', $owner) }}" class="flex items-center gap-3 group">
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#F4EEFF] text-xs font-bold text-[#7122FA]">
                                                {{ \Illuminate\Support\Str::of($owner->name)->explode(' ')->take(2)->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->implode('') ?: 'P' }}
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block truncate font-semibold text-[#121316] group-hover:text-[#7122FA]">{{ $owner->name }}</span>
                                                @if($owner->nationality)
                                                    <span class="block text-[11px] text-[#71717A]">{{ $owner->nationality }}</span>
                                                @endif
                                            </span>
                                        </a>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="block text-slate-700">{{ $owner->email }}</span>
                                        <span class="block text-[11px] text-[#71717A]">{{ $owner->phone ?: '—' }}</span>
                                    </td>
                                    <td class="px-5 py-3.5 text-[#52525B]">{{ $owner->company_name ?: '—' }}</td>
                                    <td class="px-5 py-3.5 text-center">
                                        <span class="inline-flex min-w-[2rem] items-center justify-center rounded-full bg-[#F3F4F6] px-2 py-0.5 text-xs font-bold text-slate-700">
                                            {{ $owner->tenants_count }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-bold
                                            {{ $owner->is_active ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-red-200 bg-red-50 text-red-700' }}">
                                            <span class="h-1.5 w-1.5 rounded-full {{ $owner->is_active ? 'bg-emerald-500' : 'bg-red-500' }}"></span>
                                            {{ $owner->is_active ? 'Actif' : 'Désactivé' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-[12px] text-[#52525B]">
                                        {{ $owner->last_login_at?->diffForHumans() ?? 'Jamais' }}
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        @include('admin.owners.partials.row-menu', ['owner' => $owner])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    <x-slot:scripts>
        @include('admin.owners.partials.edit-modal')
    </x-slot:scripts>
</x-erp-shell>
