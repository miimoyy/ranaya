@extends('layouts.dashboard')

@section('title', 'Voucher Toko')
@section('heading', 'Voucher toko')
@section('subheading', $business->name.' · buat promo potongan atau gratis ongkir yang langsung tampil di checkout')

@section('content')
    @if ($annualEvents->isNotEmpty())
        <section class="mb-6 rounded-2xl border border-amber/35 bg-gradient-to-r from-forest via-forest to-forest-700 p-5 text-ivory shadow-soft">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/15 pb-3">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-amber-300">Event Besar Tahunan Platform</p>
                    <h2 class="mt-0.5 font-serif text-xl text-white">Ikut Serta di Campaign Resmi RANAYA</h2>
                </div>
                <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-amber-200">{{ $annualEvents->count() }} Event Aktif</span>
            </div>

            <div class="mt-4 grid gap-3 md:grid-cols-2">
                @foreach ($annualEvents as $ev)
                    @php $joined = in_array($ev->id, $participatingEventIds, true); @endphp
                    <div class="flex flex-col justify-between gap-3 rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="rounded-full bg-amber px-2.5 py-0.5 text-[10px] font-bold uppercase text-forest">{{ $ev->event_badge ?: 'EVENT TAHUNAN' }}</span>
                                <span class="font-mono text-xs font-bold text-amber-300">{{ $ev->code }}</span>
                            </div>
                            <h3 class="mt-2 font-serif text-lg text-white">{{ $ev->event_title ?: $ev->name }}</h3>
                            <p class="mt-1 text-xs text-ivory/80">{{ $ev->benefitLabel() }} · Min. belanja {{ rupiah($ev->min_order) }} · {{ $ev->participating_businesses_count }} UMKM peserta</p>
                        </div>

                        <form method="POST" action="{{ route('umkm.events.toggle', $ev) }}">
                            @csrf
                            <button type="submit" @disabled(! $business->canSell()) class="{{ $joined ? 'w-full rounded-xl border border-white/30 bg-white text-forest py-2 text-xs font-bold hover:bg-ivory' : 'w-full rounded-xl bg-amber text-forest py-2 text-xs font-bold hover:bg-amber-300' }}">
                                {{ $joined ? '✓ Toko Anda Berpartisipasi (Klik untuk Batal)' : 'Ikut Serta di Event Ini' }}
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="grid gap-6 xl:grid-cols-[23rem_1fr]">
        <form method="POST" action="{{ route('umkm.vouchers.store') }}" class="dash-panel h-fit space-y-4 p-5" x-data="{ type: @js(old('type', 'fixed')) }">
            @csrf
            <div>
                <h2 class="font-serif text-xl text-forest">Buat voucher &amp; promo toko</h2>
                <p class="mt-1 text-xs text-muted">Promo aktif langsung tampil otomatis sebagai pilihan di halaman checkout pembeli.</p>
            </div>

            <div>
                <label for="code" class="label">Kode voucher</label>
                <input id="code" name="code" type="text" value="{{ old('code') }}" class="input uppercase" placeholder="ONGKIRGRATIS" required>
                @error('code')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="name" class="label">Nama promo</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" class="input" placeholder="Gratis Ongkir Min. Rp 50rb" required>
                @error('name')<p class="error-text">{{ $message }}</p>@enderror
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
                    <input id="value" name="value" type="number" min="0" value="{{ old('value', 10000) }}" class="input" :required="type !== 'free_shipping'" :placeholder="type === 'free_shipping' ? '0 = gratis penuh' : ''">
                    @error('value')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div x-show="type === 'percent'" x-cloak>
                <label for="max_discount" class="label">Batas maksimal potongan (Rp) <span class="font-normal text-muted">(opsional)</span></label>
                <input id="max_discount" name="max_discount" type="number" min="1000" value="{{ old('max_discount') }}" class="input" placeholder="Contoh: 25000">
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="min_order" class="label">Minimal belanja</label>
                    <input id="min_order" name="min_order" type="number" min="0" value="{{ old('min_order', 50000) }}" class="input">
                </div>
                <div>
                    <label for="usage_limit" class="label">Kuota pakai <span class="font-normal text-muted">(opsional)</span></label>
                    <input id="usage_limit" name="usage_limit" type="number" min="1" value="{{ old('usage_limit') }}" class="input" placeholder="Tanpa batas">
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="starts_at" class="label">Mulai berlaku <span class="font-normal text-muted">(opsional)</span></label>
                    <input id="starts_at" name="starts_at" type="date" value="{{ old('starts_at') }}" class="input">
                </div>
                <div>
                    <label for="ends_at" class="label">Berlaku sampai <span class="font-normal text-muted">(opsional)</span></label>
                    <input id="ends_at" name="ends_at" type="date" value="{{ old('ends_at') }}" class="input">
                </div>
            </div>

            <button type="submit" class="btn-primary w-full" @disabled(! $business->canSell())>Simpan voucher</button>
        </form>

        <div>
            @if ($vouchers->isEmpty())
                <x-empty-state icon="percent" title="Belum ada voucher" description="Voucher toko tampil otomatis di halaman checkout pembeli." />
            @else
                <div class="space-y-3">
                    @foreach ($vouchers as $voucher)
                        <article class="dash-panel p-5" x-data="{ editing: false }">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-base font-bold text-forest">{{ $voucher->code }}</span>
                                        <x-badge :tone="$voucher->is_active ? 'forest' : 'neutral'">{{ $voucher->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge>
                                        <span class="rounded-full bg-sage/60 px-2.5 py-0.5 text-[11px] font-semibold text-forest">{{ $voucher->typeLabel() }}</span>
                                    </div>
                                    <p class="mt-1 text-sm font-medium text-charcoal">{{ $voucher->name }} · <strong class="text-forest">{{ $voucher->benefitLabel() }}</strong></p>
                                    <p class="mt-1 text-xs text-muted">
                                        Min. belanja {{ rupiah($voucher->min_order) }}
                                        · Dipakai {{ $voucher->used_count }}{{ $voucher->usage_limit ? ' / '.$voucher->usage_limit : '' }}
                                        @if ($voucher->ends_at)
                                            · s.d. {{ $voucher->ends_at->translatedFormat('d M Y') }}
                                        @endif
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button" @click="editing = !editing" class="btn-outline px-3 py-1.5 text-xs">Edit</button>
                                    <form method="POST" action="{{ route('umkm.vouchers.toggle', $voucher) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn-outline px-3 py-1.5 text-xs">{{ $voucher->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('umkm.vouchers.destroy', $voucher) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-ghost px-2.5 py-1.5 text-xs text-red-600 hover:bg-red-50">Hapus</button>
                                    </form>
                                </div>
                            </div>

                            <form x-cloak x-show="editing" x-transition method="POST" action="{{ route('umkm.vouchers.update', $voucher) }}" class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-2 lg:grid-cols-4">
                                @csrf
                                @method('PATCH')
                                <div>
                                    <label class="label">Nama promo</label>
                                    <input type="text" name="name" value="{{ $voucher->name }}" class="input py-1.5 text-xs" required>
                                </div>
                                <div>
                                    <label class="label">Nilai</label>
                                    <input type="number" name="value" min="0" value="{{ (float) $voucher->value }}" class="input py-1.5 text-xs">
                                </div>
                                <div>
                                    <label class="label">Min. belanja</label>
                                    <input type="number" name="min_order" min="0" value="{{ (float) $voucher->min_order }}" class="input py-1.5 text-xs">
                                </div>
                                <div>
                                    <label class="label">Maks. diskon (Rp)</label>
                                    <input type="number" name="max_discount" min="0" value="{{ $voucher->max_discount !== null ? (float) $voucher->max_discount : '' }}" class="input py-1.5 text-xs" placeholder="Opsional">
                                </div>
                                <div>
                                    <label class="label">Kuota total</label>
                                    <input type="number" name="usage_limit" min="1" value="{{ $voucher->usage_limit }}" class="input py-1.5 text-xs" placeholder="Tanpa batas">
                                </div>
                                <div>
                                    <label class="label">Batas per pembeli</label>
                                    <input type="number" name="per_user_limit" min="1" value="{{ $voucher->per_user_limit }}" class="input py-1.5 text-xs" placeholder="Tanpa batas">
                                </div>
                                <div>
                                    <label class="label">Berlaku sampai</label>
                                    <input type="date" name="ends_at" value="{{ $voucher->ends_at?->format('Y-m-d') }}" class="input py-1.5 text-xs">
                                </div>
                                <div class="flex items-end gap-2">
                                    <button type="submit" class="btn-primary w-full py-1.5 text-xs">Simpan perubahan</button>
                                </div>
                            </form>
                        </article>
                    @endforeach
                </div>
                <div class="mt-6">{{ $vouchers->links() }}</div>
            @endif
        </div>
    </div>
@endsection
