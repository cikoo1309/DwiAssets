@extends('layouts.app')

@section('title', 'Pengajuan peminjaman')

@section('content')
    <section class="mb-6">
        <p class="text-sm font-semibold text-indigo-700">Petugas</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Pengajuan peminjaman</h1>
        <p class="mt-2 text-slate-600">Serah terima atau tolak pengajuan pada hari yang sama.</p>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        @forelse ($loans as $loan)
            <a href="{{ route('staff.loans.show', $loan) }}" class="block border-b border-slate-100 p-5 last:border-0 hover:bg-slate-50">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-semibold">#{{ $loan->id }} · {{ $loan->borrower->name }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ $loan->items->map(fn ($item) => $item->asset->name.' × '.$item->quantity)->join(', ') }}</p>
                    </div>
                    <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">Diajukan</span>
                </div>
                <p class="mt-3 text-xs text-slate-500">Waktu pengajuan {{ $loan->requested_at->format('d M Y H:i') }} · Rencana kembali {{ $loan->due_date->format('d M Y') }}</p>
            </a>
        @empty
            <p class="p-8 text-center text-sm text-slate-500">Tidak ada pengajuan yang menunggu proses.</p>
        @endforelse
    </section>
    <div class="mt-6">{{ $loans->links() }}</div>
@endsection
