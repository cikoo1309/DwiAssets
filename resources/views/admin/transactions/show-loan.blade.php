@extends('layouts.app')

@section('title', 'Detail peminjaman')

@section('content')
    <section class="mb-6">
        <a href="{{ route('admin.transactions.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">← Semua transaksi</a>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-indigo-700">Peminjam: {{ $loan->borrower->name }} ({{ $loan->borrower->username }})</p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight">Peminjaman #{{ $loan->id }}</h1>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700">{{ str_replace('_', ' ', ucfirst($loan->status)) }}</span>
        </div>
        <dl class="mt-3 grid gap-2 text-sm text-slate-600 sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="font-semibold text-slate-700">Diajukan</dt><dd>{{ $loan->requested_at->format('d M Y H:i') }}</dd></div>
            <div><dt class="font-semibold text-slate-700">Tanggal pinjam</dt><dd>{{ $loan->loan_date?->format('d M Y') ?? 'Belum diserahkan' }}</dd></div>
            <div><dt class="font-semibold text-slate-700">Rencana kembali</dt><dd>{{ $loan->due_date->format('d M Y') }}</dd></div>
            <div><dt class="font-semibold text-slate-700">Petugas</dt><dd>{{ $loan->staff?->name ?? 'Belum ditentukan' }}</dd></div>
        </dl>
        @if ($loan->rejection_reason)
            <p class="mt-3 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">Alasan penolakan: {{ $loan->rejection_reason }}</p>
        @endif
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold">Alat dan unit</h2></div>
        @foreach ($loan->items as $item)
            <div class="border-b border-slate-100 p-5 last:border-0">
                <div class="flex flex-wrap justify-between gap-2">
                    <p class="font-semibold">{{ $item->asset->name }}</p>
                    <p class="text-sm text-slate-500">{{ $item->quantity }} unit diminta</p>
                </div>
                <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                    @forelse ($item->units as $unit)
                        <li class="rounded-lg bg-slate-50 px-3 py-2 text-sm">
                            <span class="font-medium">{{ $unit->assetUnit->inventory_code }}</span>
                            <span class="text-slate-500">· {{ str_replace('_', ' ', ucfirst($unit->status)) }}</span>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">Belum ada unit yang diserahkan.</li>
                    @endforelse
                </ul>
            </div>
        @endforeach
    </section>

    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-xl font-bold">Riwayat pengembalian</h2>
        <div class="mt-4 grid gap-3">
            @forelse ($loan->returns as $returnBatch)
                <a href="{{ route('admin.returns.show', $returnBatch) }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 p-4 hover:bg-slate-50">
                    <span class="font-semibold text-indigo-700">Batch #{{ $returnBatch->id }}</span>
                    <span class="text-sm text-slate-600">{{ str_replace('_', ' ', ucfirst($returnBatch->status)) }} · {{ $returnBatch->requested_at->format('d M Y H:i') }}</span>
                </a>
            @empty
                <p class="text-sm text-slate-500">Belum ada pengajuan pengembalian.</p>
            @endforelse
        </div>
    </section>
@endsection
