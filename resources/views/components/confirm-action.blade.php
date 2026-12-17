@props([
    'action',
    'method' => 'POST',
    'title',
    'description' => null,
    'confirmLabel' => 'Ya, lanjutkan',
    'cancelLabel' => 'Batal',
    'tone' => 'primary',
    'block' => false,
])

@php
    $buttonClass = $attributes->get('class', $tone === 'danger' ? 'btn-danger' : 'btn-primary');
@endphp

<div x-data="{ open: false }" @keydown.escape.window="open = false" class="{{ $block ? 'flex w-full' : 'inline-flex' }}">
    <button type="button" @click="open = true" aria-haspopup="dialog" :aria-expanded="open" {{ $attributes->except('class')->merge(['class' => $buttonClass]) }}>
        {{ $slot }}
    </button>

    <div x-cloak x-show="open" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-forest/40 p-4" role="dialog" aria-modal="true" aria-label="{{ $title }}" @click.self="open = false">
        <div x-show="open" x-transition class="w-full max-w-md rounded-2xl border border-line bg-white p-5 text-left shadow-soft">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="font-serif text-xl text-forest">{{ $title }}</h2>
                    @if ($description)
                        <p class="mt-2 text-sm leading-relaxed text-muted">{{ $description }}</p>
                    @endif
                </div>
                <button type="button" @click="open = false" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-muted transition-colors hover:bg-forest/5 hover:text-forest" aria-label="Tutup dialog">
                    <x-icon name="x" class="h-4 w-4" />
                </button>
            </div>

            <form method="POST" action="{{ $action }}" class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                @csrf
                @if (strtoupper($method) !== 'POST')
                    @method($method)
                @endif
                @isset($fields)
                    {{ $fields }}
                @endisset
                <button type="button" @click="open = false" class="btn-outline px-4 py-2.5 text-sm">{{ $cancelLabel }}</button>
                <button type="submit" class="{{ $tone === 'danger' ? 'btn-danger' : 'btn-primary' }} px-4 py-2.5 text-sm">{{ $confirmLabel }}</button>
            </form>
        </div>
    </div>
</div>
