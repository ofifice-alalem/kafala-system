<!doctype html>
<html lang="ar" dir="rtl" data-visual-theme="modern">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />

        <title inertia>{{ config('app.name', 'منظومة كفالة الأيتام') }}</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link
            href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@300;400;500&family=Cormorant+Garamond:wght@300;400;500&family=Tajawal:wght@400;500;700;800&display=swap"
            rel="stylesheet"
        />

        <script>
            (function () {
                try {
                    var stored = window.localStorage.getItem('kafala_theme');
                    if (stored === 'dark') {
                        document.documentElement.classList.add('dark');
                    } else if (stored === 'light') {
                        document.documentElement.classList.remove('dark');
                    }
                    var visual = window.localStorage.getItem('kafala_visual_theme');
                    if (visual === 'modern' || visual === 'legacy') {
                        document.documentElement.setAttribute('data-visual-theme', visual);
                    }
                } catch (e) {
                    // Safe fallback to Light Editorial
                }
            })();
        </script>

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
