<div>
    <!-- Simplicity is an acquired taste. - Katharine Gerould -->
</div>
@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @php
        $roleLabel = match (auth()->user()->role) {
            'admin' => 'Administrator',
            'petugas' => 'Petugas',
            default => 'Peminjam',
        };
    @endphp

    <section class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-semibold text-indigo-700">{{ $roleLabel }}</p>
            <h1 class="mt-1 text-3xl font-bold tracking-tight">Halo, {{ auth()->user()->name }}</h1>
            <p class="mt-2 text-slate-600">Ringkasan inventaris dan aktivitas peminjaman perangkat.</p>
        </div>
        @if (auth()->user()->role === 'peminjam')
            <a href="{{ route('borrower.loans.create') }}" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Ajukan peminjaman</a>
        @elseif (auth()->user()->role === 'petugas')
            <a href="{{ route('staff.loans.index') }}" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Proses pengajuan</a>
        @else
            <a href="{{ route('assets.index') }}" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Lihat katalog alat</a>
        @endif
    </section>

    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan">
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">Unit tersedia</p>
            <p class="mt-3 text-3xl font-bold tracking-tight">{{ number_format($availableUnits) }}</p>
            <p class="mt-1 text-sm text-slate-500">Kondisi baik dan siap dipinjam</p>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">Unit dipinjam</p>
            <p class="mt-3 text-3xl font-bold tracking-tight">{{ number_format($borrowedUnits) }}</p>
            <p class="mt-1 text-sm text-slate-500">Sedang berada di luar inventaris</p>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">{{ auth()->user()->role === 'petugas' ? 'Menunggu persetujuan' : 'Pengajuan saya' }}</p>
            <p class="mt-3 text-3xl font-bold tracking-tight">{{ number_format($pendingLoans) }}</p>
            <p class="mt-1 text-sm text-slate-500">Pengajuan berstatus diajukan</p>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">Pengembalian menunggu</p>
            <p class="mt-3 text-3xl font-bold tracking-tight">{{ number_format($pendingReturns) }}</p>
            <p class="mt-1 text-sm text-slate-500">Belum diverifikasi petugas</p>
        </article>
    </section>

    <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-bold">Langkah berikutnya</h2>
        @if (auth()->user()->role === 'peminjam')
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">Ajukan perangkat yang dibutuhkan, lalu catat pengembalian dengan memindai QR setiap unit.</p>
        @elseif (auth()->user()->role === 'petugas')
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">Proses serah terima dengan memindai unit yang diserahkan, lalu verifikasi kondisi unit pada setiap batch pengembalian.</p>
        @else
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">Data inventaris siap menjadi dasar pengelolaan kategori, alat, unit, serta label QR.</p>
        @endif
        <p class="mt-4 text-xs text-slate-500">{{ number_format($activeLoans) }} transaksi aktif</p>
    </section>
@endsection
