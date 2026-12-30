@extends('layouts.app')

@section('title', 'Label QR')

@section('content')
    <section class="mb-6">
        <p class="text-sm font-semibold text-indigo-700">Administrasi</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Label QR unit</h1>
        <p class="mt-2 text-slate-600">Pilih satu atau beberapa unit untuk mencetak QR berisi token opaque. Kode inventaris dan nama alat dicetak sebagai teks yang mudah dibaca.</p>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('admin.qr-labels.index') }}" class="mb-5 flex flex-wrap items-end gap-3">
            <label for="unit-search" class="text-sm font-semibold">
                Cari unit atau alat
                <input id="unit-search" name="search" value="{{ $search }}" maxlength="100" class="mt-1 block w-72 max-w-full rounded-lg border border-slate-300 px-3 py-2 font-normal" placeholder="Kode unit atau nama alat">
            </label>
            <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cari</button>
            @if ($search !== '')
                <a href="{{ route('admin.qr-labels.index') }}" class="rounded-lg px-3 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">Hapus filter</a>
            @endif
        </form>

        <form method="GET" action="{{ route('admin.qr-labels.print') }}">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-500">Pilih label pada halaman ini, atau cetak satu unit dari tombol di barisnya.</p>
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Cetak pilihan</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[40rem] text-left text-sm">
                    <thead class="border-y border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="w-12 py-2.5 pr-3"><span class="sr-only">Pilih</span></th>
                            <th class="py-2.5 pr-3">Kode unit</th>
                            <th class="py-2.5 pr-3">Nama alat</th>
                            <th class="py-2.5">Label</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($units as $unit)
                            <tr>
                                <td class="py-3 pr-3">
                                    <input type="checkbox" name="unit_ids[]" value="{{ $unit->id }}" aria-label="Pilih label {{ $unit->inventory_code }}" class="size-4 rounded border-slate-300 text-indigo-600">
                                </td>
                                <td class="py-3 pr-3 font-semibold">{{ $unit->inventory_code }}</td>
                                <td class="py-3 pr-3">{{ $unit->asset->name }}</td>
                                <td class="py-3">
                                    <a href="{{ route('admin.qr-labels.print', ['unit_ids' => [$unit->id]]) }}" class="font-semibold text-indigo-700 hover:text-indigo-900">Cetak label</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-5 text-center text-slate-500">Tidak ada unit yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        <div class="mt-4">{{ $units->links() }}</div>
    </section>
@endsection
