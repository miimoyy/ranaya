@extends('layouts.dashboard')

@section('title', 'Dompet & Pencairan Dana')
@section('heading', 'Dompet toko & escrow')
@section('subheading', $business->name.' · dana tertahan dari RANAYA Pay (Sandbox) dan saldo siap tarik')

@section('content')
    <div class="grid gap-4 sm:grid-cols-2">
        <x-stat-card label="Dana tertahan (Escrow)" :value="rupiah($business->pending_balance)" icon="clock" tone="amber" hint="Otomatis masuk saldo saat pesanan selesai" />
        <x-stat-card label="Saldo siap tarik" :value="rupiah($business->available_balance)" icon="wallet" tone="forest" hint="Dapat dicairkan ke rekening Anda" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[22rem_1fr]">
        <form method="POST" action="{{ route('umkm.wallet.withdraw') }}" class="card h-fit space-y-4 p-5">
            @csrf
            <h2 class="font-serif text-xl text-forest">Ajukan pencairan dana</h2>

            <div>
                <label for="amount" class="label">Jumlah pencairan (Rp)</label>
                <input id="amount" name="amount" type="number" min="10000" max="{{ max(10000, (int) $business->available_balance) }}" step="1000" value="{{ old('amount', (int) $business->available_balance) }}" class="input" required>
                @error('amount')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="bank_name" class="label">Bank / E-Wallet</label>
                <input id="bank_name" name="bank_name" type="text" value="{{ old('bank_name', $business->payment_provider) }}" class="input" placeholder="BCA / Mandiri / DANA" required>
                @error('bank_name')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="account_number" class="label">Nomor rekening</label>
                <input id="account_number" name="account_number" type="text" value="{{ old('account_number', $business->payment_account_number) }}" class="input" required>
                @error('account_number')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="account_holder" class="label">Atas nama</label>
                <input id="account_holder" name="account_holder" type="text" value="{{ old('account_holder', $business->payment_account_holder ?: auth()->user()->name) }}" class="input" required>
                @error('account_holder')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="btn-primary w-full" @disabled((float) $business->available_balance < 10000)>Ajukan pencairan</button>
        </form>

        <div class="space-y-6">
            <section class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="font-serif text-xl text-forest">Riwayat pencairan</h2>
                </div>
                @if ($payouts->isEmpty())
                    <p class="p-5 text-sm text-muted">Belum ada pengajuan pencairan dana.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="table-base min-w-[560px]">
                            <thead><tr><th>Tanggal</th><th>Rekening</th><th>Nominal</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($payouts as $payout)
                                    <tr>
                                        <td class="text-xs text-muted">{{ $payout->created_at->translatedFormat('d M Y') }}</td>
                                        <td class="text-xs">{{ $payout->bank_name }} · {{ $payout->account_number }} ({{ $payout->account_holder }})</td>
                                        <td class="font-semibold text-charcoal">{{ rupiah($payout->amount) }}</td>
                                        <td><x-badge :tone="$payout->statusColor()">{{ $payout->statusLabel() }}</x-badge></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="font-serif text-xl text-forest">Mutasi dompet</h2>
                </div>
                @if ($transactions->isEmpty())
                    <p class="p-5 text-sm text-muted">Belum ada mutasi dompet.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="table-base min-w-[560px]">
                            <thead><tr><th>Tanggal</th><th>Aktivitas</th><th>Keterangan</th><th class="text-right">Nominal</th></tr></thead>
                            <tbody>
                                @foreach ($transactions as $tx)
                                    <tr>
                                        <td class="text-xs text-muted">{{ $tx->created_at->translatedFormat('d M Y, H:i') }}</td>
                                        <td class="text-xs font-medium text-forest">{{ $tx->typeLabel() }}</td>
                                        <td class="text-xs text-charcoal/80">{{ $tx->description }}</td>
                                        <td class="text-right font-semibold {{ (float) $tx->amount >= 0 ? 'text-forest' : 'text-red-600' }}">{{ (float) $tx->amount >= 0 ? '+' : '' }}{{ rupiah($tx->amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="p-4">{{ $transactions->links() }}</div>
                @endif
            </section>
        </div>
    </div>
@endsection
