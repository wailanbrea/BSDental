<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50" data-theme="{{ \App\Core\Support\ClinicTheme::normalize(app(\App\Platform\Tenancy\TenantContext::class)->current()?->settings['theme'] ?? null) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name', 'BSDental') }}</title>


        @vite(['resources/css/app.css', 'resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="h-full font-sans antialiased text-slate-900 bg-[#F8FAFC]">
        @inertia
    </body>
</html>
