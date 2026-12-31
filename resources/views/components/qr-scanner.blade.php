<div data-qr-scanner data-qr-input="{{ $textareaId }}" data-qr-single="{{ ($singleScan ?? false) ? 'true' : 'false' }}" class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4">
    <p class="text-sm font-semibold">Pemindaian kamera (opsional)</p>
    <p class="mt-1 text-xs leading-5 text-slate-600">Kamera hanya aktif setelah tombol ditekan dan memerlukan localhost atau HTTPS. Jika tidak tersedia, masukkan atau tempel kode QR pada kolom di atas.</p>
    <div id="qr-reader-{{ $textareaId }}" data-qr-reader class="mt-3 max-w-md overflow-hidden rounded-lg"></div>
    <div class="mt-3 flex flex-wrap gap-2">
        <button type="button" data-qr-start class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
            Aktifkan kamera
        </button>
        <button type="button" data-qr-stop hidden disabled class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-white">
            Hentikan kamera
        </button>
    </div>
    <p data-qr-status role="status" aria-live="polite" class="mt-2 text-sm text-slate-600">Kamera belum diaktifkan.</p>
</div>
