@extends($isUmkm ? 'layouts.dashboard' : 'layouts.app')

@section('title', 'Pesan Masuk — RANAYA')
@section('heading', 'Pesan masuk')
@section('subheading', 'Percakapan langsung antara customer dan UMKM')

@section('content')
    <div class="{{ $isUmkm ? '' : 'container-page py-10' }}">
        @if (! $isUmkm)
            <div class="mb-6">
                <p class="eyebrow">Pesan</p>
                <h1 class="mt-2 font-serif text-4xl text-forest">Percakapan dengan UMKM</h1>
            </div>
        @endif

        @if ($conversations->isEmpty())
            <x-empty-state icon="message-square" title="Belum ada percakapan" description="Mulai chat dari halaman toko atau produk UMKM untuk bertanya sebelum memesan." />
        @else
            <div class="card divide-y divide-line overflow-hidden">
                @foreach ($conversations as $conv)
                    <a href="{{ route('chat.show', $conv) }}" class="flex items-center justify-between gap-4 px-5 py-4 transition-colors hover:bg-ivory/70">
                        <div class="min-w-0">
                            <p class="font-semibold text-forest">{{ $isUmkm ? $conv->customer->name : $conv->business->name }}</p>
                            <p class="mt-0.5 text-xs text-muted">{{ $isUmkm ? $conv->customer->email : ($conv->business->city ?? 'Bogor') }}</p>
                        </div>
                        <div class="text-right text-xs text-muted">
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
