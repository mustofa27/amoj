<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark h-full bg-slate-950 text-slate-100" data-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name', 'AMOJ') }}</title>
        <script>
            (function () {
                try {
                    var saved = window.localStorage.getItem('amoj:theme');
                    var theme = saved === 'light' || saved === 'dark' ? saved : 'dark';
                    var root = document.documentElement;
                    root.dataset.theme = theme;
                    root.classList.toggle('dark', theme === 'dark');
                    root.classList.toggle('light', theme === 'light');
                    root.style.colorScheme = theme;
                } catch (e) {}
            })();
        </script>
        @routes
        @vite(['resources/css/app.css', 'resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="h-full font-sans antialiased selection:bg-indigo-500/30 selection:text-indigo-200">
        @inertia
    </body>
</html>
