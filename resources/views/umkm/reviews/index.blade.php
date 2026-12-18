@extends('layouts.dashboard')

@section('title', 'Ulasan Pelanggan')
@section('heading', 'Ulasan pelanggan')
@section('subheading', $business->name.' · kelola dan balas ulasan pembeli')

@section('content')
    @if ($reviews->isEmpty())
        <x-empty-state icon="star" title="Belum ada ulasan" description="Ulasan pelanggan akan tampil setelah pesanan selesai." />
    @else
        <div class="space-y-4">
            @foreach ($reviews as $review)
                <article class="dash-panel p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-3">
                            <x-stars :rating="$review->rating" />
                            <span class="text-sm font-semibold text-forest">{{ $review->customer->name }}</span>
                            <span class="text-xs text-muted">· {{ $review->order?->code }}</span>
                        </div>
                        <span class="text-xs text-muted">{{ $review->created_at->translatedFormat('d M Y') }}</span>
                    </div>

                    @if ($review->comment)
                        <p class="mt-3 text-sm leading-relaxed text-charcoal/80">{{ $review->comment }}</p>
                    @endif

                    @if ($review->photo_path)
                        <img src="{{ Storage::disk('public')->url($review->photo_path) }}" alt="Foto ulasan" class="mt-3 h-24 w-24 rounded-xl border border-line object-cover">
                    @endif

                    @if ($review->seller_reply)
                        <div class="mt-4 rounded-xl bg-ivory p-3 text-xs">
                            <p class="font-semibold text-forest">Balasan Anda ({{ $review->seller_replied_at?->translatedFormat('d M Y') }})</p>
                            <p class="mt-1 text-charcoal/80">{{ $review->seller_reply }}</p>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('umkm.reviews.reply', $review) }}" class="mt-4 flex flex-wrap gap-2 border-t border-line pt-3">
                        @csrf
                        <input type="text" name="seller_reply" value="{{ old('seller_reply', $review->seller_reply) }}" maxlength="500" class="input flex-1 text-xs" placeholder="Tulis balasan ramah untuk pembeli..." required>
                        <button type="submit" class="btn-outline px-3 py-2 text-xs">{{ $review->seller_reply ? 'Perbarui balasan' : 'Balas ulasan' }}</button>
                    </form>
                </article>
            @endforeach
        </div>

        <div class="mt-6">{{ $reviews->links() }}</div>
    @endif
@endsection
