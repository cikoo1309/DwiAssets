@extends('layouts.app')

@section('title', 'Verifikasi pengembalian')

@section('content')
    <section class="mb-6">
        <p class="text-sm font-semibold text-indigo-700">Petugas</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Pengembalian menunggu verifikasi</h1>
        <p class="mt-2 text-slate-600">Cocokkan ulang semua unit dalam batch dan catat kondisi fisiknya.</p>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        @forelse ($returnBatches as $returnBatch)
            <a href="{{ route('staff.returns.show', $returnBatch) }}" class="block border-b border-slate-100 p-5 last:border-0 hover:bg-slate-50">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-semibold">Batch #{{ $returnBatch->id }} · {{ $returnBatch->loan->borrower->name }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ $returnBatch->items->map(fn ($item) => $item->loanUnit->assetUnit->inventory_code)->join(', ') }}</p>
                    </div>
                    <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">Menunggu verifikasi</span>
                </div>
                <p class="mt-3 text-xs text-slate-500">{{ $returnBatch->requested_at->format('d M Y H:i') }} · Peminjaman #{{ $returnBatch->loan_id }}</p>
            </a>
        @empty
            <p class="p-8 text-center text-sm text-slate-500">Tidak ada pengembalian yang menunggu verifikasi.</p>
        @endforelse
    </section>
    <div class="mt-6">{{ $returnBatches->links() }}</div>
@endsection
