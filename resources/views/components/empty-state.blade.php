@props(['icon' => 'package', 'title', 'description' => null])

<div class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-line bg-white/60 px-6 py-12 text-center">
    <span class="mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-sage text-forest">
        <x-icon :name="$icon" class="h-6 w-6" />
    </span>
    <h3 class="font-serif text-xl text-forest">{{ $title }}</h3>
    @if ($description)
        <p class="mt-2 max-w-md text-sm leading-relaxed text-muted">{{ $description }}</p>
    @endif
    @isset($action)
        <div class="mt-5">{{ $action }}</div>
    @endisset
</div>
