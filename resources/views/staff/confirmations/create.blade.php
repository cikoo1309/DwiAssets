@extends('layouts.app')

@section('title', 'Validasi transaksi')

@section('content')
    <section class="mb-6">
        <p class="text-sm font-semibold text-indigo-700">Petugas</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Validasi QR transaksi</h1>
        <p class="mt-2 text-slate-600">Pindai QR pada halaman peminjam atau masukkan kode alternatif 6 digit untuk membuka rincian transaksi.</p>
    </section>

    <form method="POST" action="{{ route('staff.confirmations.store') }}" class="max-w-2xl rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        @csrf
        <label for="transaction-type" class="block text-sm font-semibold">Jenis transaksi</label>
        <select id="transaction-type" name="type" required class="mt-2 block w-full rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            <option value="loan" @selected(old('type', 'loan') === 'loan')>Serah terima peminjaman</option>
            <option value="return" @selected(old('type') === 'return')>Pengembalian</option>
        </select>

        <label for="transaction-qr-token" class="mt-5 block text-sm font-semibold">QR transaksi</label>
        <input id="transaction-qr-token" name="qr_token" type="text" autocomplete="off" spellcheck="false" class="mt-2 block w-full rounded-lg border-slate-300 font-mono text-sm focus:border-indigo-500 focus:ring-indigo-500">
        @include('components.qr-scanner', ['textareaId' => 'transaction-qr-token', 'singleScan' => true])

        <div class="my-5 flex items-center gap-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
            <span class="h-px flex-1 bg-slate-200"></span>
            atau
            <span class="h-px flex-1 bg-slate-200"></span>
        </div>

        <label for="transaction-alternative-code" class="block text-sm font-semibold">Kode alternatif 6 digit</label>
        <input id="transaction-alternative-code" name="alternative_code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" class="mt-2 block w-full rounded-lg border-slate-300 font-mono text-lg tracking-[0.3em] focus:border-indigo-500 focus:ring-indigo-500">

        <button type="submit" class="mt-5 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Validasi transaksi</button>
    </form>
@endsection
