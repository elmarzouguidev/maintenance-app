<!DOCTYPE html>
{{--
    Error pages (401, 403, 404, 419, 429, 500, 503) on the UI kit: the guest page structure as a
    standalone document, like the maintenance page. CSS only (resources/css/ui-kit.css) and the
    inline theme script (light / dark), no app JavaScript and no session, so it renders even
    when the app is failing.
    Sections: title, code, message, and optionally details (below the message) and actions.
--}}
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">

    <title>@yield('title') - {{ config('brand.name') }}</title>

    @include('layouts.partials.theme-head')
    @include('layouts.partials.favicon')

    @vite(['resources/css/ui-kit.css'])
</head>

<body class="admin-body flex min-h-screen flex-col font-sans">
    <main class="flex flex-1 items-center justify-center px-4 py-10">
        <div class="w-full max-w-md">
            <div class="admin-card space-y-6 p-6 sm:p-8">
                <x-admin.guest-heading :eyebrow="'Erreur '.trim($__env->yieldContent('code'))" :title="trim($__env->yieldContent('title'))"
                    :description="trim($__env->yieldContent('message'))" />

                @yield('details')

                @hasSection('actions')
                    <div class="flex flex-col gap-3 sm:flex-row sm:justify-center">
                        @yield('actions')
                    </div>
                @endif
            </div>
        </div>
    </main>

    <footer class="border-t border-line bg-surface">
        <div class="flex flex-col items-center justify-between gap-2 px-6 py-4 text-caption text-fg-muted sm:flex-row">
            <p>
                &copy; {{ date('Y') }}
                <span class="font-semibold text-fg">{{ config('brand.name') }}</span>
                <span class="tabular-nums">{{ config('brand.version') }}</span>
            </p>
            <p>
                Développé par
                <a href="{{ config('brand.vendor.url') }}" target="_blank" rel="noopener" class="font-semibold text-fg hover:underline">{{ config('brand.vendor.name') }}</a>
            </p>
        </div>
    </footer>
</body>

</html>
