@extends('layouts.app')

@section('title', 'Laporan peminjaman')

@section('content')
    <style>
        @media print {
            .no-print {
                display: none !important;
            }

            body,
            main {
                background: #fff !important;
                max-width: none !important;
                padding: 0 !important;
            }

            .report-card {
                break-inside: avoid;
                box-shadow: none !important;
            }
        }
    </style>

    <section class="no-print mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-semibold text-indigo-700">Petugas</p>
            <h1 class="mt-1 text-3xl font-bold tracking-tight">Transaksi dan laporan</h1>
            <p class="mt-2 text-slate-600">Pantau keterlambatan, riwayat pengembalian per unit, dan cetak laporan.</p>
        </div>
        <button type="button" onclick="window.print()" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Cetak laporan</button>
    </section>

    <form method="GET" action="{{ route('staff.reports.index') }}" class="no-print mb-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-3">
        <label class="text-sm font-medium">Dari tanggal pinjam/pengajuan
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
        </label>
        <label class="text-sm font-medium">Sampai tanggal pinjam/pengajuan
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
        </label>
        <label class="text-sm font-medium">Status transaksi
            <select name="status" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Semua status</option>
                @foreach (['diajukan', 'dipinjam', 'sebagian_dikembalikan', 'dikembalikan', 'ditolak', 'dibatalkan', 'kedaluwarsa', 'perlu_penyelesaian'] as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-medium">Peminjam
            <input type="search" name="borrower" value="{{ $filters['borrower'] ?? '' }}" placeholder="Nama atau username" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
        </label>
        <label class="text-sm font-medium">Kategori
            <select name="category_id" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-medium">Alat
            <select name="asset_id" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Semua alat</option>
                @foreach ($assets as $asset)
                    <option value="{{ $asset->id }}" @selected((string) ($filters['asset_id'] ?? '') === (string) $asset->id)>{{ $asset->name }} · {{ $asset->category->name }}</option>
                @endforeach
            </select>
        </label>
        <div class="flex flex-wrap items-end gap-3 sm:col-span-2 lg:col-span-3">
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Terapkan filter</button>
            <a href="{{ route('staff.reports.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Hapus filter</a>
        </div>
    </form>

    <p class="mb-4 text-sm text-slate-500">Menampilkan {{ $loans->total() }} transaksi · Dicetak {{ now()->format('d M Y H:i') }}</p>

    <section class="space-y-5">
        @forelse ($loans as $loan)
            @php
                $hasUnreturnedUnits = $loan->items->flatMap->units->contains(
                    fn ($unit) => in_array($unit->status, ['dipinjam', 'menunggu_verifikasi', 'hilang'], true),
                );
                $isOverdue = $loan->due_date->lt(today()) && $hasUnreturnedUnits;
            @endphp
            <article class="report-card overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <header class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 p-5">
                    <div>
                        <h2 class="font-bold">Peminjaman #{{ $loan->id }} · {{ $loan->borrower->name }} ({{ $loan->borrower->username }})</h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Diajukan {{ $loan->requested_at->format('d M Y H:i') }}
                            · Pinjam {{ $loan->loan_date?->format('d M Y') ?? 'belum diserahkan' }}
                            · Rencana kembali {{ $loan->due_date->format('d M Y') }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ str_replace('_', ' ', ucfirst($loan->status)) }}</span>
                        @if ($isOverdue)
                            <span class="rounded-full bg-rose-100 px-3 py-1 text-xs font-semibold text-rose-800">Terlambat</span>
                        @endif
                    </div>
                </header>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[68rem] text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600">
                            <tr>
                                <th class="px-4 py-3">Jenis alat</th>
                                <th class="px-4 py-3">Kode unit</th>
                                <th class="px-4 py-3">Tanggal pinjam</th>
                                <th class="px-4 py-3">Rencana kembali</th>
                                <th class="px-4 py-3">Pengembalian aktual</th>
                                <th class="px-4 py-3">Kondisi</th>
                                <th class="px-4 py-3">Terlambat</th>
                                <th class="px-4 py-3">Denda</th>
                                <th class="px-4 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($loan->items as $item)
                                @if (! empty($filters['asset_id']) && (int) $filters['asset_id'] !== $item->asset_id)
                                    @continue
                                @endif
                                @if (! empty($filters['category_id']) && (int) $filters['category_id'] !== $item->asset->category_id)
                                    @continue
                                @endif

                                @forelse ($item->units as $loanUnit)
                                    @forelse ($loanUnit->returnItems as $returnItem)
                                        <tr>
                                            <td class="px-4 py-3">{{ $item->asset->name }}</td>
                                            <td class="px-4 py-3 font-medium">{{ $loanUnit->assetUnit->inventory_code }}</td>
                                            <td class="px-4 py-3">{{ $loan->loan_date?->format('d M Y') ?? '—' }}</td>
                                            <td class="px-4 py-3">{{ $loan->due_date->format('d M Y') }}</td>
                                            <td class="px-4 py-3">
                                                @if ($returnItem->staff_scanned_at)
                                                    {{ $returnItem->actual_return_date?->format('d M Y') }} {{ $returnItem->staff_scanned_at->format('H:i') }}
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="px-4 py-3">{{ $returnItem->returned_condition ?? '—' }}</td>
                                            <td class="px-4 py-3">{{ $returnItem->late_days === null ? '—' : $returnItem->late_days.' hari' }}</td>
                                            <td class="px-4 py-3">
                                                {{ $returnItem->fine_amount === null ? 'Belum dikonfigurasi' : 'Rp'.number_format($returnItem->fine_amount, 0, ',', '.') }}
                                            </td>
                                            <td class="px-4 py-3">{{ str_replace('_', ' ', ucfirst($returnItem->returnBatch->status)) }}</td>
                                        </tr>
                                    @empty
                                        @php
                                            $unitOverdue = $loan->due_date->lt(today())
                                                && in_array($loanUnit->status, ['dipinjam', 'menunggu_verifikasi', 'hilang'], true);
                                        @endphp
                                        <tr>
                                            <td class="px-4 py-3">{{ $item->asset->name }}</td>
                                            <td class="px-4 py-3 font-medium">{{ $loanUnit->assetUnit->inventory_code }}</td>
                                            <td class="px-4 py-3">{{ $loan->loan_date?->format('d M Y') ?? '—' }}</td>
                                            <td class="px-4 py-3">{{ $loan->due_date->format('d M Y') }}</td>
                                            <td class="px-4 py-3">—</td>
                                            <td class="px-4 py-3">—</td>
                                            <td class="px-4 py-3">{{ $unitOverdue ? $loan->due_date->diffInDays(today()).' hari' : '—' }}</td>
                                            <td class="px-4 py-3">—</td>
                                            <td class="px-4 py-3">{{ str_replace('_', ' ', ucfirst($loanUnit->status)) }}</td>
                                        </tr>
                                    @endforelse
                                @empty
                                    <tr>
                                        <td class="px-4 py-3">{{ $item->asset->name }} × {{ $item->quantity }}</td>
                                        <td class="px-4 py-3">Belum ditetapkan</td>
                                        <td class="px-4 py-3">—</td>
                                        <td class="px-4 py-3">{{ $loan->due_date->format('d M Y') }}</td>
                                        <td class="px-4 py-3">—</td>
                                        <td class="px-4 py-3">—</td>
                                        <td class="px-4 py-3">—</td>
                                        <td class="px-4 py-3">—</td>
                                        <td class="px-4 py-3">{{ str_replace('_', ' ', ucfirst($loan->status)) }}</td>
                                    </tr>
                                @endforelse
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">Tidak ada transaksi yang sesuai dengan filter.</div>
        @endforelse
    </section>

    <div class="no-print mt-6">{{ $loans->links() }}</div>
@endsection
