@extends('layouts.dashboard')

@section('title', 'Campaign Event Besar Tahunan')
@section('heading', 'Campaign event besar tahunan')
@section('subheading', 'Buat promo event besar platform (mis. Festival UMKM Bogor, Harbolnas) yang dapat diikuti oleh UMKM dan tampil di Beranda & Checkout.')

@section('content')
    <div class="grid gap-6 xl:grid-cols-[24rem_1fr]">
        <form method="POST" action="{{ route('admin.vouchers.store') }}" class="dash-panel h-fit space-y-4 p-5" x-data="{ type: @js(old('type', 'fixed')) }">
            @csrf
            <div>
                <p class="eyebrow">Event Besar Platform</p>
                <h2 class="mt-0.5 font-serif text-xl text-forest">Buat campaign event tahunan</h2>
                <p class="mt-1 text-xs text-muted">Voucher harian toko dikelola oleh masing-masing UMKM; Admin khusus mengelola event besar skala ekosistem.</p>
            </div>

            <div>
                <label for="event_title" class="label">Nama event besar</label>
                <input id="event_title" name="event_title" type="text" value="{{ old('event_title') }}" class="input" placeholder="Contoh: Festival UMKM Bogor 2026" required>
                @error('event_title')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="event_badge" class="label">Label badge</label>
                    <input id="event_badge" name="event_badge" type="text" value="{{ old('event_badge', 'EVENT TAHUNAN') }}" class="input uppercase" placeholder="EVENT TAHUNAN">
                </div>
                <div>
                    <label for="code" class="label">Kode promo event</label>
                    <input id="code" name="code" type="text" value="{{ old('code') }}" class="input uppercase" placeholder="FESTIVAL26" required>
                    @error('code')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label for="name" class="label">Judul penawaran</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" class="input" placeholder="Diskon Spesial Festival Tahunan" required>
                @error('name')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="event_tagline" class="label">Deskripsi singkat banner event</label>
                <input id="event_tagline" name="event_tagline" type="text" value="{{ old('event_tagline') }}" class="input" placeholder="Potongan khusus untuk belanja di UMKM peserta event.">
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="type" class="label">Jenis promo</label>
                    <select id="type" name="type" x-model="type" class="input" required>
                        <option value="fixed">Potongan Nominal (Rp)</option>
                        <option value="percent">Diskon Persentase (%)</option>
                        <option value="free_shipping">Gratis Ongkir</option>
                    </select>
                </div>
                <div>
                    <label for="value" class="label">
                        <span x-show="type === 'fixed'">Nilai diskon (Rp)</span>
                        <span x-show="type === 'percent'" x-cloak>Persentase (%)</span>
                        <span x-show="type === 'free_shipping'" x-cloak>Maks. ongkir (0 = penuh)</span>
                    </label>
                    <input id="value" name="value" type="number" min="0" value="{{ old('value', 20000) }}" class="input" :required="type !== 'free_shipping'">
                    @error('value')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div x-show="type === 'percent'" x-cloak>
                <label for="max_discount" class="label">Batas maksimal potongan (Rp)</label>
                <input id="max_discount" name="max_discount" type="number" min="1000" value="{{ old('max_discount') }}" class="input" placeholder="Opsional">
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="min_order" class="label">Minimal belanja</label>
                    <input id="min_order" name="min_order" type="number" min="0" value="{{ old('min_order', 50000) }}" class="input">
                </div>
                <div>
                    <label for="usage_limit" class="label">Kuota pakai</label>
                    <input id="usage_limit" name="usage_limit" type="number" min="1" value="{{ old('usage_limit') }}" class="input" placeholder="Opsional">
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="starts_at" class="label">Mulai event</label>
                    <input id="starts_at" name="starts_at" type="date" value="{{ old('starts_at') }}" class="input">
                </div>
                <div>
                    <label for="ends_at" class="label">Berakhir event</label>
                    <input id="ends_at" name="ends_at" type="date" value="{{ old('ends_at') }}" class="input">
                </div>
            </div>

            <button type="submit" class="btn-primary w-full">Publikasikan Event Besar</button>
        </form>

        <div>
            @if ($vouchers->isEmpty())
                <x-empty-state icon="sparkles" title="Belum ada campaign event tahunan" description="Buat event besar pertama agar UMKM bisa berpartisipasi dan banner tampil di Beranda & Katalog." />
            @else
                <div class="space-y-4">
                    @foreach ($vouchers as $voucher)
                        <article class="dash-panel-hover overflow-hidden p-5">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full bg-amber/20 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-amber-800">{{ $voucher->event_badge ?: 'EVENT TAHUNAN' }}</span>
                                        <span class="font-mono text-sm font-bold text-forest">{{ $voucher->code }}</span>
                                        <x-badge :tone="$voucher->is_active ? 'forest' : 'neutral'">{{ $voucher->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge>
                                    </div>
                                    <h3 class="mt-2 font-serif text-xl text-forest">{{ $voucher->event_title ?: $voucher->name }}</h3>
                                    @if ($voucher->event_tagline)
                                        <p class="mt-1 text-xs text-muted">{{ $voucher->event_tagline }}</p>
                                    @endif
                                    <p class="mt-2 text-xs text-charcoal">
                                        Benefit: <strong class="text-forest">{{ $voucher->benefitLabel() }}</strong>
                                        · Min. belanja {{ rupiah($voucher->min_order) }}
                                        · <strong>{{ $voucher->participating_businesses_count ?? 0 }} UMKM ikut serta</strong>
                                        · Dipakai {{ $voucher->used_count }}{{ $voucher->usage_limit ? ' / '.$voucher->usage_limit : '' }}
                                    </p>
                                </div>

                                <div class="flex items-center gap-2">
                                    <form method="POST" action="{{ route('admin.vouchers.toggle', $voucher) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn-outline px-3 py-1.5 text-xs">{{ $voucher->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.vouchers.destroy', $voucher) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-ghost px-2.5 py-1.5 text-xs text-red-600 hover:bg-red-50">Hapus</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="mt-6">{{ $vouchers->links() }}</div>
            @endif
        </div>
    </div>
@endsection
