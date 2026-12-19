@extends('layouts.app')

@section('title', 'Ajukan Permintaan — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Demand-to-Production</p>
                <h1 class="mt-2 font-serif text-3xl text-forest sm:text-4xl">Ajukan permintaan pengadaan</h1>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-muted">Satu-satunya cara memesan banyak produk berbeda dalam satu pengadaan sekaligus. Cantumkan rincian item, budget, dan deadline agar UMKM Bogor menawar.</p>
            </div>
            <a href="{{ route('demands.index') }}" class="btn-outline text-xs"><x-icon name="arrow-left" class="h-4 w-4" /> Permintaan saya</a>
        </div>

        <form
            method="POST"
            action="{{ route('demands.store') }}"
            class="mt-8 grid gap-6 lg:grid-cols-[1fr_20rem]"
            x-data="{
                qty: {{ (int) old('quantity', 0) }},
                budget: {{ (float) old('max_budget', 0) }},
                categoryId: @js((string) old('category_id', '')),
                categoryCounts: @js($categoryUmkmCounts),
                cityCategoryCounts: @js($cityCategoryCounts ?? []),
                city: @js(old('city', $defaultCity ?? 'Bogor')),
                totalUmkm: {{ (int) $marketStats['active_umkm_count'] }},
                items: @js(old('items', [['name' => '', 'quantity' => 50, 'unit' => 'pcs', 'notes' => '']])),
                totalQty() {
                    const sum = this.items.reduce((acc, item) => acc + (item.name && item.name.trim() !== '' ? (Number(item.quantity) || 0) : 0), 0);
                    return sum > 0 ? sum : (Number(this.qty) || 0);
                },
                matchingUmkmCount() {
                    if (this.categoryId && this.city && this.city !== '__other') {
                        const key = this.categoryId + '|' + this.city.trim().toLowerCase().replace(/^kota\s+/, '');
                        return this.cityCategoryCounts[key] ?? 0;
                    }
                    if (this.categoryId && this.categoryCounts[this.categoryId] !== undefined) {
                        return this.categoryCounts[this.categoryId];
                    }
                    return this.totalUmkm;
                },
                addItem() {
                    this.items.push({ name: '', quantity: 10, unit: 'pcs', notes: '' });
                },
                removeItem(index) {
                    if (this.items.length > 1) this.items.splice(index, 1);
                }
            }"
        >
            @csrf

            <div class="card space-y-5 p-6">
                <div>
                    <label for="title" class="label">Judul permintaan</label>
                    <input id="title" name="title" type="text" value="{{ old('title') }}" class="input" placeholder="Contoh: Paket 100 Hampers Kopi, Kue &amp; Tumbler Kantor" required>
                    <p class="hint">Jelaskan tema atau acara agar UMKM paham konteks pengadaan Anda.</p>
                    @error('title')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="category_id" class="label">Kategori utama</label>
                        <select id="category_id" name="category_id" x-model="categoryId" class="input" required>
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="city" class="label">Kota tujuan</label>
                        <select id="city" name="city" x-model="city" class="input" required>
                            @foreach ($cities as $cityOption)
                                <option value="{{ $cityOption }}" @selected(old('city', $defaultCity) === $cityOption)>{{ $cityOption }}</option>
                            @endforeach
                            <option value="__other" @selected(old('city') === '__other')>Kota lain…</option>
                        </select>
                        <div x-show="city === '__other'" x-cloak class="mt-2">
                            <input id="city_custom" name="city_custom" type="text" value="{{ old('city_custom') }}" class="input" placeholder="Nama kota tujuan Anda">
                            @error('city_custom')<p class="error-text">{{ $message }}</p>@enderror
                        </div>
                        <p class="hint">Permintaan dicocokkan ke UMKM di kota pilihan ini. Kota awal mengikuti alamat utama Anda — ubah bila pengadaan ditujukan ke kota lain.</p>
                        @error('city')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="rounded-2xl border border-forest/15 bg-ivory/70 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-forest">Daftar produk berbeda dalam permintaan ini</p>
                            <p class="text-xs text-muted">Tambahkan satu atau beberapa jenis produk berbeda yang Anda butuhkan.</p>
                        </div>
                        <button type="button" @click="addItem()" class="btn-outline bg-white px-3 py-1.5 text-xs">
                            <x-icon name="plus" class="h-3.5 w-3.5" /> Tambah produk
                        </button>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(item, index) in items" :key="index">
                            <div class="grid gap-2.5 rounded-xl border border-line bg-white p-3 sm:grid-cols-[1fr_5.5rem_5.5rem_1fr_auto] sm:items-center">
                                <input :name="'items['+index+'][name]'" type="text" x-model="item.name" class="input py-2 text-xs" placeholder="Nama produk (mis. Kopi Arabika 200g)">
                                <input :name="'items['+index+'][quantity]'" type="number" min="1" x-model.number="item.quantity" class="input py-2 text-xs" placeholder="Jml">
                                <input :name="'items['+index+'][unit]'" type="text" x-model="item.unit" class="input py-2 text-xs" placeholder="pcs/box">
                                <input :name="'items['+index+'][notes]'" type="text" x-model="item.notes" class="input py-2 text-xs" placeholder="Spek/rasa (opsional)">
                                <button type="button" @click="removeItem(index)" x-show="items.length > 1" class="flex h-8 w-8 items-center justify-center rounded-lg text-muted hover:bg-red-50 hover:text-red-600" aria-label="Hapus item">
                                    <x-icon name="trash-2" class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="quantity" class="label">Total unit kebutuhan</label>
                        <input id="quantity" name="quantity" type="number" min="1" :value="totalQty()" @input="qty = $event.target.value" class="input" placeholder="100" required>
                        <p class="hint">Otomatis dihitung dari daftar produk di atas.</p>
                        @error('quantity')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="max_budget" class="label">Budget maksimal (Rp)</label>
                        <input id="max_budget" name="max_budget" type="number" min="1000" step="1000" x-model.number="budget" value="{{ old('max_budget') }}" class="input" placeholder="5000000" required>
                        <p class="hint" x-show="totalQty() > 0 && budget > 0" x-cloak>≈ Rp <span x-text="Math.round(budget / totalQty()).toLocaleString('id-ID')"></span> / unit</p>
                        @error('max_budget')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="deadline" class="label">Deadline selesai</label>
                        <input id="deadline" name="deadline" type="date" value="{{ old('deadline') }}" min="{{ now()->addDay()->toDateString() }}" class="input" required>
                        @error('deadline')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="description" class="label">Catatan tambahan <span class="font-normal text-muted">(opsional)</span></label>
                    <textarea id="description" name="description" rows="4" class="input" placeholder="Contoh: desain menyesuaikan logo perusahaan, sertakan kartu ucapan.">{{ old('description') }}</textarea>
                    @error('description')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
                    <p class="flex items-start gap-2 text-xs leading-relaxed text-muted">
                        <x-icon name="info" class="mt-0.5 h-4 w-4 shrink-0" />
                        Permintaan tampil ke UMKM yang cocok. Tidak ada skor otomatis — Anda memilih penawaran terbaik.
                    </p>
                    <button type="submit" class="btn-primary">Publikasikan permintaan</button>
                </div>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <div class="rounded-2xl border border-amber/30 bg-gradient-to-br from-amber/15 via-white to-sage/40 p-5 shadow-soft">
                    <p class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-forest">
                        <x-icon name="bar-chart-3" class="h-3.5 w-3.5 text-forest" /> Data Nyata Penawaran di RANAYA
                    </p>
                    @if ($marketStats['accepted_count'] > 0 && $marketStats['avg_saved_rp'] > 0)
                        <p class="mt-2 font-serif text-xl text-forest">Rata-rata lebih hemat {{ rupiah($marketStats['avg_saved_rp']) }}</p>
                        <p class="mt-1.5 text-xs leading-relaxed text-charcoal/80">
                            Berdasarkan <strong>{{ $marketStats['accepted_count'] }} pengadaan terpilih</strong> dan <strong>{{ $marketStats['total_offers_count'] }} penawaran</strong> di database, rata-rata harga yang disepakati berada <strong>{{ number_format($marketStats['avg_saved_pct'], 1, ',', '.') }}% di bawah budget maksimal</strong> pemesan.
                        </p>
                    @else
                        <p class="mt-2 font-serif text-xl text-forest">Transparan dari {{ $marketStats['active_umkm_count'] }} UMKM Aktif</p>
                        <p class="mt-1.5 text-xs leading-relaxed text-charcoal/80">
                            Penawaran dikirim langsung oleh produsen UMKM tanpa perantara dan dibandingkan langsung terhadap budget maksimal Anda (saat ini tercatat {{ $marketStats['total_offers_count'] }} penawaran di sistem).
                        </p>
                    @endif

                    <dl class="mt-3 space-y-2 rounded-xl border border-forest/20 bg-white px-3.5 py-3 text-xs">
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted">UMKM sesuai kategori &amp; kota:</dt>
                            <dd class="font-bold text-forest"><span x-text="matchingUmkmCount()">{{ $marketStats['active_umkm_count'] }}</span> UMKM</dd>
                        </div>
                        <div x-show="budget > 0 && totalQty() > 0" x-cloak class="flex justify-between gap-2 border-t border-line pt-2">
                            <dt class="text-muted">Plafon rata-rata / unit:</dt>
                            <dd class="font-bold text-forest" x-text="'Rp ' + Math.round(budget / totalQty()).toLocaleString('id-ID')"></dd>
                        </div>
                    </dl>
                </div>

                <div class="rounded-2xl bg-forest p-5 text-ivory">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-amber">Alur Multi-Produk &amp; Kolaborasi</p>
                    <ol class="mt-4 space-y-3 text-sm text-ivory/75">
                        <li class="flex gap-3"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">1</span> Daftarkan beberapa produk berbeda yang dibutuhkan.</li>
                        <li class="flex gap-3"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">2</span> UMKM sesuai kategori &amp; kota bersaing memberi penawaran langsung.</li>
                        <li class="flex gap-3"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">3</span> Anda bandingkan selisih nyata terhadap budget &amp; estimasi waktu.</li>
                        <li class="flex gap-3"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">4</span> Pesanan otomatis dibuat dengan perlindungan escrow.</li>
                    </ol>
                </div>
            </aside>
        </form>
    </div>
@endsection
