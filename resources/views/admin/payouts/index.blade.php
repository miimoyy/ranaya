@extends('layouts.dashboard')

@section('title', 'Pencairan Dana UMKM')
@section('heading', 'Pencairan dana UMKM')
@section('subheading', 'Proses permintaan penarikan saldo dari dompet toko UMKM.')

@section('content')
    @if ($payouts->isEmpty())
        <x-empty-state icon="banknote" title="Belum ada pengajuan pencairan" description="Pengajuan penarikan dana dari UMKM akan tampil di sini." />
    @else
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="table-base min-w-[780px]">
                    <thead>
                        <tr><th>UMKM</th><th>Rekening tujuan</th><th>Nominal</th><th>Status</th><th class="text-right">Aksi</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($payouts as $payout)
                            <tr>
                                <td>
                                    <p class="font-medium text-charcoal">{{ $payout->business?->name }}</p>
                                    <p class="text-xs text-muted">{{ $payout->created_at->translatedFormat('d M Y, H:i') }}</p>
                                </td>
                                <td class="text-xs">
                                    <p class="font-semibold text-charcoal">{{ $payout->bank_name }} · {{ $payout->account_number }}</p>
                                    <p class="text-muted">a.n. {{ $payout->account_holder }}</p>
                                </td>
                                <td class="font-semibold text-forest">{{ rupiah($payout->amount) }}</td>
                                <td>
                                    <x-badge :tone="$payout->statusColor()">{{ $payout->statusLabel() }}</x-badge>
                                    @if ($payout->admin_note)
                                        <p class="mt-1 text-xs text-muted">{{ $payout->admin_note }}</p>
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if ($payout->status === 'pending')
                                        <div class="flex flex-wrap justify-end gap-2">
                                            <form method="POST" action="{{ route('admin.payouts.approve', $payout) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn-primary px-3 py-1.5 text-xs">Setujui &amp; Transfer</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.payouts.reject', $payout) }}" class="flex items-center gap-1">
                                                @csrf
                                                @method('PATCH')
                                                <input type="text" name="admin_note" class="input w-36 py-1 text-xs" placeholder="Alasan tolak" required>
                                                <button type="submit" class="btn-danger px-2.5 py-1.5 text-xs">Tolak</button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="text-xs text-muted">{{ $payout->processed_at?->translatedFormat('d M Y') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-6">{{ $payouts->links() }}</div>
    @endif
@endsection
