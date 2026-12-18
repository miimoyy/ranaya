@extends('layouts.dashboard')

@section('title', 'Komisi & Pengaturan Platform')
@section('heading', 'Komisi & pengaturan platform')
@section('subheading', 'Atur persentase komisi per pesanan dan tarif ongkos kirim berbasis jarak secara transparan.')

@section('content')
    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <form
            method="POST"
            action="{{ route('admin.settings.update') }}"
            class="dash-panel space-y-6 p-6"
            x-data="{
                fee: {{ (float) old('platform_fee_percent', $settings['platform_fee_percent']) }},
                sampleOrder: 100000,
                sampleFee() { return Math.round(this.sampleOrder * (Number(this.fee || 0) / 100)); },
                money(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(v); }
            }"
        >
            @csrf
            @method('PATCH')

            <div class="rounded-2xl border border-forest/20 bg-ivory/70 p-4">
                <p class="eyebrow">Potongan Persentase Per Pesanan</p>
                <h2 class="mt-1 font-serif text-xl text-forest">Komisi Layanan Platform</h2>
                <p class="mt-1 text-xs leading-relaxed text-muted">
                    Rumus transparan per bagian pesanan: <strong>(Subtotal Produk − Diskon Voucher) × Tarif Komisi (%)</strong>. Ongkos kirim tidak dikenakan potongan komisi, dan tarif yang berlaku dikunci (snapshot) pada setiap pesanan baru.
                </p>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="platform_fee_percent" class="label">Tarif komisi platform (%)</label>
                        <input id="platform_fee_percent" name="platform_fee_percent" type="number" step="0.5" min="0" max="25" x-model.number="fee" class="input bg-white" required>
                        <p class="hint">Rentang 0% s.d. 25%. Berlaku otomatis pada setiap transaksi baru.</p>
                        @error('platform_fee_percent')<p class="error-text">{{ $message }}</p>@enderror
                    </div>

                    <div class="rounded-xl border border-line bg-white p-3.5 text-xs">
                        <p class="font-semibold text-forest">Simulasi Pesanan Rp 100.000</p>
                        <div class="mt-2 flex justify-between">
                            <span class="text-muted">Potongan platform (<span x-text="fee"></span>%):</span>
                            <span class="font-semibold text-amber-700" x-text="'−' + money(sampleFee())"></span>
                        </div>
                        <div class="mt-1 flex justify-between border-t border-line pt-1.5">
                            <span class="font-semibold text-charcoal">Hak bersih UMKM:</span>
                            <span class="font-bold text-forest" x-text="money(sampleOrder - sampleFee())"></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="shipping_base_fee" class="label">Ongkir dasar jarak (Rp)</label>
                    <input id="shipping_base_fee" name="shipping_base_fee" type="number" min="0" step="500" value="{{ old('shipping_base_fee', $settings['shipping_base_fee']) }}" class="input" required>
                    @error('shipping_base_fee')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="shipping_per_km_fee" class="label">Tarif ongkir per km (Rp)</label>
                    <input id="shipping_per_km_fee" name="shipping_per_km_fee" type="number" min="0" step="500" value="{{ old('shipping_per_km_fee', $settings['shipping_per_km_fee']) }}" class="input" required>
                    @error('shipping_per_km_fee')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <input type="hidden" name="platform_bank_name" value="{{ old('platform_bank_name', $settings['platform_bank_name']) }}">
            <input type="hidden" name="platform_account_number" value="{{ old('platform_account_number', $settings['platform_account_number']) }}">
            <input type="hidden" name="platform_account_holder" value="{{ old('platform_account_holder', $settings['platform_account_holder']) }}">

            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-line pt-4">
                <button type="submit" class="btn-primary">Simpan pengaturan</button>
            </div>
        </form>

        <aside class="dash-panel h-fit space-y-3 p-5 text-xs leading-relaxed text-muted">
            <h3 class="font-serif text-lg text-forest">Catatan Tata Kelola</h3>
            <p>Karena pembayaran masuk langsung ke UMKM, tidak ada proses pencairan saldo oleh Admin.</p>
            <p>Admin mengontrol persentase komisi per pesanan di halaman ini agar transparan, adil bagi UMKM kecil, dan tercatat per transaksi di tabel <strong>Riwayat &amp; Komisi</strong>.</p>
        </aside>
    </div>
@endsection
