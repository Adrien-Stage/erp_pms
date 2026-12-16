<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <x-favicon />
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Wetchah ERP</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    </head>
    <body class="antialiased bg-white text-[#121316] font-body">
        <main class="flex min-h-screen items-center justify-center bg-[#FAFAFA] px-6">
            <div class="rounded-xl border border-[#E4E4E7] bg-white px-8 py-10 text-center max-w-sm w-full">
                <x-brand class="mx-auto h-12" />
                <p class="mt-5 text-sm text-[#52525B]">Console d'orchestration des établissements.</p>
                <a href="{{ route('login') }}"
                   class="mt-6 inline-flex w-full items-center justify-center rounded-lg bg-[#121316] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#7122FA]">
                    Accéder à l'administration
                </a>
            </div>
        </main>
    </body>
</html>
