@extends('layouts.dashboard')

@section('title', 'Voucher Toko')
@section('heading', 'Voucher toko')
@section('subheading', $business->name.' · buat kode promo untuk menarik pembeli')

@section('content')
    <div class="grid gap-6 xl:grid-cols-[22rem_1fr]">
        <form method="POST" action="{{ route('umkm.vouchers.store') }}" class="card h-fit space-y-4 p-5">
            @csrf
            <h2 class="font-serif text-xl text-forest">Buat voucher baru</h2>

            <div>
                <label for="code" class="label">Kode voucher</label>
                <input id="code" name="code" type="text" value="{{ old('code') }}" class="input uppercase" placeholder="HEMAT10" required>
                @error('code')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="name" class="label">Nama promo</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" class="input" placeholder="Diskon Akhir Pekan" required>
                @error('name')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="type" class="label">Jenis</label>
                    <select id="type" name="type" class="input" required>
                        <option value="fixed">Nominal (Rp)</option>
                        <option value="percent">Persentase (%)</option>
                    </select>
                </div>
                <div>
                    <label for="value" class="label">Nilai</label>
                    <input id="value" name="value" type="number" min="1" value="{{ old('value', 10000) }}" class="input" required>
                    @error('value')<p class="error-text">{{ $message }}</p>@enderror
                </div>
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

            <div>
                <label for="ends_at" class="label">Berlaku sampai <span class="font-normal text-muted">(opsional)</span></label>
                <input id="ends_at" name="ends_at" type="date" value="{{ old('ends_at') }}" class="input">
            </div>

            <button type="submit" class="btn-primary w-full" @disabled(! $business->canSell())>Simpan voucher</button>
        </form>

        <div>
            @if ($vouchers->isEmpty())
                <x-empty-state icon="percent" title="Belum ada voucher" description="Voucher toko bisa dimasukkan customer di halaman keranjang." />
            @else
                <div class="card overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="table-base min-w-[640px]">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Diskon</th>
                                    <th>Min. Belanja</th>
                                    <th>Dipakai</th>
                                    <th>Status</th>
                                    <th class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($vouchers as $voucher)
                                    <tr>
                                        <td>
                                            <p class="font-mono font-semibold text-forest">{{ $voucher->code }}</p>
                                            <p class="text-xs text-muted">{{ $voucher->name }}</p>
                                        </td>
                                        <td class="font-medium text-charcoal">
                                            {{ $voucher->type === 'percent' ? (int) $voucher->value.'%' : rupiah($voucher->value) }}
                                        </td>
                                        <td class="text-xs text-muted">{{ rupiah($voucher->min_order) }}</td>
                                        <td class="text-xs text-charcoal">{{ $voucher->used_count }}{{ $voucher->usage_limit ? ' / '.$voucher->usage_limit : '' }}</td>
                                        <td>
                                            <x-badge :tone="$voucher->is_active ? 'forest' : 'neutral'">{{ $voucher->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge>
                                        </td>
                                        <td class="text-right">
                                            <form method="POST" action="{{ route('umkm.vouchers.toggle', $voucher) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn-outline px-3 py-1.5 text-xs">{{ $voucher->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="mt-6">{{ $vouchers->links() }}</div>
            @endif
        </div>
    </div>
@endsection
