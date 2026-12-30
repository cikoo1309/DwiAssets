@extends('layouts.app')

@section('title', 'Cetak label QR')

@section('content')
    <style>
        @media print {
            @page {
                margin: 10mm;
            }

            body {
                background: white !important;
            }

            body > header,
            .qr-print-controls {
                display: none !important;
            }

            body > main {
                max-width: none !important;
                padding: 0 !important;
            }

            .qr-label-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
                gap: 8mm !important;
            }

            .qr-label-card {
                break-inside: avoid;
                border-color: #111827 !important;
            }
        }
    </style>

    <div class="qr-print-controls mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('admin.qr-labels.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">← Kembali ke label QR</a>
            <h1 class="mt-2 text-3xl font-bold tracking-tight">Cetak label unit</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $labels->count() }} label dipilih.</p>
        </div>
        <button type="button" data-print-labels class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Buka dialog cetak</button>
    </div>

    <section class="qr-label-grid grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Label QR unit">
        @foreach ($labels as $label)
            <article class="qr-label-card flex flex-col items-center rounded-xl border border-slate-300 bg-white p-4 text-center">
                <img src="{{ $label['qrDataUri'] }}" alt="QR code untuk unit {{ $label['inventoryCode'] }}" class="size-44">
                <p class="mt-2 text-lg font-bold tracking-wide">{{ $label['inventoryCode'] }}</p>
                <p class="mt-1 text-sm text-slate-600">{{ $label['assetName'] }}</p>
            </article>
        @endforeach
    </section>
@endsection
