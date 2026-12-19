@extends('layouts.dashboard')

@section('title', 'Permintaan: '.$demand->title)
@section('heading', 'Detail permintaan')
@section('subheading', $demand->category->name.' · '.$demand->city)

@section('actions')
    <a href="{{ route('umkm.demands.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
@endsection

@section('content')
    <div class="grid gap-6 xl:grid-cols-[1fr_21rem]">
        <div class="space-y-5">
            <section class="dash-panel p-6">
                <div class="flex flex-wrap items-center gap-2">
                    <x-badge :tone="match ($demand->status) { 'completed', 'selected' => 'forest', 'cancelled' => 'red', default => 'amber' }">{{ $demand->statusLabel() }}</x-badge>
                    <span class="text-xs text-muted">{{ $demand->offers->count() }} penawaran masuk</span>
                </div>
                <h1 class="mt-2 font-serif text-2xl text-forest sm:text-3xl">{{ $demand->title }}</h1>
                <p class="mt-1 text-xs text-muted">Diajukan {{ $demand->created_at->translatedFormat('d M Y, H:i') }} oleh {{ $demand->customer->name }}</p>

                <dl class="mt-5 grid grid-cols-2 gap-4 border-t border-line pt-4 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="text-xs text-muted">Jumlah</dt>
                        <dd class="mt-1 font-semibold text-charcoal">{{ compact_number($demand->quantity) }} unit</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Budget maksimal</dt>
                        <dd class="mt-1 font-semibold text-charcoal">{{ rupiah($demand->max_budget) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Deadline</dt>
                        <dd class="mt-1 font-semibold text-charcoal">{{ $demand->deadline->translatedFormat('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Kota</dt>
                        <dd class="mt-1 font-semibold text-charcoal">{{ $demand->city }}</dd>
                    </div>
                </dl>

                <div class="mt-5 border-t border-line pt-4">
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Detail kebutuhan</p>
                    <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-charcoal/75">{{ $demand->description ?: 'Tidak ada catatan tambahan.' }}</p>
                </div>

                @if (is_array($demand->items) && count($demand->items) > 0)
                    <div class="mt-5 border-t border-line pt-4">
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Daftar item diminta ({{ count($demand->items) }} produk)</p>
                        <ul class="mt-2 divide-y divide-line rounded-xl border border-line bg-ivory/60">
                            @foreach ($demand->items as $dItem)
                                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2 text-xs">
                                    <div>
                                        <span class="font-semibold text-forest">{{ $dItem['name'] ?? 'Item' }}</span>
                                        @if (! empty($dItem['notes']))
                                            <span class="ml-1 text-muted">· {{ $dItem['notes'] }}</span>
                                        @endif
                                    </div>
                                    <span class="font-semibold text-charcoal">{{ $dItem['quantity'] ?? 1 }} {{ $dItem['unit'] ?? 'pcs' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>

            <section class="dash-panel p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-serif text-xl text-forest">{{ $myOffer ? 'Penawaran Anda' : 'Kirim penawaran' }}</h2>
                    @if ($myOffer)
                        @php
                            $myOfferStatus = match ($myOffer->status) {
                                'accepted' => 'Dipilih customer',
                                'rejected' => 'Tidak dipilih',
                                default => 'Terkirim · menunggu dipilih customer',
                            };
                        @endphp
                        <x-badge :tone="$myOffer->status === 'accepted' ? 'forest' : ($myOffer->status === 'rejected' ? 'red' : 'amber')">{{ $myOfferStatus }}</x-badge>
                    @endif
                </div>

                <div class="mt-3 rounded-xl bg-sage/40 px-3.5 py-2.5 text-xs leading-relaxed text-charcoal/80">
                    <strong class="text-forest">Cara kerjanya:</strong>
                    UMKM tidak menekan tombol ACC pada permintaan. Anda mengirim harga &amp; estimasi lewat formulir ini,
                    customer membandingkan semua penawaran yang masuk lalu memilih satu — tombol pilih/ACC ada di sisi customer.
                    Penawaran yang dipilih customer langsung menjadi pesanan. Selama permintaan masih terbuka,
                    penawaran Anda bisa diperbarui kapan saja{{ $myOffer ? ', termasuk harga jika ingin lebih kompetitif' : '' }}.
                </div>

                @if (! $business->isApproved())
                    <p class="mt-3 rounded-xl bg-amber/10 px-3.5 py-2.5 text-xs leading-relaxed text-amber-600">Usaha Anda belum diverifikasi admin, sehingga belum bisa mengirim penawaran.</p>
                @elseif (! $demand->isOpen())
                    <p class="mt-3 rounded-xl bg-ivory px-3.5 py-2.5 text-xs leading-relaxed text-muted">Permintaan ini sudah ditutup. Penawaran tidak bisa diubah lagi.</p>

                    @if ($myOffer)
                        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                            <div>
                                <dt class="text-xs text-muted">Harga</dt>
                                <dd class="mt-1 font-semibold text-charcoal">{{ rupiah($myOffer->price) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted">Estimasi</dt>
                                <dd class="mt-1 font-semibold text-charcoal">{{ $myOffer->estimated_days }} hari</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted">Status</dt>
                                <dd class="mt-1 font-semibold text-charcoal">{{ $myOfferStatus }}</dd>
                            </div>
                        </dl>
                        @if ($myOffer->notes)
                            <p class="mt-3 rounded-xl bg-ivory px-3.5 py-2.5 text-sm text-charcoal/75">{{ $myOffer->notes }}</p>
                        @endif
                    @endif
                @else
                    @php $daysLeft = max(0, (int) now()->startOfDay()->diffInDays($demand->deadline, false)); @endphp
                    <form method="POST" action="{{ route('umkm.demands.offer', $demand) }}" class="mt-4 space-y-4" x-data="{
                        price: {{ (float) old('price', $myOffer?->price ?? 0) }},
                        qty: {{ $demand->quantity }},
                        maxBudget: {{ (float) $demand->max_budget }},
                        estimatedDays: {{ (int) old('estimated_days', $myOffer?->estimated_days ?? 0) }},
                        daysLeft: {{ $daysLeft }},
                    }">
                        @csrf

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="price" class="label">Harga penawaran total (Rp)</label>
                                <input id="price" name="price" type="number" min="1000" step="500" x-model.number="price" value="{{ old('price', $myOffer?->price) }}" class="input" placeholder="0" required>
                                <p class="hint" x-show="price > 0" x-cloak>≈ Rp <span x-text="Math.round(price / qty).toLocaleString('id-ID')"></span> per unit.</p>
                                <p class="mt-1 text-xs font-medium text-amber-600" x-show="price > maxBudget" x-cloak>Melebihi budget maksimal customer ({{ rupiah($demand->max_budget) }}) — berisiko ditolak.</p>
                                @error('price')<p class="error-text">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="estimated_days" class="label">Estimasi selesai (hari)</label>
                                <input id="estimated_days" name="estimated_days" type="number" min="1" max="90" x-model.number="estimatedDays" value="{{ old('estimated_days', $myOffer?->estimated_days) }}" class="input" placeholder="7" required>
                                <p class="hint">Sisa waktu ke deadline: {{ $daysLeft }} hari.</p>
                                <p class="mt-1 text-xs font-medium text-red-600" x-show="estimatedDays > daysLeft" x-cloak>Melewati sisa waktu deadline — penawaran tidak dapat dipilih customer.</p>
                                @error('estimated_days')<p class="error-text">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        <div>
                            <label for="notes" class="label">Catatan untuk customer <span class="font-normal text-muted">(opsional)</span></label>
                            <textarea id="notes" name="notes" rows="4" class="input" placeholder="Contoh: harga sudah termasuk kemasan dan kartu ucapan. Bisa mulai produksi H+1.">{{ old('notes', $myOffer?->notes) }}</textarea>
                            @error('notes')<p class="error-text">{{ $message }}</p>@enderror
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                            <p class="text-xs text-muted">Satu permintaan bisa menerima banyak penawaran. Customer yang memilih satu — tidak ada ACC dari UMKM. Penawaran bisa diubah selama permintaan terbuka.</p>
                            <button type="submit" class="btn-primary">{{ $myOffer ? 'Perbarui penawaran' : 'Kirim penawaran' }}</button>
                        </div>
                    </form>
                @endif
            </section>
        </div>

        <aside class="space-y-4">
            <div class="rounded-2xl bg-forest p-5 text-ivory">
                <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-amber">Matching</p>
                <p class="mt-3 text-sm leading-relaxed text-ivory/75">Permintaan ini cocok dengan kategori <span class="font-semibold text-ivory">{{ $business->category?->name }}</span> dan kota <span class="font-semibold text-ivory">{{ $business->city }}</span>.</p>
            </div>

            <div class="card p-5">
                <p class="text-sm font-semibold text-forest">Yang dinilai customer</p>
                <ul class="mt-2 space-y-1.5 text-xs leading-relaxed text-muted">
                    <li>· Harga total penawaran.</li>
                    <li>· Estimasi selesai dibanding deadline.</li>
                    <li>· Catatan tentang bahan, kemasan, dan proses.</li>
                </ul>
                <p class="mt-3 text-xs leading-relaxed text-muted">Tidak ada skor otomatis. Jaga penawaran tetap jelas dan realistis.</p>
            </div>
        </aside>
    </div>
@endsection
