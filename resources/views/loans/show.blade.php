@extends('layouts.app')

@section('title', 'Detail peminjaman')

@section('content')
    <section class="mb-6">
        <a href="{{ route('borrower.loans.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">← Peminjaman saya</a>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-indigo-700">Transaksi #{{ $loan->id }}</p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight">Detail peminjaman</h1>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700">{{ str_replace('_', ' ', ucfirst($loan->status)) }}</span>
        </div>
        <p class="mt-2 text-sm text-slate-500">Rencana kembali: {{ $loan->due_date->format('d M Y') }}</p>
        @if ($loan->rejection_reason)
            <p class="mt-3 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">Alasan penolakan: {{ $loan->rejection_reason }}</p>
        @endif
        @if ($loanConfirmationQrDataUri)
            <section class="mt-5 grid gap-5 rounded-2xl border border-indigo-200 bg-indigo-50 p-5 sm:grid-cols-[auto_1fr] sm:items-center">
                <img src="{{ $loanConfirmationQrDataUri }}" alt="QR konfirmasi peminjaman #{{ $loan->id }}" class="size-44 rounded-lg border border-white bg-white p-2">
                <div>
                    <h2 class="text-lg font-bold">QR serah terima peminjaman</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-600">Tunjukkan QR ini kepada petugas. QR dan kode berlaku sampai {{ $loan->confirmation->expires_at->format('d M Y H:i') }}; buka ulang halaman ini untuk memperbarui jika kedaluwarsa.</p>
                    <p class="mt-4 text-sm font-semibold text-slate-700">Kode alternatif</p>
                    <p class="mt-1 font-mono text-3xl font-bold tracking-[0.3em] text-indigo-800">{{ $loan->confirmation->alternative_code }}</p>
                </div>
            </section>
        @endif
        @if ($loan->status === 'diajukan')
            <form method="POST" action="{{ route('borrower.loans.cancel', $loan) }}" class="mt-4">
                @csrf
                <button type="submit" class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Batalkan pengajuan</button>
            </form>
        @endif
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold">Alat dan unit</h2></div>
        @foreach ($loan->items as $item)
            <div class="border-b border-slate-100 p-5 last:border-0">
                <div class="flex flex-wrap justify-between gap-2">
                    <p class="font-semibold">{{ $item->asset->name }}</p>
                    <p class="text-sm text-slate-500">{{ $item->quantity }} diminta</p>
                </div>
                @if ($item->units->isNotEmpty())
                    <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                        @foreach ($item->units as $unit)
                            <li class="rounded-lg bg-slate-50 px-3 py-2 text-sm">
                                <span class="font-medium">{{ $unit->assetUnit->inventory_code }}</span>
                                <span class="text-slate-500">· {{ str_replace('_', ' ', ucfirst($unit->status)) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </section>

    @if (in_array($loan->status, ['dipinjam', 'sebagian_dikembalikan'], true))
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-bold">Ajukan pengembalian sebagian atau seluruh unit</h2>
            <p class="mt-2 text-sm leading-6 text-slate-600">Masukkan atau pindai QR unit yang dikembalikan, satu token per baris. Unit tetap berstatus dipinjam hingga petugas memverifikasi.</p>
            <form method="POST" action="{{ route('borrower.returns.store', $loan) }}" class="mt-4 space-y-3">
                @csrf
                <label for="return-tokens" class="block text-sm font-semibold">QR token unit</label>
                <textarea id="return-tokens" name="tokens" rows="4" required placeholder="Satu token QR per baris" class="block w-full rounded-lg border-slate-300 font-mono text-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                @include('components.qr-scanner', ['textareaId' => 'return-tokens'])
                <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Kirim pengembalian</button>
            </form>
        </section>
    @endif

    @if ($loan->returns->isNotEmpty())
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-bold">Riwayat pengembalian</h2>
            <div class="mt-4 space-y-4">
                @foreach ($loan->returns as $returnBatch)
                    <article class="rounded-xl border border-slate-200 p-4">
                        <div class="flex flex-wrap justify-between gap-2 text-sm">
                            <p class="font-semibold">Batch #{{ $returnBatch->id }}</p>
                            <p class="text-slate-500">{{ str_replace('_', ' ', ucfirst($returnBatch->status)) }} · {{ $returnBatch->requested_at->format('d M Y H:i') }}</p>
                        </div>
                        @if ($returnBatch->status === 'menunggu_verifikasi' && isset($returnQrDataUris[$returnBatch->id]))
                            <div class="mt-4 grid gap-4 rounded-xl border border-indigo-200 bg-indigo-50 p-4 sm:grid-cols-[auto_1fr] sm:items-center">
                                <img src="{{ $returnQrDataUris[$returnBatch->id] }}" alt="QR konfirmasi pengembalian batch {{ $returnBatch->id }}" class="size-36 rounded-lg border border-white bg-white p-2">
                                <div>
                                    <h3 class="font-bold">QR konfirmasi pengembalian</h3>
                                    <p class="mt-1 text-sm text-slate-600">Tunjukkan kepada petugas sebelum pemeriksaan unit.</p>
                                    <p class="mt-3 text-sm font-semibold text-slate-700">Kode alternatif</p>
                                    <p class="mt-1 font-mono text-2xl font-bold tracking-[0.3em] text-indigo-800">{{ $returnBatch->confirmation->alternative_code }}</p>
                                    <p class="mt-2 text-xs text-slate-500">Berlaku sampai {{ $returnBatch->confirmation->expires_at->format('d M Y H:i') }}. Buka ulang halaman untuk memperbarui jika kedaluwarsa.</p>
                                </div>
                            </div>
                        @endif
                        @if ($returnBatch->rejection_reason)
                            <p class="mt-2 text-sm text-rose-700">Alasan penolakan: {{ $returnBatch->rejection_reason }}</p>
                        @endif
                        @foreach ($returnBatch->items as $returnItem)
                            <p class="mt-2 text-sm text-slate-600">
                                {{ $returnItem->loanUnit->assetUnit->inventory_code }}
                                @if ($returnItem->returned_condition)
                                    · kondisi {{ $returnItem->returned_condition }}
                                    · denda {{ $returnItem->fine_amount === null ? 'tarif belum ditetapkan' : 'Rp'.number_format($returnItem->fine_amount, 0, ',', '.') }}
                                @endif
                            </p>
                        @endforeach
                    </article>
                @endforeach
            </div>
        </section>
    @endif
@endsection
