@extends('layouts.app')

@section('title', 'Ajukan Permintaan — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Demand-to-Production</p>
                <h1 class="mt-2 font-serif text-4xl text-forest">Ajukan permintaan</h1>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-muted">Ceritakan kebutuhan Anda. UMKM di Bogor dengan kategori yang sama akan melihat permintaan ini dan mengirim penawaran.</p>
            </div>
            <a href="{{ route('demands.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Permintaan saya</a>
        </div>

        <form method="POST" action="{{ route('demands.store') }}" class="mt-8 grid gap-6 lg:grid-cols-[1fr_20rem]">
            @csrf

            <div class="card space-y-5 p-6">
                <div>
                    <label for="title" class="label">Judul permintaan</label>
                    <input id="title" name="title" type="text" value="{{ old('title') }}" class="input" placeholder="Contoh: 100 hampers untuk acara kantor" required>
                    <p class="hint">Sebutkan jenis kebutuhan dan acaranya agar UMKM paham konteksnya.</p>
                    @error('title')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="category_id" class="label">Kategori</label>
                        <select id="category_id" name="category_id" class="input" required>
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="city" class="label">Kota</label>
                        <input id="city" name="city" type="text" value="{{ old('city', 'Bogor') }}" class="input" required>
                        <p class="hint">UMKM hanya melihat permintaan dengan kota yang sama.</p>
                        @error('city')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="quantity" class="label">Jumlah</label>
                        <input id="quantity" name="quantity" type="number" min="1" value="{{ old('quantity') }}" class="input" placeholder="100" required>
                        @error('quantity')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="max_budget" class="label">Budget maksimal (Rp)</label>
                        <input id="max_budget" name="max_budget" type="number" min="1000" step="1000" value="{{ old('max_budget') }}" class="input" placeholder="5000000" required>
                        @error('max_budget')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="deadline" class="label">Deadline</label>
                        <input id="deadline" name="deadline" type="date" value="{{ old('deadline') }}" min="{{ now()->addDay()->toDateString() }}" class="input" required>
                        @error('deadline')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="description" class="label">Detail kebutuhan <span class="font-normal text-muted">(opsional)</span></label>
                    <textarea id="description" name="description" rows="6" class="input" placeholder="Contoh: isi hampers kopi lokal, goodie bag, dan kartu ucapan. Desain menyesuaikan logo perusahaan.">{{ old('description') }}</textarea>
                    @error('description')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
                    <p class="flex items-start gap-2 text-xs leading-relaxed text-muted">
                        <x-icon name="info" class="mt-0.5 h-4 w-4 shrink-0" />
                        Permintaan tampil ke UMKM yang cocok. Tidak ada skor otomatis — Anda yang memilih penawaran.
                    </p>
                    <button type="submit" class="btn-primary">Publikasikan permintaan</button>
                </div>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <div class="rounded-2xl bg-forest p-5 text-ivory">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-amber">Setelah dipublikasikan</p>
                    <ol class="mt-4 space-y-3 text-sm text-ivory/75">
                        <li class="flex gap-3"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">1</span> UMKM yang cocok melihat permintaan Anda.</li>
                        <li class="flex gap-3"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">2</span> Mereka mengirim harga, estimasi selesai, dan catatan.</li>
                        <li class="flex gap-3"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">3</span> Anda membandingkan lalu memilih satu penawaran.</li>
                        <li class="flex gap-3"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">4</span> Penawaran terpilih otomatis menjadi pesanan.</li>
                    </ol>
                </div>

                <div class="card p-5">
                    <p class="text-sm font-semibold text-forest">Tips agar penawaran relevan</p>
                    <ul class="mt-2 space-y-1.5 text-xs leading-relaxed text-muted">
                        <li>· Tulis jumlah dan deadline yang realistis.</li>
                        <li>· Beri budget maksimal agar UMKM menyesuaikan.</li>
                        <li>· Jelaskan detail bahan atau kemasan bila ada.</li>
                    </ul>
                </div>
            </aside>
        </form>
    </div>
@endsection
