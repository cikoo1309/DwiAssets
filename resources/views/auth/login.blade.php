<div>
    <!-- You must be the change you wish to see in the world. - Mahatma Gandhi -->
</div>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk · DwiAssets</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <main class="grid min-h-screen place-items-center px-4 py-12">
        <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
            <div class="mb-8 flex items-center gap-3">
                <span class="grid size-11 place-items-center rounded-xl bg-indigo-600 text-xl font-bold text-white">D</span>
                <div>
                    <h1 class="text-xl font-bold tracking-tight">DwiAssets</h1>
                    <p class="text-sm text-slate-500">Sistem peminjaman perangkat IT</p>
                </div>
            </div>

            <div class="mb-6">
                <h2 class="text-2xl font-bold tracking-tight">Selamat datang</h2>
                <p class="mt-1 text-sm text-slate-600">Masuk menggunakan akun sekolah Anda.</p>
            </div>

            <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
                @csrf
                <div>
                    <label for="username" class="mb-1.5 block text-sm font-semibold text-slate-700">Username</label>
                    <input id="username" name="username" type="text" value="{{ old('username') }}" required autofocus autocomplete="username"
                        class="w-full rounded-xl border border-slate-300 px-3.5 py-3 text-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100 @error('username') border-rose-400 @enderror">
                    @error('username')
                        <p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-700">Password</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                        class="w-full rounded-xl border border-slate-300 px-3.5 py-3 text-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100 @error('username') border-rose-400 @enderror">
                </div>

                <label class="flex items-center gap-2 text-sm text-slate-600">
                    <input type="checkbox" name="remember" value="1" class="size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    Ingat saya
                </label>

                <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-3 font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-200">
                    Masuk
                </button>
            </form>

            <p class="mt-6 text-center text-xs leading-5 text-slate-500">Akses hanya untuk pengguna yang telah didaftarkan oleh administrator.</p>
        </section>
    </main>
</body>
</html>
