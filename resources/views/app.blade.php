<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <title inertia>{{ config('app.name', 'Fynvo') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    {{-- Inter има кирилица (Figtree немаше, па македонскиот текст се прикажуваше со системски фонт) --}}
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&subset=cyrillic,latin&display=swap" rel="stylesheet" />
    <style>
        /* Додека се вчитува JavaScript: тенка лента наместо празна бела страница */
        #app:empty { min-height: 100vh; background: #f9fafb; }
        #app:empty::before { content: ''; position: fixed; top: 0; left: 0; height: 2px; width: 40%; background: #2563eb; animation: app-loading 1.2s ease-in-out infinite; }
        @keyframes app-loading { 0% { transform: translateX(-100%); } 100% { transform: translateX(250%); } }
    </style>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    @inertiaHead
</head>
<body class="font-sans antialiased">
    @inertia
</body>
</html>
