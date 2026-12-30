@extends('layouts.app')

@section('title', 'Peminjaman saya')

@section('content')
    <section class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-semibold text-indigo-700">Peminjam</p>
            <h1 class="mt-1 text-3xl font-bold tracking-tight">Peminjaman saya</h1>
            <p class="mt-2 text-slate-600">Lihat status pengajuan, unit yang dipinjam, dan pengembalian.</p>
        </div>
        <a href="{{ route('borrower.loans.create') }}" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Ajukan peminjaman</a>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        @forelse ($loans as $loan)
            <a href="{{ route('borrower.loans.show', $loan) }}" class="block border-b border-slate-100 p-5 last:border-0 hover:bg-slate-50">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-semibold">Pengajuan #{{ $loan->id }}</p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $loan->items->pluck('asset.name')->join(', ') ?: 'Tidak ada rincian alat' }}
                        </p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ str_replace('_', ' ', ucfirst($loan->status)) }}</span>
                </div>
                <p class="mt-3 text-xs text-slate-500">
                    Diajukan {{ $loan->requested_at->format('d M Y H:i') }}
                    · Rencana kembali {{ $loan->due_date->format('d M Y') }}
                </p>
            </a>
        @empty
            <div class="p-8 text-center">
                <p class="font-semibold">Belum ada pengajuan peminjaman.</p>
                <p class="mt-1 text-sm text-slate-500">Buat pengajuan untuk memulai.</p>
            </div>
        @endforelse
    </section>

    <div class="mt-6">{{ $loans->links() }}</div>
@endsection
