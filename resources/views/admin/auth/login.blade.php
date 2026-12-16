<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <x-favicon />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Wetchah ERP — Administration</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#FAFAFA] text-[#121316] antialiased font-body">
    <main class="flex min-h-screen items-center justify-center px-6 py-12">
        <section class="w-full max-w-[380px]">
            <div class="mb-8 text-center">
                <x-brand class="mx-auto mb-5 h-12" />
                <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-[#7122FA]">Console centrale</p>
                <p class="mt-1.5 text-[13px] text-[#52525B]">Accès propriétaire &amp; administration plateforme.</p>
            </div>

            <form method="POST" action="{{ route('login') }}" class="rounded-xl border border-[#E4E4E7] bg-white p-6">
                @csrf

                <div>
                    <label for="login" class="mb-1.5 block text-xs font-semibold text-[#121316]">Identifiant (Email ou admin)</label>
                    <input
                        id="login"
                        name="login"
                        type="text"
                        value="{{ old('login') }}"
                        required
                        autofocus
                        autocomplete="username"
                        class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-3 py-2 text-sm text-[#121316] outline-none transition focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/15"
                    >
                    @error('login')
                        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mt-4">
                    <label for="password" class="mb-1.5 block text-xs font-semibold text-[#121316]">Mot de passe</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="current-password"
                        class="block w-full rounded-lg border border-[#E4E4E7] bg-white px-3 py-2 text-sm text-[#121316] outline-none transition focus:border-[#7122FA] focus:ring-2 focus:ring-[#7122FA]/15"
                    >
                    @error('password')
                        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <button
                    type="submit"
                    class="mt-6 inline-flex w-full items-center justify-center rounded-lg bg-[#121316] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#7122FA] focus:outline-none focus:ring-2 focus:ring-[#7122FA] focus:ring-offset-2"
                >
                    Connexion
                </button>
            </form>
        </section>
    </main>
</body>
</html>
