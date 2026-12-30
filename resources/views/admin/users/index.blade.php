@extends('layouts.app')

@section('title', 'Pengguna')

@section('content')
    @php
        $roleLabels = [
            'admin' => 'Admin',
            'petugas' => 'Petugas',
            'peminjam' => 'Peminjam',
        ];
    @endphp

    <div class="mb-7">
        <p class="text-sm font-semibold text-indigo-700">Administrasi</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Pengguna</h1>
        <p class="mt-2 text-slate-600">Kelola akun dan hak akses. Akun dengan riwayat tetap disimpan dan dinonaktifkan, bukan dihapus.</p>
    </div>

    <section class="mb-7 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold">Tambah pengguna</h2>
        <form method="POST" action="{{ route('admin.users.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @csrf
            <div>
                <label for="new-name" class="mb-1 block text-sm font-medium">Nama</label>
                <input id="new-name" name="name" value="{{ old('name') }}" required maxlength="100" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
            </div>
            <div>
                <label for="new-username" class="mb-1 block text-sm font-medium">Username</label>
                <input id="new-username" name="username" value="{{ old('username') }}" required maxlength="50" autocomplete="off" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
            </div>
            <div>
                <label for="new-role" class="mb-1 block text-sm font-medium">Role</label>
                <select id="new-role" name="role" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
                    @foreach ($roleLabels as $role => $label)
                        <option value="{{ $role }}" @selected(old('role', 'peminjam') === $role)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="new-group" class="mb-1 block text-sm font-medium">Kelompok <span class="font-normal text-slate-500">(opsional)</span></label>
                <input id="new-group" name="kelompok" value="{{ old('kelompok') }}" maxlength="30" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
            </div>
            <div>
                <label for="new-password" class="mb-1 block text-sm font-medium">Password awal</label>
                <input id="new-password" name="password" type="password" required minlength="8" autocomplete="new-password" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
            </div>
            <div>
                <label for="new-password-confirmation" class="mb-1 block text-sm font-medium">Konfirmasi password</label>
                <input id="new-password-confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Tambah pengguna</button>
            </div>
        </form>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[54rem] text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3.5">Pengguna</th>
                        <th scope="col" class="px-5 py-3.5">Username</th>
                        <th scope="col" class="px-5 py-3.5">Role</th>
                        <th scope="col" class="px-5 py-3.5">Status</th>
                        <th scope="col" class="px-5 py-3.5">Kelola</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($users as $user)
                        <tr class="align-top">
                            <td class="px-5 py-4">
                                <span class="font-semibold text-slate-900">{{ $user->name }}</span>
                                @if ($user->kelompok)
                                    <span class="mt-1 block text-xs text-slate-500">{{ $user->kelompok }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-slate-600">{{ $user->username }}</td>
                            <td class="px-5 py-4 text-slate-600">{{ $roleLabels[$user->role] }}</td>
                            <td class="px-5 py-4">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $user->status === 'aktif' ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ ucfirst($user->status) }}
                                </span>
                            </td>
                            <td class="px-5 py-4">
                                <details class="min-w-60">
                                    <summary class="cursor-pointer font-semibold text-indigo-700 hover:text-indigo-900">Ubah data</summary>
                                    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="mt-3 grid gap-3">
                                        @csrf
                                        @method('PATCH')
                                        <label class="text-xs font-medium text-slate-600">
                                            Nama
                                            <input name="name" value="{{ $user->name }}" required maxlength="100" class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm text-slate-900">
                                        </label>
                                        <label class="text-xs font-medium text-slate-600">
                                            Username
                                            <input name="username" value="{{ $user->username }}" required maxlength="50" class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm text-slate-900">
                                        </label>
                                        <label class="text-xs font-medium text-slate-600">
                                            Role
                                            <select name="role" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-sm text-slate-900">
                                                @foreach ($roleLabels as $role => $label)
                                                    <option value="{{ $role }}" @selected($user->role === $role)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="text-xs font-medium text-slate-600">
                                            Kelompok
                                            <input name="kelompok" value="{{ $user->kelompok }}" maxlength="30" class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm text-slate-900">
                                        </label>
                                        <label class="text-xs font-medium text-slate-600">
                                            Password baru <span class="font-normal">(kosongkan jika tidak diubah)</span>
                                            <input name="password" type="password" minlength="8" autocomplete="new-password" class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm text-slate-900">
                                        </label>
                                        <label class="text-xs font-medium text-slate-600">
                                            Konfirmasi password baru
                                            <input name="password_confirmation" type="password" minlength="8" autocomplete="new-password" class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm text-slate-900">
                                        </label>
                                        <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Simpan perubahan</button>
                                    </form>
                                    <form method="POST" action="{{ route($user->status === 'aktif' ? 'admin.users.deactivate' : 'admin.users.activate', $user) }}" class="mt-2">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                            {{ $user->status === 'aktif' ? 'Nonaktifkan akun' : 'Aktifkan akun' }}
                                        </button>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Belum ada pengguna.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-5 py-4">{{ $users->links() }}</div>
    </section>
@endsection