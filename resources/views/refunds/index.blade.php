@extends('layouts.app')

@section('title', 'Pusat Refund & Pengembalian Dana — RANAYA')

@section('content')
    @php
        $hasWizardOpen = $errors->any() || filled($preselectedPartId) || old('order_business_id');
        $eligibleJson = $eligibleParts->map(fn ($e) => [
            'id' => $e['id'],
            'order_code' => $e['order_code'],
            'business_name' => $e['business_name'],
            'amount' => $e['amount'],
            'first_item_name' => $e['first_item_name'],
            'order_status_label' => $e['order_status_label'],
            'is_simulation' => $e['is_simulation'],
            'payment_label' => $e['payment_label'],
        ])->values();
    @endphp

    <div
        class="container-page py-8 sm:py-12"
        x-data="{
            wizardOpen: {{ $hasWizardOpen ? 'true' : 'false' }},
            selectedPartId: {{ (int) old('order_business_id', $preselectedPartId ?? ($eligibleParts->first()['id'] ?? 0)) }},
            eligible: @js($eligibleJson),
            reason: @js(old('reason', 'barang_rusak')),
            description: @js(old('description', '')),
            refundMethod: @js(old('refund_method', 'bank_transfer')),
            refundProvider: @js(old('refund_provider', 'BCA')),
            accountNumber: @js(old('refund_account_number', '')),
            accountHolder: @js(old('refund_account_holder', auth()->user()->name)),
            previewUrl: null,
            submitting: false,
            bankProviders: ['BCA', 'BRI', 'Mandiri', 'BNI', 'BSI'],
            ewalletProviders: ['GoPay', 'OVO', 'DANA', 'ShopeePay'],
            selectedItem() {
                return this.eligible.find(i => Number(i.id) === Number(this.selectedPartId)) || null;
            },
            isSimulation() {
                return !!this.selectedItem()?.is_simulation;
            },
            money(v) {
                return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v || 0));
            },
            switchMethod(m) {
                this.refundMethod = m;
                const list = m === 'ewallet' ? this.ewalletProviders : this.bankProviders;
                if (! list.includes(this.refundProvider)) {
                    this.refundProvider = list[0];
                }
            },
            handleEvidence(event) {
                const file = event.target.files?.[0];
                if (! file) {
                    this.previewUrl = null;
                    return;
                }
                this.previewUrl = URL.createObjectURL(file);
            }
        }"
    >
        {{-- Editorial Escrow & Refund Hero --}}
        <section class="relative overflow-hidden rounded-3xl border border-forest/15 bg-gradient-to-br from-forest via-forest to-[#0f2925] px-6 py-8 text-ivory shadow-elevated sm:px-9 sm:py-10">
            <div class="animate-orbit pointer-events-none absolute -right-14 -top-14 h-60 w-60 rounded-full bg-amber/20 blur-3xl"></div>
            <div class="animate-orbit-reverse pointer-events-none absolute -bottom-16 left-1/4 h-48 w-48 rounded-full bg-sage/20 blur-3xl"></div>

            <div class="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div class="max-w-2xl">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-amber-300 backdrop-blur">
                        <x-icon name="shield-check" class="h-3.5 w-3.5" /> Jaminan Pengembalian Dana RANAYA
                    </span>
                    <h1 class="mt-3 font-serif text-3xl text-white sm:text-4xl">Pusat Refund &amp; Komplain</h1>
                    <p class="mt-2.5 text-sm leading-relaxed text-ivory/80">
                        Ajukan refund untuk pesanan lunas yang bermasalah dan pantau peninjauan UMKM serta Admin RANAYA secara transparan. Pesanan yang dibayar melalui RANAYA Pay (Simulasi Gateway — Demo) diselesaikan sebagai refund simulasi — tidak ada dana yang ditransfer.
                    </p>
                </div>

                <div class="flex shrink-0 flex-wrap gap-2.5">
                    <a href="{{ route('orders.index') }}" class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-4 py-2.5 text-xs font-semibold text-white backdrop-blur transition hover:bg-white/20">
                        <x-icon name="arrow-left" class="h-4 w-4" /> Semua Pesanan
                    </a>
                    <button
                        type="button"
                        @click="wizardOpen = !wizardOpen; if (wizardOpen) $nextTick(() => $el.closest('.container-page').querySelector('#refund-wizard')?.scrollIntoView({ behavior: 'smooth', block: 'start' }))"
                        class="inline-flex items-center gap-2 rounded-full bg-amber px-5 py-2.5 text-xs font-bold text-forest shadow-sm transition hover:bg-amber-300"
                    >
                        <x-icon name="rotate-ccw" class="h-4 w-4" />
                        <span x-text="wizardOpen ? 'Tutup Form Pengajuan' : 'Ajukan Refund Baru'">Ajukan Refund Baru</span>
                        @if ($stats['eligible_count'] > 0)
                            <span class="rounded-full bg-forest px-2 py-0.5 text-[10px] font-bold text-ivory">{{ $stats['eligible_count'] }}</span>
                        @endif
                    </button>
                </div>
            </div>

            {{-- Real Financial Metrics --}}
            <div class="relative mt-7 grid gap-3 border-t border-white/15 pt-6 sm:grid-cols-3">
                <div class="rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm">
                    <div class="flex items-center justify-between gap-2 text-xs text-ivory/70">
                        <span>Dana Refund Masuk</span>
                        <x-icon name="check-circle-2" class="h-4 w-4 text-amber-300" />
                    </div>
                    <p class="mt-1.5 font-serif text-2xl text-white">{{ rupiah($stats['total_refunded_rp']) }}</p>
                    <p class="mt-1 text-[11px] text-ivory/65">Pengembalian dana nyata yang sudah selesai (pesanan non-simulasi)</p>
                </div>

                <div class="rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm">
                    <div class="flex items-center justify-between gap-2 text-xs text-ivory/70">
                        <span>Dalam Antrean Pencairan</span>
                        <x-icon name="clock" class="h-4 w-4 text-amber-300" />
                    </div>
                    <p class="mt-1.5 font-serif text-2xl text-amber-300">{{ rupiah($stats['pending_payout_rp']) }}</p>
                    <p class="mt-1 text-[11px] text-ivory/65">Disetujui / batal lunas non-simulasi, menunggu pencairan</p>
                </div>

                <div class="rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm">
                    <div class="flex items-center justify-between gap-2 text-xs text-ivory/70">
                        <span>Pengajuan Aktif Ditinjau</span>
                        <x-icon name="shield-alert" class="h-4 w-4 text-amber-300" />
                    </div>
                    <p class="mt-1.5 font-serif text-2xl text-white">{{ $stats['open_cases_count'] }} Kasus</p>
                    <p class="mt-1 text-[11px] text-ivory/65">{{ $stats['eligible_count'] }} pesanan lunas siap diajukan · {{ $stats['simulation_refunded_count'] }} refund simulasi selesai</p>
                </div>
            </div>
        </section>

        {{-- Interactive 3-Step Refund Request Studio --}}
        <section
            id="refund-wizard"
            x-show="wizardOpen"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 -translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-cloak
            class="mt-6 overflow-hidden rounded-3xl border border-forest/20 bg-white shadow-elevated"
        >
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-ivory/70 px-6 py-4">
                <div>
                    <p class="eyebrow">Formulir Pengajuan Terpandu</p>
                    <h2 class="mt-0.5 font-serif text-2xl text-forest">Ajukan Pengembalian Dana</h2>
                </div>
                <button type="button" @click="wizardOpen = false" class="rounded-xl border border-line bg-white px-3 py-1.5 text-xs font-semibold text-muted hover:text-forest">
                    Tutup <x-icon name="x" class="ml-1 inline h-3.5 w-3.5" />
                </button>
            </div>

            @if ($eligibleParts->isEmpty())
                <div class="p-8 text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-sage/50 text-forest">
                        <x-icon name="receipt" class="h-7 w-7" />
                    </div>
                    <h3 class="mt-4 font-serif text-xl text-forest">Tidak ada pesanan lunas yang perlu diajukan saat ini</h3>
                    <p class="mx-auto mt-2 max-w-md text-xs leading-relaxed text-muted">
                        Pengajuan refund berlaku untuk pesanan yang sudah dibayar (lunas) dengan status Diproses, Dikirim, atau Selesai dan belum memiliki pengajuan aktif.
                    </p>
                    <a href="{{ route('orders.index') }}" class="btn-outline mt-5 inline-flex text-xs">Lihat riwayat pesanan saya</a>
                </div>
            @else
                <form method="POST" action="{{ route('refunds.store') }}" enctype="multipart/form-data" @submit="submitting = true" class="grid gap-6 p-6 lg:grid-cols-[1fr_22rem]">
                    @csrf
                    <input type="hidden" name="order_business_id" :value="selectedPartId">
                    <input type="hidden" name="refund_method" :value="isSimulation() ? '' : refundMethod">

                    <div class="space-y-6">
                        {{-- Step 1: Select Paid Order Part --}}
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-sm font-bold text-forest">1. Pilih Pesanan &amp; Toko Tujuan Refund</p>
                                <span class="text-xs text-muted">{{ $eligibleParts->count() }} bagian pesanan tersedia</span>
                            </div>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                @foreach ($eligibleParts as $item)
                                    <button
                                        type="button"
                                        @click="selectedPartId = {{ $item['id'] }}"
                                        :class="Number(selectedPartId) === {{ $item['id'] }} ? 'border-forest bg-sage/45 ring-2 ring-forest/15 shadow-sm' : 'border-line bg-ivory/40 hover:border-forest/35 hover:bg-white'"
                                        class="flex items-start gap-3 rounded-2xl border p-3.5 text-left transition"
                                    >
                                        <div class="h-12 w-12 shrink-0 overflow-hidden rounded-xl border border-line bg-white">
                                            @if ($item['first_product'])
                                                <x-product-image :product="$item['first_product']" class="h-full w-full object-cover" />
                                            @else
                                                <div class="flex h-full w-full items-center justify-center bg-sage/40 text-forest"><x-icon name="package" class="h-5 w-5" /></div>
                                            @endif
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="font-mono text-[11px] font-bold text-forest">{{ $item['order_code'] }}</span>
                                                <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-charcoal">{{ $item['order_status_label'] }}</span>
                                            </div>
                                            <p class="mt-0.5 truncate text-xs font-semibold text-charcoal">{{ $item['first_item_name'] }}</p>
                                            <p class="truncate text-[11px] text-muted">{{ $item['business_name'] }} · {{ $item['items_count'] }} pcs</p>
                                            @if ($item['is_simulation'])
                                                <span class="mt-1 inline-block rounded-full bg-amber/20 px-2 py-0.5 text-[10px] font-bold text-amber-800">Simulasi Gateway</span>
                                            @endif
                                            <p class="mt-1 font-serif text-sm text-forest">{{ rupiah($item['amount']) }}@if ($item['is_simulation'])<span class="ml-1 text-[10px] font-sans font-medium text-muted">(nilai simulasi)</span>@endif</p>
                                        </div>
                                    </button>
                                @endforeach
                            </div>
                            @error('order_business_id')<p class="error-text">{{ $message }}</p>@enderror
                        </div>

                        {{-- Step 2: Reason & Evidence --}}
                        <div class="border-t border-line pt-5">
                            <p class="text-sm font-bold text-forest">2. Pilih Alasan &amp; Lampirkan Bukti</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach (\App\Models\OrderDispute::reasonLabels() as $rKey => $rLabel)
                                    <label class="cursor-pointer">
                                        <input type="radio" name="reason" value="{{ $rKey }}" x-model="reason" class="sr-only">
                                        <span :class="reason === '{{ $rKey }}' ? 'border-forest bg-forest text-ivory shadow-sm' : 'border-line bg-white text-charcoal hover:border-forest/40'" class="inline-block rounded-full border px-3.5 py-1.5 text-xs font-semibold transition">
                                            {{ $rLabel }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('reason')<p class="error-text">{{ $message }}</p>@enderror

                            <div class="mt-4">
                                <div class="mb-1 flex items-center justify-between gap-2">
                                    <label for="refund-description" class="label mb-0">Kronologi kendala</label>
                                    <span class="text-[11px] text-muted" x-text="description.length + ' / 1500 karakter (min. 10)'"></span>
                                </div>
                                <textarea id="refund-description" name="description" x-model="description" rows="3" class="input rounded-xl bg-ivory/40 focus:bg-white" placeholder="Jelaskan kondisi barang atau kendala secara spesifik agar admin cepat menyetujui..." required></textarea>
                                @error('description')<p class="error-text">{{ $message }}</p>@enderror
                            </div>

                            <div class="mt-4">
                                <label for="refund-evidence" class="label">Foto bukti kondisi barang <span class="font-normal text-muted">(opsional, maks 3 MB)</span></label>
                                <div class="flex flex-wrap items-center gap-4 rounded-2xl border border-dashed border-forest/30 bg-ivory/60 p-4">
                                    <input id="refund-evidence" name="evidence" type="file" accept="image/jpeg,image/png,image/webp" @change="handleEvidence($event)" class="text-xs file:mr-3 file:rounded-xl file:border-0 file:bg-forest file:px-4 file:py-2 file:text-xs file:font-semibold file:text-ivory hover:file:bg-forest-600">
                                    <template x-if="previewUrl">
                                        <img :src="previewUrl" alt="Preview bukti" class="h-16 w-16 rounded-xl border border-line object-cover shadow-sm">
                                    </template>
                                </div>
                                @error('evidence')<p class="error-text">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        {{-- Step 3 (simulasi): tidak ada tujuan pengembalian dana --}}
                        <div class="border-t border-line pt-5" x-show="isSimulation()" x-cloak>
                            <p class="text-sm font-bold text-forest">3. Penyelesaian Refund Simulasi</p>
                            <div class="mt-3 rounded-2xl border border-amber/40 bg-amber/10 px-4 py-3 text-xs leading-relaxed text-charcoal">
                                Pesanan ini dibayar melalui <strong>RANAYA Pay (Simulasi Gateway — Demo)</strong>. Bila pengajuan disetujui, penyelesaian berupa <strong>refund simulasi — tidak ada dana yang ditransfer</strong>, sehingga rekening/e-wallet tujuan tidak diperlukan.
                            </div>
                        </div>

                        {{-- Step 3: Refund Destination Account --}}
                        <div class="border-t border-line pt-5" x-show="!isSimulation()">
                            <p class="text-sm font-bold text-forest">3. Rekening / E-Wallet Tujuan Pengembalian Dana</p>
                            <p class="mt-1 text-xs text-muted">Dana yang disetujui akan dikirim oleh Admin RANAYA ke tujuan di bawah ini.</p>

                            <div class="mt-3 grid grid-cols-2 rounded-2xl border border-line bg-ivory p-1 text-xs font-semibold">
                                <button type="button" @click="switchMethod('bank_transfer')" :class="refundMethod === 'bank_transfer' ? 'bg-white text-forest shadow-sm' : 'text-muted hover:text-forest'" class="rounded-xl py-2 transition">
                                    <x-icon name="landmark" class="mr-1 inline h-3.5 w-3.5" /> Transfer Bank
                                </button>
                                <button type="button" @click="switchMethod('ewallet')" :class="refundMethod === 'ewallet' ? 'bg-white text-forest shadow-sm' : 'text-muted hover:text-forest'" class="rounded-xl py-2 transition">
                                    <x-icon name="smartphone" class="mr-1 inline h-3.5 w-3.5" /> E-Wallet
                                </button>
                            </div>

                            <div class="mt-3 flex flex-wrap gap-1.5">
                                <template x-for="prov in (refundMethod === 'ewallet' ? ewalletProviders : bankProviders)" :key="prov">
                                    <button type="button" @click="refundProvider = prov" :class="refundProvider === prov ? 'border-forest bg-sage/70 text-forest' : 'border-line bg-white text-muted hover:text-charcoal'" class="rounded-xl border px-3 py-1.5 text-xs font-semibold transition" x-text="prov"></button>
                                </template>
                            </div>

                            <div class="mt-4 grid gap-3.5 sm:grid-cols-3">
                                <div>
                                    <label for="refund_provider" class="label">Bank / E-Wallet</label>
                                    <input id="refund_provider" name="refund_provider" type="text" x-model="refundProvider" class="input rounded-xl bg-ivory/40 focus:bg-white" :required="!isSimulation()">
                                    @error('refund_provider')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="refund_account_number" class="label" x-text="refundMethod === 'ewallet' ? 'Nomor HP E-Wallet' : 'Nomor Rekening'"></label>
                                    <input id="refund_account_number" name="refund_account_number" type="text" x-model="accountNumber" class="input rounded-xl bg-ivory/40 font-mono focus:bg-white" placeholder="Contoh: 8810123456" :required="!isSimulation()">
                                    @error('refund_account_number')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="refund_account_holder" class="label">Nama Pemilik</label>
                                    <input id="refund_account_holder" name="refund_account_holder" type="text" x-model="accountHolder" class="input rounded-xl bg-ivory/40 focus:bg-white" :required="!isSimulation()">
                                    @error('refund_account_holder')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Live Payout Preview Slip --}}
                    <aside class="flex flex-col justify-between rounded-2xl border border-forest/20 bg-gradient-to-br from-ivory to-sage/40 p-5 lg:sticky lg:top-24 lg:self-start">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-forest">Slip Ringkasan Refund</p>
                            <h3 class="mt-1 font-serif text-xl text-forest" x-text="selectedItem() ? selectedItem().order_code : 'Pilih Pesanan'"></h3>
                            <p class="mt-0.5 text-xs text-muted" x-text="selectedItem() ? selectedItem().business_name : ''"></p>

                            <div class="mt-4 rounded-2xl border border-forest/15 bg-white p-4">
                                <p class="text-[11px] text-muted" x-text="isSimulation() ? 'Nilai Refund Simulasi' : 'Estimasi Dana Dikembalikan'">Estimasi Dana Dikembalikan</p>
                                <p class="mt-1 font-serif text-3xl text-forest" x-text="selectedItem() ? money(selectedItem().amount) : 'Rp 0'"></p>
                                <p class="mt-1 text-[11px] text-muted" x-text="isSimulation() ? 'Nilai pembayaran simulasi pada bagian pesanan ini (bukan dana asli).' : 'Sesuai nominal yang Anda bayarkan pada bagian pesanan ini.'">Sesuai nominal yang Anda bayarkan pada bagian pesanan ini.</p>
                            </div>

                            <dl class="mt-4 space-y-2 text-xs" x-show="isSimulation()" x-cloak>
                                <div class="flex justify-between gap-2">
                                    <dt class="text-muted">Penyelesaian</dt>
                                    <dd class="text-right font-semibold text-charcoal">Refund simulasi — tidak ada dana yang ditransfer</dd>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <dt class="text-muted">Metode Bayar</dt>
                                    <dd class="font-semibold text-charcoal" x-text="selectedItem()?.payment_label || 'RANAYA Pay (Simulasi Gateway — Demo)'"></dd>
                                </div>
                            </dl>

                            <dl class="mt-4 space-y-2 text-xs" x-show="!isSimulation()">
                                <div class="flex justify-between gap-2">
                                    <dt class="text-muted">Tujuan Dana</dt>
                                    <dd class="font-semibold text-charcoal" x-text="(refundMethod === 'ewallet' ? 'E-Wallet' : 'Bank') + ' · ' + (refundProvider || '-')"></dd>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <dt class="text-muted">Nomor</dt>
                                    <dd class="font-mono font-semibold text-forest" x-text="accountNumber || 'Belum diisi'"></dd>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <dt class="text-muted">Atas Nama</dt>
                                    <dd class="font-semibold text-charcoal" x-text="accountHolder || '-'"></dd>
                                </div>
                            </dl>
                        </div>

                        <div class="mt-6 border-t border-line pt-4">
                            <button type="submit" :class="submitting ? 'pointer-events-none opacity-80' : ''" class="btn-primary w-full rounded-xl py-3 text-sm shadow-sm">
                                <x-icon name="send" class="h-4 w-4" />
                                <span x-text="submitting ? 'Mengirim pengajuan...' : 'Kirim Pengajuan Refund'">Kirim Pengajuan Refund</span>
                            </button>
                            <p class="mt-2.5 text-[11px] leading-relaxed text-muted">
                                UMKM dan Admin RANAYA langsung menerima notifikasi untuk meninjau bukti Anda.
                            </p>
                        </div>
                    </aside>
                </form>
            @endif
        </section>

        {{-- Filter Bar Realtime --}}
        <form
            method="GET"
            action="{{ route('refunds.index') }}"
            data-realtime-filter
            data-realtime-target="#refunds-feed,#refunds-pills"
            data-realtime-sync="true"
            class="mt-8 flex flex-col gap-3 rounded-2xl border border-line bg-white p-4 shadow-soft sm:flex-row sm:items-center sm:justify-between sm:p-5"
        >
            <div id="refunds-pills" class="flex flex-wrap gap-2">
                @foreach (['all' => 'Semua Kasus', 'open' => 'Sedang Ditinjau', 'pending_payout' => 'Menunggu Pencairan', 'refunded' => 'Refund Selesai', 'rejected' => 'Ditolak'] as $fKey => $fLabel)
                    <a href="{{ route('refunds.index', array_filter(['status' => $fKey === 'all' ? null : $fKey, 'q' => $search ?: null])) }}" data-realtime-link="#refunds-feed,#refunds-pills" class="{{ $statusFilter === $fKey ? 'pill-filter-active' : 'pill-filter' }}">{{ $fLabel }}</a>
                @endforeach
            </div>

            <div class="relative sm:w-72">
                @if ($statusFilter !== 'all')
                    <input type="hidden" name="status" value="{{ $statusFilter }}">
                @endif
                <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                <input id="refund-search-input" type="search" name="q" value="{{ $search }}" placeholder="Cari kode pesanan atau toko..." class="input py-2.5 pl-10 text-xs" aria-label="Cari riwayat refund">
            </div>
        </form>

        {{-- Refund Cases & Live Timeline Feed --}}
        <div id="refunds-feed" class="mt-6 space-y-4">
            @if ($disputes->isEmpty() && $cancellationRefundOrders->isEmpty() && $simulationRefundOrders->isEmpty())
                <x-empty-state icon="rotate-ccw" title="Belum ada riwayat refund" description="Pengajuan refund maupun refund otomatis dari pesanan yang dibatalkan akan tampil lengkap beserta status penyelesaiannya di sini.">
                    @if ($eligibleParts->isNotEmpty())
                        <x-slot:action>
                            <button type="button" @click="wizardOpen = true" class="btn-primary text-xs">Ajukan Refund Sekarang</button>
                        </x-slot:action>
                    @endif
                </x-empty-state>
            @else
                {{-- Dispute-Based Refund Cases --}}
                @foreach ($disputes as $dispute)
                    @php
                        $order = $dispute->order;
                        $isApproved = $dispute->status === \App\Models\OrderDispute::STATUS_RESOLVED_REFUND;
                        $isRejected = $dispute->status === \App\Models\OrderDispute::STATUS_RESOLVED_REJECTED;
                        // FR-39: pesanan simulasi gateway selesai sebagai
                        // refund simulasi — tanpa tahap transfer dana.
                        $isSimulation = (bool) $order?->isSandbox();
                        $isSimulationDone = $isSimulation && $isApproved;
                        $isTransferred = ! $isSimulation && $isApproved && $order?->refund_status === \App\Models\Order::REFUND_REFUNDED;
                        $caseAmount = (float) ($dispute->refund_amount ?? ($dispute->orderBusiness ? $order?->payableSubtotalForPart($dispute->orderBusiness) : 0));

                        $stepIdx = match (true) {
                            $isTransferred, $isSimulationDone => 4,
                            $isApproved => 3,
                            $isRejected => 3,
                            filled($dispute->seller_response) => 2,
                            default => 1,
                        };
                    @endphp
                    <article class="card reveal overflow-hidden border border-line bg-white shadow-soft">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-ivory/60 px-5 py-3.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('orders.show', $order) }}" class="font-mono text-sm font-bold text-forest hover:underline">{{ $order?->code }}</a>
                                <span class="text-xs font-medium text-charcoal">· {{ $dispute->business?->name }}</span>
                                <x-badge :tone="$isTransferred || $isSimulationDone ? 'forest' : $dispute->statusColor()">
                                    {{ $isSimulationDone ? 'Refund Simulasi Selesai' : ($isTransferred ? 'Dana Ditransfer' : ($isApproved ? 'Disetujui — Menunggu Pencairan' : $dispute->statusLabel())) }}
                                </x-badge>
                                @if ($isSimulation)
                                    <span class="rounded-full bg-amber/20 px-2 py-0.5 text-[10px] font-bold text-amber-800">Simulasi Gateway</span>
                                @endif
                            </div>
                            <span class="text-xs text-muted">Diajukan {{ $dispute->created_at->translatedFormat('d M Y, H:i') }}</span>
                        </div>

                        <div class="p-5 sm:p-6">
                            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                                <div class="space-y-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full bg-sage/60 px-2.5 py-0.5 text-[11px] font-semibold text-forest">{{ $dispute->reasonLabel() }}</span>
                                        <span class="rounded-full border border-line bg-ivory px-2.5 py-0.5 text-[11px] font-medium text-muted">
                                            {{ $isSimulation ? 'Refund Simulasi' : ($dispute->resolution_type === 'replace' ? 'Tukar Barang' : 'Pengembalian Dana') }}
                                        </span>
                                    </div>
                                    <p class="text-sm leading-relaxed text-charcoal/85">{{ $dispute->description }}</p>

                                    @if ($isSimulation)
                                        <p class="inline-flex items-center gap-1.5 rounded-xl border border-amber/40 bg-amber/10 px-3 py-1.5 text-xs text-charcoal">
                                            <x-icon name="credit-card" class="h-3.5 w-3.5 text-amber-700" />
                                            <span>Refund simulasi — tidak ada dana yang ditransfer.</span>
                                        </p>
                                    @endif

                                    @if (! $isSimulation && $dispute->hasRefundDestination())
                                        <p class="inline-flex items-center gap-1.5 rounded-xl border border-line bg-ivory/80 px-3 py-1.5 text-xs text-charcoal">
                                            <x-icon name="landmark" class="h-3.5 w-3.5 text-forest" />
                                            <span>Tujuan: <strong>{{ $dispute->refund_provider }}</strong> · <span class="font-mono">{{ $dispute->refund_account_number }}</span> ({{ $dispute->refund_account_holder }})</span>
                                        </p>
                                    @endif
                                </div>

                                <div class="flex shrink-0 items-center justify-between gap-4 sm:flex-col sm:items-end">
                                    <div class="text-left sm:text-right">
                                        <p class="text-[11px] text-muted">{{ $isSimulation ? 'Nilai Refund Simulasi' : 'Nilai Pengajuan' }}</p>
                                        <p class="font-serif text-2xl text-forest">{{ rupiah($caseAmount) }}</p>
                                    </div>
                                    @if ($dispute->evidence_path)
                                        <a href="{{ route('disputes.evidence', $dispute) }}" target="_blank" rel="noopener" class="group overflow-hidden rounded-xl border border-line">
                                            <img src="{{ route('disputes.evidence', $dispute) }}" alt="Bukti refund" class="h-14 w-14 object-cover transition group-hover:scale-105">
                                        </a>
                                    @endif
                                </div>
                            </div>

                            {{-- 4-Step Resolution Timeline --}}
                            <div class="mt-5 rounded-2xl border border-line bg-ivory/50 p-4">
                                <ol class="grid grid-cols-4 gap-2">
                                    @foreach ([1 => 'Pengajuan', 2 => 'Respon UMKM', 3 => $isRejected ? 'Ditolak Admin' : 'Keputusan Admin', 4 => $isSimulation ? 'Refund Simulasi Selesai' : 'Dana Ditransfer'] as $st => $stLabel)
                                        @php
                                            $done = $stepIdx >= $st;
                                            $isRed = $isRejected && $st === 3;
                                        @endphp
                                        <li class="flex flex-col items-center gap-1.5 text-center">
                                            <span class="flex h-7 w-7 items-center justify-center rounded-full border text-[11px] font-bold {{ $isRed ? 'border-red-500 bg-red-600 text-white' : ($done ? 'border-forest bg-forest text-ivory' : 'border-line bg-white text-muted') }}">
                                                @if ($isRed)
                                                    <x-icon name="x" class="h-3.5 w-3.5" />
                                                @elseif ($done)
                                                    <x-icon name="check" class="h-3.5 w-3.5" />
                                                @else
                                                    {{ $st }}
                                                @endif
                                            </span>
                                            <span class="text-[10px] font-semibold sm:text-xs {{ $isRed ? 'text-red-700' : ($done ? 'text-forest' : 'text-muted') }}">{{ $stLabel }}</span>
                                        </li>
                                    @endforeach
                                </ol>

                                <div class="mt-3 space-y-2 text-xs">
                                    @if ($dispute->seller_response)
                                        <div class="rounded-xl border border-line bg-white px-3.5 py-2.5">
                                            <p class="font-semibold text-forest">Tanggapan {{ $dispute->business?->name }}:</p>
                                            <p class="mt-0.5 text-charcoal/80">{{ $dispute->seller_response }}</p>
                                        </div>
                                    @endif

                                    @if ($dispute->admin_note)
                                        <div class="rounded-xl border {{ $isRejected ? 'border-red-200 bg-red-50 text-red-700' : 'border-forest/20 bg-sage/40 text-forest' }} px-3.5 py-2.5">
                                            <p class="font-semibold">Keputusan Admin RANAYA:</p>
                                            <p class="mt-0.5">{{ $dispute->admin_note }}</p>
                                        </div>
                                    @endif

                                    @if ($isTransferred && $order?->refunded_at)
                                        <p class="flex items-center gap-1.5 font-semibold text-forest">
                                            <x-icon name="check-circle-2" class="h-4 w-4" />
                                            Dana selesai ditransfer pada {{ $order->refunded_at->translatedFormat('d M Y, H:i') }} WIB.
                                        </p>
                                    @endif

                                    @if ($isSimulationDone)
                                        <p class="flex items-center gap-1.5 font-semibold text-forest">
                                            <x-icon name="check-circle-2" class="h-4 w-4" />
                                            Refund simulasi selesai{{ $dispute->resolved_at ? ' pada '.$dispute->resolved_at->translatedFormat('d M Y, H:i').' WIB' : '' }} — tidak ada dana yang ditransfer.
                                        </p>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line bg-ivory/40 px-5 py-3 text-xs">
                            <span class="text-muted">Pesanan {{ $order?->code }} · {{ $order?->paymentLabel() }}</span>
                            <a href="{{ route('orders.show', $order) }}" class="font-semibold text-forest hover:underline">Lihat detail pesanan →</a>
                        </div>
                    </article>
                @endforeach

                {{-- Direct Order / Partial-Cancellation Refunds --}}
                @foreach ($cancellationRefundOrders as $cancelOrder)
                    @php $doneRefund = $cancelOrder->refund_status === \App\Models\Order::REFUND_REFUNDED; @endphp
                    <article class="card reveal overflow-hidden border border-line bg-white shadow-soft">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-ivory/60 px-5 py-3.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('orders.show', $cancelOrder) }}" class="font-mono text-sm font-bold text-forest hover:underline">{{ $cancelOrder->code }}</a>
                                <span class="rounded-full bg-amber/15 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">Refund Pembatalan Pesanan Lunas</span>
                                <x-badge :tone="$doneRefund ? 'forest' : 'amber'">{{ $cancelOrder->refundStatusLabel() }}</x-badge>
                            </div>
                            <span class="font-serif text-lg text-forest">{{ rupiah($cancelOrder->refund_due) }}</span>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 p-5 text-xs">
                            <div>
                                <p class="font-medium text-charcoal">
                                    {{ $doneRefund ? 'Admin RANAYA telah menyelesaikan pengembalian dana untuk pesanan ini.' : 'Bagian pesanan yang sudah dibayar dibatalkan. Admin RANAYA sedang memproses pengembalian dana.' }}
                                </p>
                                @if ($cancelOrder->refunded_at)
                                    <p class="mt-1 text-muted">Selesai ditransfer pada {{ $cancelOrder->refunded_at->translatedFormat('d M Y, H:i') }} WIB</p>
                                @endif
                            </div>
                            <a href="{{ route('orders.show', $cancelOrder) }}" class="btn-outline px-3.5 py-1.5 text-xs">Lihat pesanan →</a>
                        </div>
                    </article>
                @endforeach

                {{-- FR-39: Refund simulasi dari pembatalan bagian pesanan simulasi lunas --}}
                @foreach ($simulationRefundOrders as $simulationRefund)
                    @php $simulationOrder = $simulationRefund['order']; @endphp
                    <article class="card reveal overflow-hidden border border-line bg-white shadow-soft">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-ivory/60 px-5 py-3.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('orders.show', $simulationOrder) }}" class="font-mono text-sm font-bold text-forest hover:underline">{{ $simulationOrder->code }}</a>
                                <span class="rounded-full bg-amber/15 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">Refund Simulasi — Pembatalan Pesanan</span>
                                <x-badge tone="forest">Refund Simulasi Selesai</x-badge>
                            </div>
                            <span class="font-serif text-lg text-forest">{{ rupiah($simulationRefund['simulation_amount']) }}</span>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 p-5 text-xs">
                            <div>
                                <p class="font-medium text-charcoal">
                                    Bagian pesanan {{ $simulationRefund['business_names'] }} yang dibayar via RANAYA Pay (Simulasi Gateway — Demo) dibatalkan. Refund simulasi — tidak ada dana yang ditransfer.
                                </p>
                                <p class="mt-1 text-muted">Nilai di atas adalah nilai simulasi pembayaran (bukan dana asli).</p>
                            </div>
                            <a href="{{ route('orders.show', $simulationOrder) }}" class="btn-outline px-3.5 py-1.5 text-xs">Lihat pesanan →</a>
                        </div>
                    </article>
                @endforeach
            @endif
        </div>
    </div>
@endsection
