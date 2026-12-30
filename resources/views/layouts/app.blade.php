<div>
    <!-- Smile, breathe, and go slowly. - Thich Nhat Hanh -->
</div>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'DwiAssets') · DwiAssets</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-3" aria-label="DwiAssets, beranda">
                <span class="grid size-10 place-items-center rounded-xl bg-indigo-600 text-lg font-bold text-white">D</span>
                <span>
                    <span class="block text-lg font-bold tracking-tight">DwiAssets</span>
                    <span class="block text-xs text-slate-500">Inventaris perangkat IT</span>
                </span>
            </a>

            @auth
                <nav class="flex flex-wrap items-center gap-3 text-sm" aria-label="Navigasi utama">
                    <a href="{{ route('dashboard') }}" class="rounded-lg px-3 py-2 font-medium text-slate-700 hover:bg-slate-100">Dashboard</a>
                    <a href="{{ route('assets.index') }}" class="rounded-lg px-3 py-2 font-medium text-slate-700 hover:bg-slate-100">Katalog alat</a>
                    <span class="hidden text-slate-300 sm:inline" aria-hidden="true">|</span>
                    <span class="text-slate-600">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 font-semibold text-slate-700 hover:bg-slate-50">Keluar</button>
                    </form>
                </nav>
            @endauth
        </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                {{ session('status') }}
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
