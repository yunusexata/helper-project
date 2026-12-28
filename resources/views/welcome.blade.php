<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Portal Operasional Petugas | PT Sumber Rezeki Exata Indonesia</title>

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-200 antialiased flex flex-col justify-between">
    
    @unless(auth()->check() && auth()->user()->hasRole('Helper'))
        <!-- Top Navigation Header -->
        <header class="border-b border-slate-200/80 dark:border-slate-800/80 bg-white/95 dark:bg-slate-900/95 backdrop-blur sticky top-0 z-50">
            <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 h-14 sm:h-16 flex items-center justify-between">
                <!-- Brand Logo & Name (Adaptive text on mobile) -->
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 sm:gap-3">
                    <div class="size-8 sm:size-9 rounded-xl bg-blue-600 flex items-center justify-center text-white shadow-xs font-black text-base sm:text-lg shrink-0">
                        E
                    </div>
                    <div class="leading-tight">
                        <!-- Mobile View Name -->
                        <span class="text-xs font-black tracking-tight text-slate-900 dark:text-white block sm:hidden">
                            EXATA INDONESIA
                        </span>
                        <span class="text-[9px] font-semibold text-slate-500 dark:text-slate-400 block sm:hidden">
                            Monitoring Portal
                        </span>

                        <!-- Desktop View Name -->
                        <span class="hidden sm:block text-sm font-extrabold tracking-tight text-slate-900 dark:text-white">
                            PT SUMBER REZEKI EXATA INDONESIA
                        </span>
                        <span class="hidden sm:block text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                            Helper Management System
                        </span>
                    </div>
                </a>

                <!-- Right Action / Auth Status -->
                <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                    @auth
                        <div class="hidden sm:flex flex-col text-right">
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-200">{{ auth()->user()->name }}</span>
                            <span class="text-[10px] text-slate-400 font-medium">{{ auth()->user()->roles->first()?->name ?? 'User' }}</span>
                        </div>
                        {{-- <a href="{{ route('dashboard') }}" 
                            class="inline-flex items-center gap-1 px-3 py-1.5 sm:px-4 sm:py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white shadow-xs transition"> --}}
                            {{-- <span class="material-symbols-outlined text-sm">dashboard</span> --}}
                            {{-- <span class="hidden sm:inline">Buka</span> <span>Dashboard</span> --}}
                        {{-- </a> --}}
                    @else
                        <a href="{{ route('login') }}" 
                            class="inline-flex items-center gap-1 px-3 py-1.5 sm:px-4 sm:py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white shadow-xs transition whitespace-nowrap">
                            <span class="material-symbols-outlined text-sm">login</span>
                            <span class="inline sm:hidden">Masuk</span>
                            <span class="hidden sm:inline">Masuk ke Portal</span>
                        </a>
                    @endauth
                </div>
            </div>
        </header>
    @endunless

    @unless(auth()->check() && auth()->user()->hasRole('Staff'))
        <!-- Main Content Area -->
        <main class="flex-grow py-5 sm:py-8 md:py-12">
            <div class="max-w-6xl mx-auto px-2 sm:px-6 lg:px-8 space-y-6 sm:space-y-10">

                <!-- Live Monitoring Dashboard Component -->
                <div class="w-full">
                    <livewire:dashboard />
                </div>

            </div>
        </main>
    @endunless

    <!-- Institutional Footer -->
    <footer class="border-t border-slate-200/80 dark:border-slate-800/80 bg-white dark:bg-slate-900 py-4 sm:py-6">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-2 sm:gap-3 text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 text-center sm:text-left">
            <div>
                © {{ date('Y') }} PT Sumber Rezeki Exata Indonesia. Seluruh hak cipta dilindungi.
            </div>
            <div class="flex items-center gap-3">
                <span class="text-[10px] sm:text-[11px] text-slate-400">Server: WIB (Asia/Jakarta)</span>
            </div>
        </div>
    </footer>

    @livewireScripts
</body>
</html>
