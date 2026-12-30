@extends('layouts.app')

@section('title', 'Pencatatan unit hilang')

@section('content')
    <section class="mb-6">
        <p class="text-sm font-semibold text-indigo-700">Pengecualian peminjaman</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Pencatatan unit hilang</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Gunakan hanya jika unit yang masih dipinjam tidak dapat ditemukan. Unit dalam verifikasi pengembalian harus diselesaikan melalui alur pengembalian terlebih dahulu. Proses ini mencatat kehilangan dan memerlukan penyelesaian; kompensasi mengikuti kebijakan sekolah.</p>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[54rem] text-left text-sm">
                <thead class="border-y border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="py-2.5 pr-3">Unit</th>
                        <th class="py-2.5 pr-3">Peminjam</th>
                        <th class="py-2.5 pr-3">Peminjaman</th>
                        <th class="py-2.5">Alasan kehilangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($loanUnits as $loanUnit)
                        <tr>
                            <td class="py-4 pr-3 align-top">
                                <span class="block font-semibold">{{ $loanUnit->assetUnit->inventory_code }}</span>
                                <span class="mt-1 block text-slate-500">{{ $loanUnit->loanItem->asset->name }}</span>
                            </td>
                            <td class="py-4 pr-3 align-top">
                                <span class="block font-medium">{{ $loanUnit->loanItem->loan->borrower->name }}</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ $loanUnit->loanItem->loan->borrower->username }}</span>
                            </td>
                            <td class="py-4 pr-3 align-top">
                                <span class="block font-medium">#{{ $loanUnit->loanItem->loan->id }}</span>
                                <span class="mt-1 block text-xs text-slate-500">Rencana kembali {{ $loanUnit->loanItem->loan->due_date->format('d M Y') }}</span>
                            </td>
                            <td class="py-4 align-top">
                                <form method="POST" action="{{ route('loan-units.lost.store', $loanUnit) }}" class="grid gap-2">
                                    @csrf
                                    <label for="lost-reason-{{ $loanUnit->id }}" class="sr-only">Alasan kehilangan unit {{ $loanUnit->assetUnit->inventory_code }}</label>
                                    <textarea id="lost-reason-{{ $loanUnit->id }}" name="reason" rows="2" maxlength="1000" required placeholder="Jelaskan mengapa unit tidak ditemukan" class="block w-full rounded-lg border-slate-300 text-sm focus:border-rose-500 focus:ring-rose-500"></textarea>
                                    <button type="submit" class="justify-self-start rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Catat unit hilang</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-slate-500">Tidak ada unit yang sedang dipinjam untuk dicatat hilang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $loanUnits->links() }}</div>
    </section>
@endsection
