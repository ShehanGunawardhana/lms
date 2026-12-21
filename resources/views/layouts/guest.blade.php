<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? __('Sign In') }} - {{ config('app.name', 'EduPortal') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full font-sans antialiased text-slate-800 flex flex-col justify-center py-8 sm:py-12 px-4 sm:px-6 lg:px-8 overflow-x-hidden bg-gradient-to-br from-slate-50 via-brand-50/20 to-slate-100">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:px-4 focus:py-2.5 focus:rounded-xl focus:bg-brand-700 focus:text-white focus:text-sm focus:font-bold focus:shadow-lg">
        {{ __('Skip to main content') }}
    </a>

    <header class="sm:mx-auto sm:w-full sm:max-w-md text-center">
        <!-- Logo -->
        <a href="{{ url('/') }}" aria-label="{{ config('app.name', 'EduPortal') }} {{ __('Homepage') }}" class="inline-flex items-center space-x-3 group mb-4">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-brand-600 via-brand-500 to-accent-500 flex items-center justify-center text-white shadow-lg shadow-brand-500/25 group-hover:scale-105 transition-transform duration-200" aria-hidden="true">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/>
                </svg>
            </div>
        </a>
        <h1 class="text-2xl font-black tracking-tight text-slate-900">
            {{ $heading ?? __('Welcome to EduPortal') }}
        </h1>
        <p class="mt-1.5 text-sm text-slate-600">
            {{ $subheading ?? __('Institute & Nursery Learning Portal') }}
        </p>
    </header>

    <main id="main-content" tabindex="-1" class="mt-8 sm:mx-auto sm:w-full sm:max-w-md focus:outline-none">
        <div class="bg-white py-8 px-5 shadow-xl shadow-slate-200/50 rounded-2xl sm:px-10 border border-slate-200/80">
            @if (session('warning'))
                <div role="alert" class="mb-5 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs font-semibold text-amber-900">
                    {{ session('warning') }}
                </div>
            @endif
            {{ $slot ?? '' }}
            @yield('content')
        </div>

        <div class="mt-6 text-center text-xs text-slate-600">
            <a href="{{ url('/') }}" class="text-brand-700 hover:text-brand-800 font-medium hover:underline inline-flex items-center min-h-[44px] px-2">
                <svg class="w-3.5 h-3.5 mr-1" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                {{ __('Back to Homepage') }}
            </a>
        </div>
    </main>

    @livewireScripts
    <script>
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                window.location.reload();
            }
        });
    </script>
</body>
</html>
