@extends('layouts.dashboard')

@section('title', 'Permintaan Masuk')
@section('heading', 'Permintaan masuk')
@section('subheading', 'Permintaan customer yang cocok dengan kategori dan kota usaha Anda.')

@section('content')
    <div class="dash-panel mb-5 flex items-center gap-3 px-4 py-3.5 text-xs leading-relaxed text-muted">
        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-sage text-forest"><x-icon name="clipboard-list" class="h-4 w-4" /></span>
        <p>Matching memakai kategori usaha <span class="font-semibold text-charcoal">{{ $business->category?->name ?? '—' }}</span> dan kota <span class="font-semibold text-charcoal">{{ $business->city }}</span>. Tidak ada skor otomatis — customer memilih berdasarkan harga, estimasi, dan catatan Anda.</p>
    </div>

    @if ($demands->isEmpty())
        <x-empty-state icon="clipboard-list" title="Belum ada permintaan cocok" description="Saat customer mengajukan permintaan dengan kategori dan kota yang sama, permintaan akan muncul di sini." />
    @else
        <div class="space-y-4">
            @foreach ($demands as $demand)
                @php $myOffer = $myOffers->get($demand->id); @endphp
                <a href="{{ route('umkm.demands.show', $demand) }}" class="dash-panel-hover block p-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-serif text-xl text-forest">{{ $demand->title }}</h2>
                                @if ($myOffer)
                                    <x-badge :tone="$myOffer->status === 'accepted' ? 'forest' : ($myOffer->status === 'rejected' ? 'red' : 'amber')">Penawaran {{ $myOffer->status === 'accepted' ? 'dipilih' : ($myOffer->status === 'rejected' ? 'ditolak' : 'terkirim') }}</x-badge>
                                @else
                                    <x-badge tone="neutral">Belum ditawar</x-badge>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-muted">{{ $demand->category->name }} · {{ $demand->city }} · {{ $demand->offers_count }} penawaran masuk</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold text-forest">Budget {{ rupiah($demand->max_budget) }}</p>
                            <p class="mt-1 text-xs text-muted">Deadline {{ $demand->deadline->translatedFormat('d M Y') }}</p>
                        </div>
                    </div>

                    <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-line pt-4 text-xs sm:grid-cols-4">
                        <div>
                            <dt class="text-muted">Jumlah</dt>
                            <dd class="mt-0.5 font-semibold text-charcoal">{{ compact_number($demand->quantity) }} unit</dd>
                        </div>
                        <div>
                            <dt class="text-muted">Diajukan</dt>
                            <dd class="mt-0.5 font-semibold text-charcoal">{{ $demand->created_at->translatedFormat('d M') }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted">Sisa waktu</dt>
                            <dd class="mt-0.5 font-semibold text-charcoal">{{ max(0, (int) now()->startOfDay()->diffInDays($demand->deadline, false)) }} hari</dd>
                        </div>
                        <div>
                            <dt class="text-muted">Penawaran Anda</dt>
                            <dd class="mt-0.5 font-semibold text-charcoal">{{ $myOffer ? rupiah($myOffer->price) : '—' }}</dd>
                        </div>
                    </dl>
                </a>
            @endforeach
        </div>

        <div class="mt-8">{{ $demands->links() }}</div>
    @endif
@endsection
