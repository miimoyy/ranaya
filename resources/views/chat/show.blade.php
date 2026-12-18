@extends($isUmkm ? 'layouts.dashboard' : 'layouts.app')

@section('title', 'Chat — '.($isUmkm ? $conversation->customer->name : $conversation->business->name))
@section('heading', 'Percakapan')
@section('subheading', $isUmkm ? $conversation->customer->name : $conversation->business->name)

@section('content')
    <div class="{{ $isUmkm ? '' : 'container-page py-10' }}">
        <a href="{{ route('chat.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-forest"><x-icon name="arrow-left" class="h-3.5 w-3.5" /> Semua percakapan</a>

        <div class="card mt-4 overflow-hidden">
            <div class="flex items-center justify-between border-b border-line px-5 py-4">
                <div>
                    <h1 class="font-serif text-xl text-forest">{{ $isUmkm ? $conversation->customer->name : $conversation->business->name }}</h1>
                    <p class="text-xs text-muted">{{ $isUmkm ? $conversation->customer->email : $conversation->business->city }}</p>
                </div>
                @if (! $isUmkm)
                    <a href="{{ route('businesses.show', $conversation->business) }}" class="btn-outline px-3 py-1.5 text-xs">Lihat toko</a>
                @endif
            </div>

            <div class="max-h-[28rem] space-y-3 overflow-y-auto bg-ivory/50 p-5">
                @forelse ($conversation->messages as $msg)
                    @php $mine = $msg->sender_id === auth()->id(); @endphp
                    <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-[80%] rounded-2xl px-4 py-2.5 text-sm {{ $mine ? 'bg-forest text-ivory' : 'border border-line bg-white text-charcoal' }}">
                            <p class="whitespace-pre-line leading-relaxed">{{ $msg->body }}</p>
                            <p class="mt-1 text-[10px] {{ $mine ? 'text-ivory/70' : 'text-muted' }}">{{ $msg->sender->name }} · {{ $msg->created_at->translatedFormat('d M, H:i') }}</p>
                        </div>
                    </div>
                @empty
                    <p class="py-10 text-center text-sm text-muted">Belum ada pesan. Mulailah percakapan di bawah.</p>
                @endforelse
            </div>

            <form method="POST" action="{{ route('chat.store', $conversation) }}" class="flex gap-3 border-t border-line bg-white p-4">
                @csrf
                <input type="text" name="body" class="input flex-1" placeholder="Tulis pesan Anda..." maxlength="2000" required autofocus>
                <button type="submit" class="btn-primary shrink-0">Kirim</button>
            </form>
        </div>
    </div>
@endsection
