@props(['type' => 'create', 'class' => 'btn-outline', 'icon' => 'clipboard-list'])

@php
    $user = auth()->user();

    if ($type === 'list') {
        $url = match (true) {
            $user?->isUmkm() => route('umkm.demands.index'),
            $user?->isAdmin() => route('admin.demands.index'),
            default => route('demands.index'),
        };
        $label = match (true) {
            $user?->isUmkm() => 'Permintaan masuk',
            $user?->isAdmin() => 'Semua permintaan',
            default => 'Lihat permintaan saya',
        };
    } else {
        $url = match (true) {
            $user?->isUmkm() => route('umkm.demands.index'),
            $user?->isAdmin() => route('admin.demands.index'),
            default => route('demands.create'),
        };
        $label = match (true) {
            $user?->isUmkm() => 'Cari permintaan',
            $user?->isAdmin() => 'Pantau permintaan',
            default => 'Ajukan permintaan',
        };
    }
@endphp

<a href="{{ $url }}" {{ $attributes->merge(['class' => $class]) }}>
    @if ($icon)
        <x-icon :name="$icon" class="h-4 w-4" />
    @endif
    {{ $slot->isEmpty() ? $label : $slot }}
</a>
