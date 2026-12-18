@extends('layouts.dashboard')

@section('title', 'Sengketa & Komplain Pesanan')
@section('heading', 'Sengketa pesanan')
@section('subheading', 'Tinjau komplain customer, tanggapan UMKM, dan tentukan penyelesaian.')

@section('content')
    @if ($disputes->isEmpty())
        <x-empty-state icon="shield-check" title="Tidak ada sengketa pesanan" description="Komplain pesanan yang diajukan customer akan tampil di sini." />
    @else
        <div class="space-y-4">
            @foreach ($disputes as $dispute)
                <article class="card p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('admin.orders.show', $dispute->order) }}" class="font-semibold text-forest hover:underline">{{ $dispute->order?->code }}</a>
                                <x-badge :tone="$dispute->statusColor()">{{ $dispute->statusLabel() }}</x-badge>
                                <span class="text-xs text-muted">{{ $dispute->reasonLabel() }}</span>
                            </div>
                            <p class="mt-1 text-xs text-muted">Customer: {{ $dispute->customer?->name }} · UMKM: {{ $dispute->business?->name }}</p>
                        </div>
                        <span class="text-xs text-muted">{{ $dispute->created_at->translatedFormat('d M Y, H:i') }}</span>
                    </div>

                    <p class="mt-3 text-sm leading-relaxed text-charcoal/85">{{ $dispute->description }}</p>

                    @if ($dispute->evidence_path)
                        <img src="{{ Storage::disk('public')->url($dispute->evidence_path) }}" alt="Bukti komplain" class="mt-3 h-28 w-28 rounded-xl border border-line object-cover">
                    @endif

                    @if ($dispute->seller_response)
                        <div class="mt-3 rounded-xl bg-ivory p-3 text-xs">
                            <p class="font-semibold text-forest">Tanggapan UMKM:</p>
                            <p class="mt-1 text-charcoal/80">{{ $dispute->seller_response }}</p>
                        </div>
                    @endif

                    @if ($dispute->isOpen())
                        <div class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-2">
                            <form method="POST" action="{{ route('admin.disputes.refund', $dispute) }}" class="flex gap-2">
                                @csrf
                                @method('PATCH')
                                <input type="text" name="admin_note" class="input text-xs" placeholder="Catatan setujui refund..." required>
                                <button type="submit" class="btn-primary shrink-0 px-3 py-2 text-xs">Setujui Refund</button>
                            </form>
                            <form method="POST" action="{{ route('admin.disputes.reject', $dispute) }}" class="flex gap-2">
                                @csrf
                                @method('PATCH')
                                <input type="text" name="admin_note" class="input text-xs" placeholder="Alasan tolak komplain..." required>
                                <button type="submit" class="btn-danger shrink-0 px-3 py-2 text-xs">Tolak</button>
                            </form>
                        </div>
                    @elseif ($dispute->admin_note)
                        <p class="mt-3 rounded-xl bg-sage/50 p-3 text-xs text-forest"><strong>Keputusan Admin:</strong> {{ $dispute->admin_note }}</p>
                    @endif
                </article>
            @endforeach
        </div>
        <div class="mt-6">{{ $disputes->links() }}</div>
    @endif
@endsection
