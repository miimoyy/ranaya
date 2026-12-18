@extends($isUmkm ? 'layouts.dashboard' : 'layouts.app')

@section('title', 'Pesan Masuk — RANAYA')
@section('heading', 'Pesan masuk')
@section('subheading', 'Percakapan langsung antara customer dan UMKM')

@section('content')
    <div class="{{ $isUmkm ? '' : 'container-page py-10' }}">
        @if (! $isUmkm)
            <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="eyebrow">Pesan Langsung</p>
                    <h1 class="mt-2 font-serif text-3xl text-forest sm:text-4xl">Percakapan dengan UMKM</h1>
                    <p class="mt-1.5 text-sm text-muted">Tanyakan ketersediaan stok, kustomisasi pesanan, atau jadwal pengantaran langsung ke pemilik usaha.</p>
                </div>
                <a href="{{ route('catalog.index') }}" class="btn-outline text-xs"><x-icon name="shopping-bag" class="h-4 w-4" /> Jelajahi katalog</a>
            </div>
        @endif

        @if ($conversations->isEmpty())
            <x-empty-state icon="message-square" title="Belum ada percakapan" description="Mulai chat dari halaman toko atau produk UMKM untuk bertanya sebelum memesan." />
        @else
            <div class="card divide-y divide-line overflow-hidden animate-fade-in">
                @foreach ($conversations as $conv)
                    @php $peerName = $isUmkm ? $conv->customer->name : $conv->business->name; @endphp
                    <a href="{{ route('chat.show', $conv) }}" class="flex items-center justify-between gap-4 px-5 py-4 transition-colors hover:bg-ivory/75 {{ $conv->unread_count > 0 ? 'bg-sage/25' : '' }}">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-sage font-serif text-lg text-forest">{{ mb_strtoupper(mb_substr($peerName, 0, 1)) }}</span>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <p class="truncate font-semibold text-forest">{{ $peerName }}</p>
                                    @if ($conv->unread_count > 0)
                                        <span class="rounded-full bg-forest px-2 py-0.5 text-[10px] font-bold text-ivory">{{ $conv->unread_count }} baru</span>
                                    @endif
                                </div>
                                <p class="mt-0.5 truncate text-xs text-muted">{{ $conv->latestMessage?->body ?: ($isUmkm ? $conv->customer->email : ($conv->business->city ?? 'Bogor')) }}</p>
                            </div>
                        </div>
                        <div class="shrink-0 text-right text-xs text-muted">
                            <p>{{ $conv->last_message_at?->diffForHumans() ?? 'Baru dibuat' }}</p>
                            <span class="link mt-0.5 inline-flex items-center gap-1">Buka chat <x-icon name="arrow-right" class="h-3.5 w-3.5" /></span>
                        </div>
                    </a>
                @endforeach
            </div>
            <div class="mt-6">{{ $conversations->links() }}</div>
        @endif
    </div>
@endsection
