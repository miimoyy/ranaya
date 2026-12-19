@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi halaman" class="flex flex-col items-center justify-between gap-3 sm:flex-row">
        <p class="text-xs text-muted">
            Menampilkan
            <span class="font-semibold text-charcoal">{{ $paginator->firstItem() ?? 0 }}</span>
            sampai
            <span class="font-semibold text-charcoal">{{ $paginator->lastItem() ?? 0 }}</span>
            dari
            <span class="font-semibold text-charcoal">{{ $paginator->total() }}</span>
            hasil
        </p>

        <div class="flex flex-wrap items-center justify-center gap-1.5">
            {{-- Tombol sebelumnya --}}
            @if ($paginator->onFirstPage())
                <span class="inline-flex cursor-not-allowed items-center gap-1 rounded-lg border border-line bg-ivory px-3 py-2 text-xs font-medium text-muted/60" aria-disabled="true">
                    <x-icon name="chevron-left" class="h-3.5 w-3.5" /> Sebelumnya
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-2 text-xs font-medium text-charcoal transition hover:border-forest/40 hover:text-forest">
                    <x-icon name="chevron-left" class="h-3.5 w-3.5" /> Sebelumnya
                </a>
            @endif

            {{-- Nomor halaman --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-1.5 py-2 text-xs text-muted" aria-disabled="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg bg-forest px-2 text-xs font-bold text-ivory" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg border border-line bg-white px-2 text-xs font-medium text-charcoal transition hover:border-forest/40 hover:text-forest" aria-label="Ke halaman {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Tombol berikutnya --}}
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-2 text-xs font-medium text-charcoal transition hover:border-forest/40 hover:text-forest">
                    Berikutnya <x-icon name="chevron-right" class="h-3.5 w-3.5" />
                </a>
            @else
                <span class="inline-flex cursor-not-allowed items-center gap-1 rounded-lg border border-line bg-ivory px-3 py-2 text-xs font-medium text-muted/60" aria-disabled="true">
                    Berikutnya <x-icon name="chevron-right" class="h-3.5 w-3.5" />
                </span>
            @endif
        </div>
    </nav>
@endif
