@extends('layouts.dashboard')

@section('title', 'Pengaturan Platform')
@section('heading', 'Pengaturan platform')
@section('subheading', 'Atur biaya layanan, tarif ongkir berbasis jarak, dan rekening resmi platform.')

@section('content')
    <form method="POST" action="{{ route('admin.settings.update') }}" class="card max-w-3xl space-y-5 p-6">
        @csrf
        @method('PATCH')

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="platform_fee_percent" class="label">Biaya layanan (%)</label>
                <input id="platform_fee_percent" name="platform_fee_percent" type="number" step="0.5" min="0" max="25" value="{{ old('platform_fee_percent', $settings['platform_fee_percent']) }}" class="input" required>
                <p class="hint">Dipotong saat pelepasan escrow.</p>
                @error('platform_fee_percent')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="shipping_base_fee" class="label">Ongkir dasar (Rp)</label>
                <input id="shipping_base_fee" name="shipping_base_fee" type="number" min="0" step="500" value="{{ old('shipping_base_fee', $settings['shipping_base_fee']) }}" class="input" required>
                @error('shipping_base_fee')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="shipping_per_km_fee" class="label">Tarif per km (Rp)</label>
                <input id="shipping_per_km_fee" name="shipping_per_km_fee" type="number" min="0" step="500" value="{{ old('shipping_per_km_fee', $settings['shipping_per_km_fee']) }}" class="input" required>
                @error('shipping_per_km_fee')<p class="error-text">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="border-t border-line pt-5">
            <h2 class="font-serif text-lg text-forest">Rekening resmi platform</h2>
            <div class="mt-3 grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="platform_bank_name" class="label">Bank</label>
                    <input id="platform_bank_name" name="platform_bank_name" type="text" value="{{ old('platform_bank_name', $settings['platform_bank_name']) }}" class="input" required>
                </div>
                <div>
                    <label for="platform_account_number" class="label">Nomor rekening</label>
                    <input id="platform_account_number" name="platform_account_number" type="text" value="{{ old('platform_account_number', $settings['platform_account_number']) }}" class="input" required>
                </div>
                <div>
                    <label for="platform_account_holder" class="label">Atas nama</label>
                    <input id="platform_account_holder" name="platform_account_holder" type="text" value="{{ old('platform_account_holder', $settings['platform_account_holder']) }}" class="input" required>
                </div>
            </div>
        </div>

        <div class="border-t border-line pt-4">
            <button type="submit" class="btn-primary">Simpan pengaturan</button>
        </div>
    </form>
@endsection
