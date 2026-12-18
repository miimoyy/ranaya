@extends('layouts.dashboard')

@section('title', 'Moderasi Ulasan')
@section('heading', 'Moderasi ulasan')
@section('subheading', 'Pantau ulasan pelanggan dan hapus ulasan yang melanggar aturan.')

@section('content')
    <form
        id="admin-reviews-filter"
        method="GET"
        action="{{ route('admin.reviews.index') }}"
        data-realtime-filter
        data-realtime-target="#admin-reviews-list"
        data-realtime-sync="true"
        class="card mb-5 grid gap-3 p-4 sm:grid-cols-[1fr_10rem_auto]"
    >
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input id="admin-reviews-q" type="search" name="q" value="{{ $search }}" placeholder="Cari UMKM atau pelanggan..." class="input pl-11" aria-label="Cari ulasan">
        </div>
        <select id="admin-reviews-rating" name="rating" class="input" aria-label="Filter rating">
            <option value="">Semua rating</option>
            @for ($star = 5; $star >= 1; $star--)
                <option value="{{ $star }}" @selected($rating === (string) $star)>{{ $star }} bintang</option>
            @endfor
        </select>
        <a href="{{ route('admin.reviews.index') }}" data-realtime-link="#admin-reviews-list" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="admin-reviews-list">
    @if ($reviews->isEmpty())
        <x-empty-state icon="star" title="Tidak ada ulasan" description="Belum ada ulasan yang cocok dengan filter ini." />
    @else
        <div class="space-y-4">
            @foreach ($reviews as $review)
                <article class="dash-panel p-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('admin.businesses.show', $review->business) }}" class="font-semibold text-forest hover:underline">{{ $review->business->name }}</a>
                                <x-stars :rating="$review->rating" class="h-3.5 w-3.5" />
                                <span class="text-xs text-muted">{{ $review->rating }}/5</span>
                            </div>
                            <p class="mt-1 text-xs text-muted">{{ $review->customer->name }} · {{ $review->order?->code }} · {{ $review->created_at->translatedFormat('d M Y, H:i') }}</p>
                            @if ($review->comment)
                                <p class="mt-2 max-w-3xl text-sm leading-relaxed text-charcoal/80">"{{ $review->comment }}"</p>
                            @else
                                <p class="mt-2 text-sm text-muted">Tanpa komentar.</p>
                            @endif
                        </div>

                        <x-confirm-action
                            :action="route('admin.reviews.destroy', $review)"
                            method="DELETE"
                            title="Hapus ulasan ini?"
                            description="Ulasan akan dihapus permanen dari halaman usaha."
                            confirm-label="Ya, hapus ulasan"
                            cancel-label="Batal"
                            tone="danger"
                            class="btn-outline px-3.5 py-2 text-xs text-red-600"
                        >
                            <x-icon name="trash-2" class="h-3.5 w-3.5" /> Hapus
                        </x-confirm-action>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-8">{{ $reviews->links() }}</div>
    @endif
    </div>
@endsection
