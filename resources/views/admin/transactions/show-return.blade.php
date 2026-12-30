@extends('layouts.app')

@section('title', 'Detail batch pengembalian')

@section('content')
    <section class="mb-6">
        <a href="{{ route('admin.transactions.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">← Semua transaksi</a>
        <p class="mt-3 text-sm font-semibold text-indigo-700">{{ $returnBatch->loan->borrower->name }} · Peminjaman #{{ $returnBatch->loan_id }}</p>
        <div class="mt-1 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-3xl font-bold tracking-tight">Batch pengembalian #{{ $returnBatch->id }}</h1>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700">{{ str_replace('_', ' ', ucfirst($returnBatch->status)) }}</span>
        </div>
        <dl class="mt-3 grid gap-2 text-sm text-slate-600 sm:grid-cols-3">
            <div><dt class="font-semibold text-slate-700">Diajukan</dt><dd>{{ $returnBatch->requested_at->format('d M Y H:i') }}</dd></div>
            <div><dt class="font-semibold text-slate-700">Diverifikasi</dt><dd>{{ $returnBatch->verified_at?->format('d M Y H:i') ?? 'Belum diverifikasi' }}</dd></div>
            <div><dt class="font-semibold text-slate-700">Petugas</dt><dd>{{ $returnBatch->staff?->name ?? 'Belum ditentukan' }}</dd></div>
        </dl>
        @if ($returnBatch->rejection_reason)
            <p class="mt-3 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">Alasan penolakan: {{ $returnBatch->rejection_reason }}</p>
        @endif
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-xl font-bold">Unit dalam batch</h2>
        <div class="mt-4 grid gap-3">
            @forelse ($returnBatch->items as $returnItem)
                <article class="rounded-xl border border-slate-200 p-4">
                    <div class="flex flex-wrap justify-between gap-2">
                        <div>
                            <p class="font-semibold">{{ $returnItem->loanUnit->assetUnit->inventory_code }}</p>
                            <p class="mt-1 text-sm text-slate-600">{{ $returnItem->loanUnit->loanItem->asset->name }}</p>
                        </div>
                        <p class="text-sm text-slate-600">
                            @if ($returnItem->returned_condition)
                                Kondisi {{ $returnItem->returned_condition }}
                            @else
                                Belum diterima Petugas
                            @endif
                        </p>
                    </div>
                    <dl class="mt-3 grid gap-2 text-xs text-slate-600 sm:grid-cols-2">
                        <div><dt class="font-semibold text-slate-700">Scan peminjam</dt><dd>{{ $returnItem->borrower_scanned_at->format('d M Y H:i') }}</dd></div>
                        <div><dt class="font-semibold text-slate-700">Scan Petugas</dt><dd>{{ $returnItem->staff_scanned_at?->format('d M Y H:i') ?? 'Belum dipindai' }}</dd></div>
                    </dl>
                    @if ($returnItem->actual_return_date)
                        <p class="mt-2 text-sm text-slate-600">
                            Diterima {{ $returnItem->actual_return_date->format('d M Y') }}
                            · {{ $returnItem->late_days }} hari terlambat
                            · denda {{ $returnItem->fine_amount === null ? 'tarif belum ditetapkan' : 'Rp'.number_format($returnItem->fine_amount, 0, ',', '.') }}
                        </p>
                    @endif
                    @if ($returnItem->notes)
                        <p class="mt-2 text-sm text-slate-600">{{ $returnItem->notes }}</p>
                    @endif
                </article>
            @empty
                <p class="text-sm text-slate-500">Batch ini tidak memiliki unit.</p>
            @endforelse
        </div>
    </section>
@endsection
