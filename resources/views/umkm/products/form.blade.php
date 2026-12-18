@extends('layouts.dashboard')

@section('title', $product->exists ? 'Edit Produk' : 'Tambah Produk')
@section('heading', $product->exists ? 'Edit produk' : 'Tambah produk')
@section('subheading', $business->name)

@section('actions')
    <a href="{{ route('umkm.products.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
@endsection

@section('content')
    @if (! $business->canSell())
        <div class="card flex items-start gap-3 p-5">
            <x-icon name="clock" class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
            <div>
                <p class="font-semibold text-forest">Usaha belum terverifikasi</p>
                <p class="mt-1 text-sm leading-relaxed text-muted">Anda bisa menambah produk setelah admin menyetujui profil usaha. Lengkapi profil terlebih dahulu.</p>
                <a href="{{ route('umkm.settings.edit') }}" class="btn-outline mt-3">Buka pengaturan usaha</a>
            </div>
        </div>
    @else
        <form method="POST" action="{{ $product->exists ? route('umkm.products.update', $product) : route('umkm.products.store') }}" enctype="multipart/form-data" class="grid gap-6 xl:grid-cols-[1fr_21rem]">
            @csrf
            @if ($product->exists)
                @method('PATCH')
            @endif

            <div class="dash-panel space-y-6 p-6">
                <div class="border-b border-line pb-4">
                    <p class="eyebrow">Informasi &amp; Harga Produk</p>
                    <h2 class="mt-0.5 font-serif text-xl text-forest">{{ $product->exists ? 'Perbarui detail produk' : 'Lengkapi data produk baru' }}</h2>
                </div>
                @if ($product->moderation_reason)
                    <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-xs text-red-700">
                        <p class="font-semibold">Produk dinonaktifkan oleh Admin</p>
                        <p class="mt-1">Alasan: {{ $product->moderation_reason }}</p>
                    </div>
                @endif

                <div>
                    <label for="name" class="label">Nama produk</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $product->name) }}" class="input" placeholder="Contoh: Hampers Kopi Lokal" required>
                    @error('name')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="category_id" class="label">Kategori</label>
                        <select id="category_id" name="category_id" class="input" required>
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="status" class="label">Status</label>
                        <select id="status" name="status" class="input" required>
                            <option value="active" @selected(old('status', $product->status ?: 'active') === 'active')>Aktif (tampil di katalog)</option>
                            <option value="inactive" @selected(old('status', $product->status) === 'inactive')>Nonaktif</option>
                        </select>
                        @error('status')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="description" class="label">Deskripsi</label>
                    <textarea id="description" name="description" rows="5" class="input" placeholder="Bahan, ukuran, isi paket, dan informasi lain yang membantu customer.">{{ old('description', $product->description) }}</textarea>
                    @error('description')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2" x-data="{
                    cost: {{ (float) old('cost_price', $product->cost_price ?? 0) }},
                    price: {{ (float) old('price', $product->price ?? 0) }},
                    margin: {{ (int) $business->target_margin }},
                    saranAktif: @js($business->saran_harga_aktif),
                    get suggested() { return Math.round((Number(this.cost) * (1 + this.margin / 100)) / 500) * 500; },
                    get currentMargin() { return this.price > 0 ? (((this.price - this.cost) / this.price) * 100) : 0; },
                    fmt(value) { return 'Rp ' + Number(value).toLocaleString('id-ID'); }
                }">
                    <div>
                        <label for="cost_price" class="label">Harga beli / modal <span class="font-normal text-muted">(opsional)</span></label>
                        <input id="cost_price" name="cost_price" type="number" min="0" step="100" x-model.number="cost" value="{{ old('cost_price', $product->cost_price) }}" class="input" placeholder="0">
                        <p class="hint">Dipakai untuk saran harga. Tidak ditampilkan ke customer.</p>
                        @error('cost_price')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="price" class="label">Harga jual</label>
                        <input id="price" name="price" type="number" min="100" step="100" x-model.number="price" value="{{ old('price', $product->price) }}" class="input" placeholder="0" required>
                        @error('price')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="compare_at_price" class="label">Harga coret / sebelum diskon <span class="font-normal text-muted">(opsional)</span></label>
                        <input id="compare_at_price" name="compare_at_price" type="number" min="100" step="100" value="{{ old('compare_at_price', $product->compare_at_price) }}" class="input" placeholder="Kosongkan jika tidak diskon">
                        @error('compare_at_price')<p class="error-text">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2 rounded-xl border border-amber/40 bg-amber/10 p-4" x-show="saranAktif && cost > 0" x-cloak>
                        <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.12em] text-amber-600">
                            <x-icon name="sparkles" class="h-4 w-4" /> Saran harga (hint)
                        </p>
                        <p class="mt-2 text-sm text-charcoal/75">
                            Dengan modal <span class="font-semibold" x-text="fmt(cost)"></span> dan target margin {{ $business->target_margin }}%, saran harga jual:
                            <span class="font-serif text-xl text-forest" x-text="fmt(suggested)"></span>
                        </p>
                        <p class="mt-1 text-xs leading-relaxed text-muted">Saran tidak pernah menimpa harga Anda. Harga final tetap yang Anda isi sendiri.</p>
                    </div>

                    <div class="sm:col-span-2" x-show="cost > 0 && price > 0" x-cloak>
                        <p class="text-xs text-muted">Margin saat ini: <span class="font-semibold" :class="currentMargin < 10 ? 'text-red-600' : 'text-forest'" x-text="currentMargin.toFixed(1) + '%'"></span>
                            <span x-show="currentMargin < 10" class="text-red-600">· margin tipis, pertimbangkan menaikkan harga.</span>
                        </p>
                    </div>
                </div>

                <div>
                    <label for="stock" class="label">Stok utama</label>
                    <input id="stock" name="stock" type="number" min="0" value="{{ old('stock', $product->stock ?? 0) }}" class="input" required>
                    <p class="hint">Setiap pesanan baru akan mengurangi stok otomatis dan tercatat di riwayat stok.</p>
                    @error('stock')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="rounded-xl border border-line bg-ivory p-4" x-data="{ po: @js((bool) old('is_preorder', $product->is_preorder)) }">
                    <label class="flex items-center gap-2 text-sm font-semibold text-charcoal">
                        <input type="checkbox" name="is_preorder" value="1" x-model="po" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30">
                        Aktifkan Pre-Order (PO)
                    </label>
                    <p class="mt-1 text-xs text-muted">Cocok untuk produk buatan segar atau custom yang butuh waktu produksi.</p>
                    <div x-cloak x-show="po" class="mt-3 max-w-xs">
                        <label for="preorder_days" class="label">Estimasi pengerjaan (hari)</label>
                        <input id="preorder_days" name="preorder_days" type="number" min="1" max="60" value="{{ old('preorder_days', $product->preorder_days ?? 3) }}" class="input bg-white">
                    </div>
                </div>

                <div class="rounded-xl border border-line bg-ivory p-4" x-data="{
                    rows: @js(old('variants', $product->exists ? $product->variants->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'sku' => $v->sku, 'price' => (int) $v->price, 'stock' => (int) $v->stock])->values()->all() : []))
                }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-charcoal">Varian produk (SKU) <span class="font-normal text-muted">(opsional)</span></p>
                            <p class="text-xs text-muted">Tambahkan pilihan ukuran, rasa, atau paket dengan harga dan stok masing-masing.</p>
                        </div>
                        <button type="button" @click="rows.push({ id: null, name: '', sku: '', price: {{ (int) ($product->price ?? 50000) }}, stock: 10 })" class="btn-outline bg-white px-3 py-1.5 text-xs">
                            <x-icon name="plus" class="h-3.5 w-3.5" /> Tambah varian
                        </button>
                    </div>

                    <div class="mt-3 space-y-2" x-show="rows.length > 0" x-cloak>
                        <template x-for="(row, idx) in rows" :key="idx">
                            <div class="grid gap-2 rounded-xl border border-line bg-white p-3 sm:grid-cols-[1fr_7rem_8rem_6rem_auto]">
                                <input type="hidden" :name="`variants[${idx}][id]`" :value="row.id ?? ''">
                                <input type="text" :name="`variants[${idx}][name]`" x-model="row.name" class="input text-xs" placeholder="Nama varian (mis. Box Besar)">
                                <input type="text" :name="`variants[${idx}][sku]`" x-model="row.sku" class="input text-xs" placeholder="SKU">
                                <input type="number" :name="`variants[${idx}][price]`" x-model="row.price" min="100" class="input text-xs" placeholder="Harga">
                                <input type="number" :name="`variants[${idx}][stock]`" x-model="row.stock" min="0" class="input text-xs" placeholder="Stok">
                                <button type="button" @click="rows.splice(idx, 1)" class="btn-ghost px-2 text-xs text-red-600 hover:bg-red-50">Hapus</button>
                            </div>
                        </template>
                    </div>
                </div>

                <div x-data="{
                    previews: [],
                    onPick(e) {
                        this.previews.forEach((u) => URL.revokeObjectURL(u));
                        this.previews = Array.from(e.target.files || []).slice(0, 4).map((f) => URL.createObjectURL(f));
                    }
                }">
                    <label for="images" class="label">Foto produk <span class="font-normal text-muted">(maks. 4)</span></label>
                    <input id="images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple @change="onPick($event)" class="input file:mr-3 file:rounded-lg file:border-0 file:bg-forest file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ivory">
                    <p class="hint">JPG, PNG, atau WebP. Maksimal 3 MB per foto. Foto pertama menjadi foto utama.</p>
                    @error('images.*')<p class="error-text">{{ $message }}</p>@enderror

                    <template x-if="previews.length > 0">
                        <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <template x-for="(src, i) in previews" :key="'new-img-' + i">
                                <div class="overflow-hidden rounded-xl border border-forest/30 bg-ivory p-1">
                                    <img :src="src" alt="Preview foto baru" class="aspect-square w-full rounded-lg object-cover">
                                    <p class="mt-1 text-center text-[10px] font-semibold text-forest">Foto baru #<span x-text="i + 1"></span></p>
                                </div>
                            </template>
                        </div>
                    </template>

                    @if ($product->exists && $product->images->isNotEmpty())
                        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                            @foreach ($product->images as $image)
                                <label class="group relative block cursor-pointer overflow-hidden rounded-xl border border-line bg-ivory">
                                    <img src="{{ Storage::disk('public')->url($image->path) }}" alt="Foto {{ $product->name }}" class="aspect-square w-full object-cover">
                                    <span class="flex items-center gap-1.5 border-t border-line bg-white px-2.5 py-1.5 text-[11px] font-medium text-charcoal">
                                        <input type="checkbox" name="remove_image_ids[]" value="{{ $image->id }}" class="h-3.5 w-3.5 rounded border-line text-red-600 focus:ring-red-500/30">
                                        Hapus foto
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <label class="mt-3 flex items-center gap-2 text-xs text-charcoal/75">
                            <input type="checkbox" name="remove_images" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30">
                            Hapus semua foto yang ada sekaligus
                        </label>
                    @endif
                    @error('images')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
                    <p class="text-xs text-muted">Pastikan harga dan stok sudah benar sebelum menyimpan.</p>
                    <button type="submit" class="btn-primary">{{ $product->exists ? 'Simpan perubahan' : 'Simpan produk' }}</button>
                </div>
            </div>

            <aside class="space-y-4">
                <div class="card p-5">
                    <p class="text-sm font-semibold text-forest">Tips produk yang mudah ditemukan</p>
                    <ul class="mt-2 space-y-1.5 text-xs leading-relaxed text-muted">
                        <li>· Gunakan nama yang spesifik, bukan singkatan.</li>
                        <li>· Tulis isi paket dan ukuran di deskripsi.</li>
                        <li>· Unggah foto dengan cahaya alami.</li>
                        <li>· Perbarui stok setelah produksi baru.</li>
                    </ul>
                </div>
                <div class="card p-5">
                    <p class="text-sm font-semibold text-forest">Saran harga</p>
                    <p class="mt-2 text-xs leading-relaxed text-muted">
                        @if ($business->saran_harga_aktif)
                            Aktif. Saran dihitung dari harga beli + target margin {{ $business->target_margin }}%. Bisa dimatikan di pengaturan usaha.
                        @else
                            Nonaktif. Nyalakan di pengaturan usaha jika ingin melihat saran harga.
                        @endif
                    </p>
                    <a href="{{ route('umkm.settings.edit') }}" class="link mt-3 inline-flex text-xs">Pengaturan usaha</a>
                </div>
            </aside>
        </form>
    @endif
@endsection
