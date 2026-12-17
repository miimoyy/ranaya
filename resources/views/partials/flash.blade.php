@if (session('success'))
    <div class="animate-fade-in flex items-start gap-3 rounded-xl border border-forest/15 bg-sage/70 px-4 py-3 text-sm text-forest" role="status">
        <x-icon name="check-circle-2" class="mt-0.5 h-[18px] w-[18px] shrink-0" />
        <p class="leading-relaxed">{{ session('success') }}</p>
    </div>
@endif

@if (session('error'))
    <div class="animate-fade-in flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
        <x-icon name="circle-alert" class="mt-0.5 h-[18px] w-[18px] shrink-0" />
        <p class="leading-relaxed">{{ session('error') }}</p>
    </div>
@endif

@if ($errors->any())
    <div class="animate-fade-in flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
        <x-icon name="circle-alert" class="mt-0.5 h-[18px] w-[18px] shrink-0" />
        <div class="leading-relaxed">
            <p class="font-semibold">Periksa kembali isian Anda.</p>
            <ul class="mt-1 list-inside list-disc space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
