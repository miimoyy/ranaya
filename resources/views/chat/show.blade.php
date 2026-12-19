@extends($isUmkm ? 'layouts.dashboard' : 'layouts.app')

@section('title', 'Chat — '.($isUmkm ? $conversation->customer->name : $conversation->business->name))
@section('heading', 'Percakapan')
@section('subheading', $isUmkm ? $conversation->customer->name : $conversation->business->name)

@section('content')
    <div class="{{ $isUmkm ? '' : 'container-page py-8' }}">
        <a href="{{ route('chat.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-forest lg:hidden"><x-icon name="arrow-left" class="h-3.5 w-3.5" /> Semua percakapan</a>

        <div class="card mt-3 grid overflow-hidden lg:mt-0 lg:grid-cols-[19rem_1fr]">
            <aside class="hidden border-r border-line bg-ivory/40 lg:flex lg:flex-col">
                <div class="border-b border-line px-4 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted">Daftar percakapan</p>
                </div>
                <div class="max-h-[34rem] divide-y divide-line overflow-y-auto">
                    @foreach ($conversations as $sideConv)
                        @php
                            $peer = $isUmkm ? $sideConv->customer->name : $sideConv->business->name;
                            $isActive = $sideConv->id === $conversation->id;
                        @endphp
                        <a href="{{ route('chat.show', $sideConv) }}" class="flex items-start gap-3 px-4 py-3.5 transition {{ $isActive ? 'bg-sage/60' : 'hover:bg-white' }}">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-forest text-xs font-bold text-ivory">{{ mb_strtoupper(mb_substr($peer, 0, 1)) }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate text-xs font-semibold text-forest">{{ $peer }}</p>
                                    @if ($sideConv->unread_count > 0 && ! $isActive)
                                        <span class="rounded-full bg-amber px-1.5 py-0.5 text-[10px] font-bold text-forest-800">{{ $sideConv->unread_count }}</span>
                                    @endif
                                </div>
                                <p class="mt-0.5 truncate text-[11px] text-muted">{{ $sideConv->latestMessage?->body ?? 'Percakapan baru' }}</p>
                            </div>
                        </a>
                    @endforeach
                </div>
            </aside>

            <div class="flex flex-col">
                <div class="flex items-center justify-between border-b border-line bg-white px-5 py-4">
                    <div>
                        <h1 class="font-serif text-xl text-forest">{{ $isUmkm ? $conversation->customer->name : $conversation->business->name }}</h1>
                        <p class="text-xs text-muted">{{ $isUmkm ? $conversation->customer->email : $conversation->business->city }}</p>
                    </div>
                    @if (! $isUmkm)
                        <a href="{{ route('businesses.show', $conversation->business) }}" class="btn-outline px-3 py-1.5 text-xs">Lihat toko</a>
                    @endif
                </div>

                <div id="chat-messages" class="h-[26rem] space-y-3 overflow-y-auto bg-ivory/50 p-5">
                    @forelse ($conversation->messages as $msg)
                        @php $mine = $msg->sender_id === auth()->id(); @endphp
                        <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[82%] rounded-2xl px-4 py-2.5 text-sm shadow-sm {{ $mine ? 'bg-forest text-ivory' : 'border border-line bg-white text-charcoal' }}">
                                @if ($msg->product || $msg->order)
                                    <div class="mb-2 space-y-1.5">
                                        @if ($msg->product)
                                            @php
                                                // FR-41: bila pesan terkait pesanan, tampilkan harga item
                                                // pesanan (harga varian yang dipesan), bukan harga dasar.
                                                $orderedItem = $msg->order?->orderedItemForProduct($msg->product->id);
                                            @endphp
                                            <a href="{{ route('products.show', $msg->product) }}" class="flex items-center gap-2.5 rounded-xl border px-2.5 py-2 text-xs transition {{ $mine ? 'border-ivory/25 bg-white/10 text-ivory hover:bg-white/20' : 'border-line bg-ivory text-charcoal hover:border-forest/30' }}">
                                                <x-product-image :product="$msg->product" class="h-10 w-10 shrink-0 rounded-lg object-cover" />
                                                <div class="min-w-0 flex-1">
                                                    <p class="text-[10px] font-semibold uppercase tracking-wider {{ $mine ? 'text-amber-300' : 'text-forest' }}">Produk ditanyakan</p>
                                                    <p class="truncate font-semibold">{{ $msg->product->name }}@if ($orderedItem?->variant_name) <span class="font-normal opacity-80">· {{ $orderedItem->variant_name }}</span>@endif</p>
                                                    <p class="font-bold">{{ rupiah($orderedItem?->price ?? $msg->product->price) }}</p>
                                                </div>
                                            </a>
                                        @endif
                                        @if ($msg->order)
                                            <a href="{{ auth()->user()->isUmkm() ? route('umkm.orders.show', $msg->order) : route('orders.show', $msg->order) }}" class="flex items-center justify-between gap-2 rounded-xl border px-2.5 py-1.5 text-xs {{ $mine ? 'border-ivory/25 bg-white/10 text-ivory' : 'border-line bg-ivory text-charcoal' }}">
                                                <span>Pesanan <strong>{{ $msg->order->code }}</strong></span>
                                                <span class="font-semibold">{{ $msg->order->chatChipAmountLabel() }}</span>
                                            </a>
                                        @endif
                                    </div>
                                @endif
                                <p class="whitespace-pre-line leading-relaxed">{{ $msg->body }}</p>
                                <p class="mt-1 text-[10px] {{ $mine ? 'text-ivory/70' : 'text-muted' }}">{{ $msg->sender->name }} · {{ $msg->created_at->translatedFormat('d M, H:i') }}</p>
                            </div>
                        </div>
                    @empty
                        <p class="py-10 text-center text-sm text-muted">Belum ada pesan. Mulailah percakapan di bawah.</p>
                    @endforelse
                </div>

                <form method="POST" action="{{ route('chat.store', $conversation) }}" class="border-t border-line bg-white p-4" x-data="{ attachProduct: {{ $contextProduct ? 'true' : 'false' }}, attachOrder: {{ $contextOrder ? 'true' : 'false' }}, message: @js($contextProduct ? 'Halo, saya ingin menanyakan produk '.$contextProduct->name.'. Apakah masih tersedia?' : ($contextOrder ? 'Halo, saya ingin menanyakan pesanan '.$contextOrder->code.'.' : '')) }">
                    @csrf
                    @if ($contextProduct)
                        @php
                            // FR-41: konteks pesanan → harga varian yang dipesan.
                            $contextOrderedItem = $contextOrder?->orderedItemForProduct($contextProduct->id);
                        @endphp
                        <div x-show="attachProduct" class="mb-3 flex items-center justify-between gap-3 rounded-xl border border-forest/25 bg-sage/30 p-3">
                            <input type="hidden" name="product_id" :value="attachProduct ? {{ $contextProduct->id }} : ''" :disabled="! attachProduct">
                            <div class="flex min-w-0 items-center gap-3">
                                <x-product-image :product="$contextProduct" class="h-12 w-12 shrink-0 rounded-lg object-cover" />
                                <div class="min-w-0">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-forest">Membalas / Menanyakan Produk</p>
                                    <p class="truncate text-sm font-semibold text-charcoal">{{ $contextProduct->name }}@if ($contextOrderedItem?->variant_name) <span class="font-normal text-muted">· {{ $contextOrderedItem->variant_name }}</span>@endif</p>
                                    <p class="text-xs font-bold text-forest">{{ rupiah($contextOrderedItem?->price ?? $contextProduct->price) }}</p>
                                </div>
                            </div>
                            <button type="button" @click="attachProduct = false" class="rounded-lg p-1.5 text-muted hover:bg-white hover:text-charcoal" aria-label="Lepas tautan produk">
                                <x-icon name="x" class="h-4 w-4" />
                            </button>
                        </div>
                    @endif
                    @if ($contextOrder)
                        <div x-show="attachOrder" class="mb-3 flex items-center justify-between gap-3 rounded-xl border border-amber/30 bg-amber/10 px-3 py-2 text-xs">
                            <input type="hidden" name="order_id" :value="attachOrder ? {{ $contextOrder->id }} : ''" :disabled="! attachOrder">
                            <span class="font-medium text-charcoal">Menyertakan referensi pesanan <strong class="text-forest">{{ $contextOrder->code }}</strong> ({{ $contextOrder->chatChipAmountLabel() }})</span>
                            <button type="button" @click="attachOrder = false" class="rounded p-1 text-muted hover:bg-white" aria-label="Lepas referensi pesanan"><x-icon name="x" class="h-3.5 w-3.5" /></button>
                        </div>
                    @endif
                    <div class="flex gap-3">
                        <input type="text" name="body" x-model="message" class="input flex-1" placeholder="Tulis pesan Anda..." maxlength="2000" required autofocus>
                        <button type="submit" class="btn-primary shrink-0">Kirim</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const box = document.getElementById('chat-messages');
            if (box) box.scrollTop = box.scrollHeight;
        });
    </script>
@endpush
