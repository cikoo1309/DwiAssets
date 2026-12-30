@extends('layouts.app')

@section('title', 'Audit log')

@section('content')
    <section class="mb-6">
        <p class="text-sm font-semibold text-indigo-700">Administrasi</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Audit log</h1>
        <p class="mt-2 text-slate-600">Riwayat tindakan penting diurutkan dari yang terbaru. Catatan ini tidak dapat dihapus melalui aplikasi.</p>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[56rem] text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Aktor</th>
                        <th class="px-4 py-3">Aksi</th>
                        <th class="px-4 py-3">Entitas</th>
                        <th class="px-4 py-3">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($activityLogs as $activityLog)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3">{{ $activityLog->occurred_at->format('d M Y H:i:s') }}</td>
                            <td class="px-4 py-3">{{ $activityLog->actor?->name ?? 'Sistem' }}</td>
                            <td class="px-4 py-3 font-medium">{{ $activityLog->action }}</td>
                            <td class="px-4 py-3">{{ $activityLog->entity_type ? $activityLog->entity_type.' #'.$activityLog->entity_id : '—' }}</td>
                            <td class="px-4 py-3">{{ $activityLog->description ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada aktivitas tercatat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="mt-6">{{ $activityLogs->links() }}</div>
@endsection
