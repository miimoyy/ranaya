@extends('layouts.dashboard')

@section('title', 'Log Audit Sistem')
@section('heading', 'Log audit sistem')
@section('subheading', 'Jejak aktivitas penting admin, pembayaran, moderasi, dan sengketa.')

@section('content')
    @if ($logs->isEmpty())
        <x-empty-state icon="shield-check" title="Belum ada log audit" description="Aktivitas penting pada sistem akan tercatat otomatis di sini." />
    @else
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="table-base min-w-[740px]">
                    <thead>
                        <tr><th>Waktu</th><th>Aktor</th><th>Aksi</th><th>Objek</th><th>Detail</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td class="text-xs text-muted">{{ $log->created_at?->translatedFormat('d M Y, H:i:s') }}</td>
                                <td class="text-xs">
                                    @if ($log->user)
                                        <p class="font-semibold text-charcoal">{{ $log->user->name }}</p>
                                        <p class="text-muted">{{ $log->user->role }}</p>
                                    @else
                                        <span class="text-muted">Sistem</span>
                                    @endif
                                </td>
                                <td class="font-mono text-xs text-forest">{{ $log->action }}</td>
                                <td class="text-xs text-muted">{{ $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : '—' }}</td>
                                <td class="font-mono text-[11px] text-charcoal/80">{{ $log->meta ? json_encode($log->meta) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-6">{{ $logs->links() }}</div>
    @endif
@endsection
