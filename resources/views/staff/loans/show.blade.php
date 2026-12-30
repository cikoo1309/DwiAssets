@extends('layouts.app')

@section('title', 'Proses pengajuan')

@section('content')
    <section class="mb-6">
        <a href="{{ route('staff.loans.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">← Daftar pengajuan</a>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-indigo-700">Peminjam: {{ $loan->borrower->name }} ({{ $loan->borrower->username }})</p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight">Pengajuan #{{ $loan->id }}</h1>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700">{{ str_replace('_', ' ', ucfirst($loan->status)) }}</span>
        </div>
        <p class="mt-2 text-sm text-slate-500">Diajukan {{ $loan->requested_at->format('d M Y H:i') }} · Rencana kembali {{ $loan->due_date->format('d M Y') }}</p>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold">Rincian alat</h2></div>
        @foreach ($loan->items as $item)
            <div class="flex justify-between gap-4 border-b border-slate-100 px-5 py-4 last:border-0">
                <p class="font-semibold">{{ $item->asset->name }}</p>
                <p class="text-sm text-slate-500">{{ $item->quantity }} unit diminta</p>
            </div>
        @endforeach
    </section>

    @if ($loan->status === 'diajukan')
        <section class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]">
            <form method="POST" action="{{ route('staff.loans.approve', $loan) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                @csrf
                <h2 class="text-lg font-bold">Catat serah terima</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">Pindai semua unit yang diserahkan, satu QR token per baris. Jumlah dan jenis unit harus tepat sesuai pengajuan.</p>
                <label for="handoff-tokens" class="mt-4 block text-sm font-semibold">QR token unit</label>
                <textarea id="handoff-tokens" name="tokens" rows="6" required placeholder="Satu token QR per baris" class="mt-2 block w-full rounded-lg border-slate-300 font-mono text-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                @include('components.qr-scanner', ['textareaId' => 'handoff-tokens'])
                <button type="submit" class="mt-4 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Konfirmasi serah terima</button>
            </form>

            <form method="POST" action="{{ route('staff.loans.reject', $loan) }}" class="h-fit rounded-2xl border border-rose-200 bg-white p-5 shadow-sm">
                @csrf
                <h2 class="text-lg font-bold">Tolak pengajuan</h2>
                <label for="reject-reason" class="mt-4 block text-sm font-semibold">Alasan penolakan</label>
                <textarea id="reject-reason" name="reason" rows="4" maxlength="1000" required class="mt-2 block w-full rounded-lg border-slate-300 text-sm focus:border-rose-500 focus:ring-rose-500"></textarea>
                <button type="submit" class="mt-4 rounded-xl border border-rose-300 px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">Tolak pengajuan</button>
            </form>
        </section>
    @else
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-bold">Unit yang diserahkan</h2>
            <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                @forelse ($loan->items->flatMap->units as $unit)
                    <li class="rounded-lg bg-slate-50 px-3 py-2 text-sm">{{ $unit->assetUnit->inventory_code }} · {{ str_replace('_', ' ', ucfirst($unit->status)) }}</li>
                @empty
                    <li class="text-sm text-slate-500">Belum ada unit yang diserahkan.</li>
                @endforelse
            </ul>
            @if ($loan->returns->isNotEmpty())
                <div class="mt-6">
                    <h3 class="font-semibold">Batch pengembalian</h3>
                    <ul class="mt-2 space-y-2 text-sm">
                        @foreach ($loan->returns as $returnBatch)
                            <li><a class="font-semibold text-indigo-700 hover:text-indigo-900" href="{{ route('staff.returns.show', $returnBatch) }}">Batch #{{ $returnBatch->id }}</a> · {{ str_replace('_', ' ', ucfirst($returnBatch->status)) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif
@endsection
