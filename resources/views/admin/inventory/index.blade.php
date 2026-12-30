@extends('layouts.app')

@section('title', 'Kelola inventaris')

@section('content')
    <div class="mb-7">
        <p class="text-sm font-semibold text-indigo-700">Administrasi</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Inventaris</h1>
        <p class="mt-2 text-slate-600">Kelola kategori, jenis alat, dan unit fisik. Unit mendapat QR token unik saat dibuat.</p>
    </div>

    <section id="categories" class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4">
            <h2 class="text-xl font-bold">Kategori</h2>
            <p class="mt-1 text-sm text-slate-500">Nonaktifkan kategori untuk menyembunyikannya tanpa menghapus riwayat inventaris.</p>
        </div>
        <form method="POST" action="{{ route('admin.categories.store') }}" class="mb-5 grid gap-3 sm:grid-cols-[1fr_2fr_auto_auto]">
            @csrf
            <label class="text-sm font-medium">Nama kategori
                <input name="name" required maxlength="50" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="text-sm font-medium">Deskripsi
                <input name="description" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex items-end gap-2 pb-2 text-sm">
                <input type="checkbox" name="active" value="1" checked class="size-4 rounded border-slate-300 text-indigo-600">
                Aktif
            </label>
            <button type="submit" class="self-end rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Tambah</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[36rem] text-left text-sm">
                <thead class="border-y border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="py-2.5 pr-3">Nama</th><th class="py-2.5 pr-3">Deskripsi</th><th class="py-2.5 pr-3">Status</th><th class="py-2.5">Simpan</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($categories as $category)
                        <tr>
                            <td colspan="4" class="py-3">
                                <form method="POST" action="{{ route('admin.categories.update', $category) }}" class="grid gap-3 sm:grid-cols-[1fr_2fr_auto_auto] sm:items-center">
                                    @csrf
                                    @method('PATCH')
                                    <label class="sr-only" for="category-name-{{ $category->id }}">Nama kategori</label>
                                    <input id="category-name-{{ $category->id }}" name="name" value="{{ $category->name }}" required maxlength="50" class="rounded-lg border border-slate-300 px-3 py-2">
                                    <label class="sr-only" for="category-description-{{ $category->id }}">Deskripsi kategori</label>
                                    <input id="category-description-{{ $category->id }}" name="description" value="{{ $category->description }}" class="rounded-lg border border-slate-300 px-3 py-2">
                                    <label class="flex items-center gap-2 whitespace-nowrap">
                                        <input type="hidden" name="active" value="0">
                                        <input type="checkbox" name="active" value="1" @checked($category->active) class="size-4 rounded border-slate-300 text-indigo-600">
                                        {{ $category->active ? 'Aktif' : 'Nonaktif' }}
                                    </label>
                                    <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 font-semibold hover:bg-slate-50">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-5 text-center text-slate-500">Belum ada kategori.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $categories->links() }}</div>
    </section>

    <section id="assets" class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4">
            <h2 class="text-xl font-bold">Master alat</h2>
            <p class="mt-1 text-sm text-slate-500">Master alat mengelompokkan unit fisik dengan tipe yang sama.</p>
        </div>
        <form method="POST" action="{{ route('admin.assets.store') }}" class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_2fr_auto_auto]">
            @csrf
            <label class="text-sm font-medium">Kategori
                <select name="category_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal">
                    <option value="">Pilih kategori</option>
                    @foreach ($activeCategories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium">Nama alat
                <input name="name" required maxlength="100" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="text-sm font-medium">Deskripsi
                <input name="description" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex items-end gap-2 pb-2 text-sm">
                <input type="checkbox" name="active" value="1" checked class="size-4 rounded border-slate-300 text-indigo-600">
                Aktif
            </label>
            <button type="submit" class="self-end rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Tambah</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[46rem] text-left text-sm">
                <thead class="border-y border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="py-2.5 pr-3">Nama alat</th><th class="py-2.5 pr-3">Kategori</th><th class="py-2.5 pr-3">Deskripsi</th><th class="py-2.5 pr-3">Status</th><th class="py-2.5">Simpan</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($assets as $asset)
                        <tr>
                            <td colspan="5" class="py-3">
                                <form method="POST" action="{{ route('admin.assets.update', $asset) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1.5fr_auto_auto] lg:items-center">
                                    @csrf
                                    @method('PATCH')
                                    <label class="sr-only" for="asset-name-{{ $asset->id }}">Nama alat</label>
                                    <input id="asset-name-{{ $asset->id }}" name="name" value="{{ $asset->name }}" required maxlength="100" class="rounded-lg border border-slate-300 px-3 py-2">
                                    <label class="sr-only" for="asset-category-{{ $asset->id }}">Kategori</label>
                                    <select id="asset-category-{{ $asset->id }}" name="category_id" required class="rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        @foreach ($allCategories as $category)
                                            <option value="{{ $category->id }}" @selected($asset->category_id === $category->id)>{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                    <label class="sr-only" for="asset-description-{{ $asset->id }}">Deskripsi alat</label>
                                    <input id="asset-description-{{ $asset->id }}" name="description" value="{{ $asset->description }}" class="rounded-lg border border-slate-300 px-3 py-2">
                                    <label class="flex items-center gap-2 whitespace-nowrap">
                                        <input type="hidden" name="active" value="0">
                                        <input type="checkbox" name="active" value="1" @checked($asset->active) class="size-4 rounded border-slate-300 text-indigo-600">
                                        {{ $asset->active ? 'Aktif' : 'Nonaktif' }}
                                    </label>
                                    <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 font-semibold hover:bg-slate-50">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-5 text-center text-slate-500">Belum ada master alat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $assets->links() }}</div>
    </section>

    <section id="units" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4">
            <h2 class="text-xl font-bold">Unit fisik</h2>
            <p class="mt-1 text-sm text-slate-500">Setiap unit memiliki kode inventaris dan token QR unik. Unit aktif yang dipinjam tidak dapat dikoreksi.</p>
        </div>
    <form method="GET" action="{{ route('admin.inventory.index') }}#units" class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <label for="unit-search" class="text-sm font-medium">Cari kode atau nama alat
            <input id="unit-search" name="search" value="{{ $search }}" maxlength="100" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal" placeholder="Contoh: PC-001">
        </label>
        <label for="unit-category-filter" class="text-sm font-medium">Kategori
            <select id="unit-category-filter" name="category_id" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal">
                <option value="">Semua kategori</option>
                @foreach ($allCategories as $category)
                    <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label for="unit-asset-filter" class="text-sm font-medium">Master alat
            <select id="unit-asset-filter" name="asset_id" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal">
                <option value="">Semua alat</option>
                @foreach ($allAssets as $asset)
                    <option value="{{ $asset->id }}" @selected((string) ($filters['asset_id'] ?? '') === (string) $asset->id)>{{ $asset->name }}</option>
                @endforeach
            </select>
        </label>
        <label for="unit-status-filter" class="text-sm font-medium">Status
            <select id="unit-status-filter" name="status" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal">
                <option value="">Semua status</option>
                @foreach (['tersedia' => 'Tersedia', 'dipinjam' => 'Dipinjam', 'nonaktif' => 'Nonaktif'] as $statusValue => $statusLabel)
                    <option value="{{ $statusValue }}" @selected(($filters['status'] ?? '') === $statusValue)>{{ $statusLabel }}</option>
                @endforeach
            </select>
        </label>
        <label for="unit-condition-filter" class="text-sm font-medium">Kondisi
            <select id="unit-condition-filter" name="condition" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal">
                <option value="">Semua kondisi</option>
                @foreach (['baik' => 'Baik', 'rusak' => 'Rusak', 'hilang' => 'Hilang'] as $conditionValue => $conditionLabel)
                    <option value="{{ $conditionValue }}" @selected(($filters['condition'] ?? '') === $conditionValue)>{{ $conditionLabel }}</option>
                @endforeach
            </select>
        </label>
        <div class="flex items-end gap-2 lg:col-span-5">
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Terapkan filter</button>
            @if ($search !== '' || filled($filters['category_id'] ?? null) || filled($filters['asset_id'] ?? null) || filled($filters['status'] ?? null) || filled($filters['condition'] ?? null))
                <a href="{{ route('admin.inventory.index') }}#units" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Hapus filter</a>
            @endif
        </div>
    </form>
        <form method="POST" action="{{ route('admin.units.store') }}" class="mb-5 grid gap-3 sm:grid-cols-[1fr_1fr_2fr_auto]">
            @csrf
            <label class="text-sm font-medium">Master alat
                <select name="asset_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal">
                    <option value="">Pilih alat</option>
                    @foreach ($activeAssets as $asset)
                        <option value="{{ $asset->id }}">{{ $asset->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium">Kode unit
                <input name="inventory_code" required maxlength="30" placeholder="PC-001" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="text-sm font-medium">Catatan
                <input name="notes" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <button type="submit" class="self-end rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Tambah unit</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[48rem] text-left text-sm">
                <thead class="border-y border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="py-2.5 pr-3">Kode unit</th><th class="py-2.5 pr-3">Alat</th><th class="py-2.5 pr-3">Kondisi</th><th class="py-2.5 pr-3">Status</th><th class="py-2.5">Perbarui</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($units as $unit)
                        <tr>
                            <td colspan="5" class="py-3">
                                <form method="POST" action="{{ route('admin.units.update', $unit) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1.5fr_auto] lg:items-center">
                                    @csrf
                                    @method('PATCH')
                                    <div>
                                        <span class="block font-semibold">{{ $unit->inventory_code }}</span>
                                        <span class="block max-w-48 truncate text-xs text-slate-500" title="{{ $unit->qr_token }}">QR token tersimpan</span>
                                    </div>
                                    <span class="text-slate-600">{{ $unit->asset->name }}</span>
                                    <label class="sr-only" for="unit-condition-{{ $unit->id }}">Kondisi unit</label>
                                    <select id="unit-condition-{{ $unit->id }}" name="condition" class="rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        @foreach (['baik' => 'Baik', 'rusak' => 'Rusak', 'hilang' => 'Hilang'] as $condition => $label)
                                            <option value="{{ $condition }}" @selected($unit->condition === $condition)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <label class="sr-only" for="unit-status-{{ $unit->id }}">Status unit</label>
                                    <select id="unit-status-{{ $unit->id }}" name="status" class="rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        <option value="tersedia" @selected($unit->status === 'tersedia')>Tersedia</option>
                                        <option value="nonaktif" @selected($unit->status === 'nonaktif')>Nonaktif</option>
                                        @if ($unit->status === 'dipinjam')
                                            <option value="dipinjam" selected>Dipinjam</option>
                                        @endif
                                    </select>
                                    <label class="sr-only" for="unit-notes-{{ $unit->id }}">Catatan unit</label>
                                    <input id="unit-notes-{{ $unit->id }}" name="notes" value="{{ $unit->notes }}" placeholder="Catatan" class="rounded-lg border border-slate-300 px-3 py-2">
                                    <button type="submit" @disabled($unit->status === 'dipinjam') class="rounded-lg border border-slate-300 px-3 py-2 font-semibold hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-5 text-center text-slate-500">Belum ada unit fisik.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $units->links() }}</div>
    </section>
@endsection