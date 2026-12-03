<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ filled($title ?? null) ? $title.' - '.setting('site_name') : setting('site_name') }}</title>

@include('partials.site-icon')

@fonts

{{-- Applies the stored theme before first paint; mirrors the BlatUI theme store. --}}
<script>
    (() => {
        const mode = localStorage.getItem('theme:mode') ?? 'system';
        const dark = mode === 'dark' || (mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', dark);
    })();
</script>

@vite(['resources/css/app.css', 'resources/js/app.js'])
