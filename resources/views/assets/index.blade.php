<div>
    <!-- I have not failed. I've just found 10,000 ways that won't work. - Thomas Edison -->
</div>
@extends('layouts.app')

@section('title', 'Katalog alat')

@section('content')
    <section class="mb-7">
        <p class="text-sm font-semibold text-indigo-700">Inventaris sekolah</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Katalog alat</h1>
        <p class="mt-2 text-slate-600">Ketersediaan dihitung dari unit fisik berkondisi baik yang siap dipinjam.</p>
    </section>

    <form method="GET" action="{{ route('assets.index') }}" class="mb-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-[1fr_15rem_auto]">
        <div>
            <label for="search" class="sr-only">Cari alat</label>
            <input id="search" name="search" type="search" value="{{ request('search') }}" placeholder="Cari nama alat"
                class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
        </div>
        <div>
            <label for="category" class="sr-only">Kategori</label>
            <select id="category" name="category" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">Terapkan filter</button>
    </form>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[38rem] text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3.5">Nama alat</th>
                        <th scope="col" class="px-5 py-3.5">Kategori</th>
                        <th scope="col" class="px-5 py-3.5">Deskripsi</th>
                        <th scope="col" class="px-5 py-3.5 text-right">Tersedia</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($assets as $asset)
                        <tr class="align-top">
                            <td class="px-5 py-4 font-semibold text-slate-900">{{ $asset->name }}</td>
                            <td class="px-5 py-4 text-slate-600">{{ $asset->category->name }}</td>
                            <td class="max-w-lg px-5 py-4 text-slate-600">{{ $asset->description ?: '—' }}</td>
                            <td class="px-5 py-4 text-right">
                                <span class="inline-flex min-w-10 justify-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $asset->available_units_count > 0 ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $asset->available_units_count }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-12 text-center">
                                <p class="font-semibold text-slate-700">Belum ada alat yang cocok</p>
                                <p class="mt-1 text-sm text-slate-500">Coba ubah kata pencarian atau filter kategori.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($assets->hasPages())
            <div class="border-t border-slate-200 px-5 py-4">{{ $assets->links() }}</div>
        @endif
    </div>
@endsection
