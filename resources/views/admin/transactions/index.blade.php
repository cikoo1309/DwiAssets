@extends('layouts.app')

@section('title', 'Semua transaksi')

@section('content')
    <section class="mb-6">
        <p class="text-sm font-semibold text-indigo-700">Administrasi</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Semua transaksi</h1>
        <p class="mt-2 text-slate-600">Tinjau seluruh peminjaman dan batch pengembalian. Koreksi khusus mengikuti alur yang tersedia dan selalu dicatat.</p>
    </section>

    <section class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold">Peminjaman</h2>
                <p class="mt-1 text-sm text-slate-500">Terbaru lebih dahulu.</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[52rem] text-left text-sm">
                <thead class="border-y border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="py-2.5 pr-3">Transaksi</th>
                        <th class="py-2.5 pr-3">Peminjam</th>
                        <th class="py-2.5 pr-3">Diajukan</th>
                        <th class="py-2.5 pr-3">Rencana kembali</th>
                        <th class="py-2.5 pr-3">Status</th>
                        <th class="py-2.5">Batch</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($loans as $loan)
                        <tr>
                            <td class="py-3 pr-3">
                                <a href="{{ route('admin.transactions.show', $loan) }}" class="font-semibold text-indigo-700 hover:text-indigo-900">Peminjaman #{{ $loan->id }}</a>
                            </td>
                            <td class="py-3 pr-3">{{ $loan->borrower->name }} <span class="text-slate-500">({{ $loan->borrower->username }})</span></td>
                            <td class="py-3 pr-3">{{ $loan->requested_at->format('d M Y H:i') }}</td>
                            <td class="py-3 pr-3">{{ $loan->due_date->format('d M Y') }}</td>
                            <td class="py-3 pr-3">{{ str_replace('_', ' ', ucfirst($loan->status)) }}</td>
                            <td class="py-3">{{ $loan->returns_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-5 text-center text-slate-500">Belum ada peminjaman.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $loans->links() }}</div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4">
            <h2 class="text-xl font-bold">Batch pengembalian</h2>
            <p class="mt-1 text-sm text-slate-500">Setiap batch tetap terhubung ke peminjaman induknya.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[48rem] text-left text-sm">
                <thead class="border-y border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="py-2.5 pr-3">Batch</th>
                        <th class="py-2.5 pr-3">Peminjaman</th>
                        <th class="py-2.5 pr-3">Peminjam</th>
                        <th class="py-2.5 pr-3">Diajukan</th>
                        <th class="py-2.5 pr-3">Status</th>
                        <th class="py-2.5">Unit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($returnBatches as $returnBatch)
                        <tr>
                            <td class="py-3 pr-3">
                                <a href="{{ route('admin.returns.show', $returnBatch) }}" class="font-semibold text-indigo-700 hover:text-indigo-900">Batch #{{ $returnBatch->id }}</a>
                            </td>
                            <td class="py-3 pr-3">
                                <a href="{{ route('admin.transactions.show', $returnBatch->loan) }}" class="font-semibold text-indigo-700 hover:text-indigo-900">#{{ $returnBatch->loan_id }}</a>
                            </td>
                            <td class="py-3 pr-3">{{ $returnBatch->loan->borrower->name }}</td>
                            <td class="py-3 pr-3">{{ $returnBatch->requested_at->format('d M Y H:i') }}</td>
                            <td class="py-3 pr-3">{{ str_replace('_', ' ', ucfirst($returnBatch->status)) }}</td>
                            <td class="py-3">{{ $returnBatch->items_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-5 text-center text-slate-500">Belum ada batch pengembalian.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $returnBatches->links() }}</div>
    </section>
@endsection
