@props(['business', 'compact' => false])

@php
    $shopUrl = route('businesses.show', $business);
    $qrImage = app(\App\Services\QrCodeService::class)->dataUri($shopUrl, 'svg', 360);
@endphp

<section class="{{ $compact ? 'card p-5' : 'card p-6' }}" aria-label="QR halaman usaha">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="eyebrow">Bagikan usaha Anda</p>
            <h2 class="mt-1 font-serif text-xl text-forest">QR halaman usaha</h2>
            <p class="mt-1 max-w-md text-xs leading-relaxed text-muted">Tempel QR ini di kemasan, etalase, atau kartu nama. Customer akan langsung dibawa ke halaman {{ $business->name }}.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('businesses.qr', [$business, 'png']) }}" class="btn-outline px-3 py-2 text-xs" download><x-icon name="download" class="h-3.5 w-3.5" /> PNG</a>
            <a href="{{ route('businesses.qr', [$business, 'svg']) }}" class="btn-outline px-3 py-2 text-xs" download><x-icon name="download" class="h-3.5 w-3.5" /> SVG</a>
        </div>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-5">
        <img src="{{ $qrImage }}" alt="QR code menuju halaman {{ $business->name }}" class="h-32 w-32 rounded-xl border border-line bg-white p-2" width="128" height="128" loading="lazy">
        <div class="min-w-0 text-xs text-muted">
            <p class="font-semibold text-charcoal">Pindai untuk membuka profil</p>
            <p class="mt-1 break-all font-mono text-[11px] text-forest">{{ $shopUrl }}</p>
            <p class="mt-2 leading-relaxed">Cocok dicetak pada kemasan produk, brosur, maupun meja kasir.</p>
        </div>
    </div>
</section>
