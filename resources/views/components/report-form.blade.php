@props(['business', 'order' => null, 'compact' => false])

@auth
    @if (auth()->user()->isCustomer())
        <div x-data="{ open: false }" class="{{ $compact ? 'mt-3' : 'card p-5' }}">
            <button type="button" @click="open = !open" class="{{ $compact ? 'text-xs font-semibold text-red-600 hover:underline' : 'btn-outline w-full text-red-600' }}">
                <span class="inline-flex items-center gap-1.5"><x-icon name="flag" class="h-3.5 w-3.5" /> Laporkan masalah</span>
            </button>

            <div x-cloak x-show="open" x-transition class="{{ $compact ? 'mt-2' : 'mt-4' }} rounded-xl border border-red-200 bg-red-50 p-4">
                <form method="POST" action="{{ route('reports.store') }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="business_id" value="{{ $business->id }}">
                    @if ($order)
                        <input type="hidden" name="order_id" value="{{ $order->id }}">
                    @endif

                    <div>
                        <label for="report-reason-{{ $business->id }}-{{ $order?->id ?? 'shop' }}" class="label text-red-700">Alasan</label>
                        <select id="report-reason-{{ $business->id }}-{{ $order?->id ?? 'shop' }}" name="reason" class="input" required>
                            <option value="">Pilih alasan</option>
                            @foreach (\App\Models\Report::reasonLabels() as $value => $label)
                                <option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('reason')<p class="error-text">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="report-description-{{ $business->id }}-{{ $order?->id ?? 'shop' }}" class="label text-red-700">Ceritakan masalahnya</label>
                        <textarea id="report-description-{{ $business->id }}-{{ $order?->id ?? 'shop' }}" name="description" rows="3" class="input" maxlength="1000" placeholder="Jelaskan apa yang terjadi agar admin bisa meninjau." required>{{ old('description') }}</textarea>
                        <p class="hint text-red-700/70">Maksimal 1.000 karakter. Satu laporan aktif per UMKM.</p>
                        @error('description')<p class="error-text">{{ $message }}</p>@enderror
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="btn-danger px-3.5 py-2 text-xs">Kirim laporan</button>
                        <button type="button" @click="open = false" class="btn-ghost px-3 py-2 text-xs">Batal</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endauth
