<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: #f6f7f9;
            }

            html.dark {
                background-color: #10172a;
            }
        </style>

        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        {{-- Prévia da página inicial no WhatsApp, nas redes e no Google. Fica aqui porque eles não executam o JavaScript do React --}}
        @if ($page['component'] === 'welcome')
            @php($descricao = 'Compartilhe um link e receba reservas a qualquer hora. Seu cliente escolhe o serviço, o profissional e o horário, ou conversa com a Bia, a recepcionista virtual.')
            <meta name="description" content="{{ $descricao }}">
            <link rel="canonical" href="{{ route('home') }}">
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="MarcAI">
            <meta property="og:locale" content="pt_BR">
            <meta property="og:url" content="{{ route('home') }}">
            <meta property="og:title" content="MarcAI: agendamento online para negócios de serviço">
            <meta property="og:description" content="{{ $descricao }}">
            <meta property="og:image" content="{{ asset('images/compartilhar.jpg') }}">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
            <meta property="og:image:alt" content="Seu cliente agenda. Você ganha tempo.">
            <meta name="twitter:card" content="summary_large_image">
        @endif

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
