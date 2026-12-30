@extends('layouts.app')

@section('title', 'Ajukan peminjaman')

@section('content')
    <section class="mb-6">
        <a href="{{ route('borrower.loans.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">← Peminjaman saya</a>
        <h1 class="mt-3 text-3xl font-bold tracking-tight">Ajukan peminjaman</h1>
        <p class="mt-2 text-slate-600">Pengajuan tidak mereservasi unit. Serah terima perlu diproses petugas pada hari yang sama.</p>
    </section>

    <form method="POST" action="{{ route('borrower.loans.store') }}" class="space-y-6">
        @csrf
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <label for="due_date" class="block text-sm font-semibold">Tanggal rencana kembali</label>
            <input id="due_date" name="due_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('due_date', today()->toDateString()) }}" required class="mt-2 block w-full max-w-sm rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-bold">Alat dan jumlah</h2>
                <p class="mt-1 text-sm text-slate-500">Masukkan jumlah lebih dari nol untuk alat yang dibutuhkan.</p>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($assets as $asset)
                    <div class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                        <div>
                            <p class="font-semibold">{{ $asset->name }}</p>
                            <p class="mt-1 text-sm text-slate-500">{{ $asset->category->name }} · {{ $asset->available_units_count }} unit tersedia dan berkondisi baik</p>
                        </div>
                        <label class="text-sm">
                            <span class="sr-only">Jumlah {{ $asset->name }}</span>
                            <input name="items[{{ $asset->id }}]" type="number" min="0" max="{{ $asset->available_units_count }}" value="{{ old("items.{$asset->id}", 0) }}" class="w-24 rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </label>
                    </div>
                @empty
                    <p class="p-6 text-sm text-slate-500">Belum ada alat aktif untuk dipinjam.</p>
                @endforelse
            </div>
        </section>

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Kirim pengajuan</button>
            <a href="{{ route('borrower.loans.index') }}" class="rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
        </div>
    </form>
@endsection
