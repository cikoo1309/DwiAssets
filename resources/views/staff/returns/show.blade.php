@extends('layouts.app')

@section('title', 'Verifikasi batch pengembalian')

@section('content')
    <section class="mb-6">
        <a href="{{ route('staff.returns.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">← Pengembalian menunggu</a>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-indigo-700">{{ $returnBatch->loan->borrower->name }} · Peminjaman #{{ $returnBatch->loan_id }}</p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight">Batch pengembalian #{{ $returnBatch->id }}</h1>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700">{{ str_replace('_', ' ', ucfirst($returnBatch->status)) }}</span>
        </div>
        <p class="mt-2 text-sm text-slate-500">Diajukan {{ $returnBatch->requested_at->format('d M Y H:i') }}</p>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold">Unit dalam batch</h2></div>
        @foreach ($returnBatch->items as $returnItem)
            <div class="flex flex-wrap justify-between gap-2 border-b border-slate-100 px-5 py-4 last:border-0">
                <div>
                    <p class="font-semibold">{{ $returnItem->loanUnit->assetUnit->inventory_code }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ $returnItem->loanUnit->loanItem->asset->name }}</p>
                </div>
                @if ($returnItem->returned_condition)
                    <p class="text-sm text-slate-600">Kondisi {{ $returnItem->returned_condition }} · denda {{ $returnItem->fine_amount === null ? 'tarif belum ditetapkan' : 'Rp'.number_format($returnItem->fine_amount, 0, ',', '.') }}</p>
                @endif
            </div>
        @endforeach
    </section>

    @if ($returnBatch->status === 'menunggu_verifikasi')
        <section class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]">
            <form method="POST" action="{{ route('staff.returns.verify', $returnBatch) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                @csrf
                <h2 class="text-lg font-bold">Verifikasi QR dan kondisi</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">Pindai ulang tepat semua unit dalam batch, satu QR token per baris. Pilih kondisi setiap unit.</p>
                <label for="return-verify-tokens" class="mt-4 block text-sm font-semibold">QR token unit</label>
                <textarea id="return-verify-tokens" name="tokens" rows="5" required placeholder="Satu token QR per baris" class="mt-2 block w-full rounded-lg border-slate-300 font-mono text-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                @include('components.qr-scanner', ['textareaId' => 'return-verify-tokens'])

                <fieldset class="mt-5 space-y-3">
                    <legend class="text-sm font-semibold">Kondisi unit</legend>
                    @foreach ($returnBatch->items as $returnItem)
                        <label class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 p-3 text-sm">
                            <span class="font-medium">{{ $returnItem->loanUnit->assetUnit->inventory_code }}</span>
                            <select name="conditions[{{ $returnItem->id }}]" required class="rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="baik">Baik</option>
                                <option value="rusak">Rusak</option>
                            </select>
                        </label>
                    @endforeach
                </fieldset>
                <button type="submit" class="mt-5 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Konfirmasi pengembalian</button>
            </form>

            <form method="POST" action="{{ route('staff.returns.reject', $returnBatch) }}" class="h-fit rounded-2xl border border-rose-200 bg-white p-5 shadow-sm">
                @csrf
                <h2 class="text-lg font-bold">Tolak batch</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">Unit akan tetap berstatus dipinjam.</p>
                <label for="return-reject-reason" class="mt-4 block text-sm font-semibold">Alasan penolakan</label>
                <textarea id="return-reject-reason" name="reason" rows="4" maxlength="1000" required class="mt-2 block w-full rounded-lg border-slate-300 text-sm focus:border-rose-500 focus:ring-rose-500"></textarea>
                <button type="submit" class="mt-4 rounded-xl border border-rose-300 px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">Tolak batch</button>
            </form>
        </section>
    @endif
@endsection
