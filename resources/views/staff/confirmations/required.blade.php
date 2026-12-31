@extends('layouts.app')

@section('title', 'Validasi diperlukan')

@section('content')
    <section class="mx-auto max-w-2xl rounded-2xl border border-indigo-200 bg-white p-6 shadow-sm">
        <p class="text-sm font-semibold text-indigo-700">Petugas</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Validasi QR diperlukan</h1>
        <p class="mt-2 text-sm leading-6 text-slate-600">Pindai QR transaksi yang ditampilkan peminjam atau masukkan kode alternatif sebelum melihat rincian dan memproses transaksi.</p>
        <a href="{{ route('staff.confirmations.create') }}" class="mt-5 inline-flex rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Buka pemindai transaksi</a>
    </section>
@endsection
